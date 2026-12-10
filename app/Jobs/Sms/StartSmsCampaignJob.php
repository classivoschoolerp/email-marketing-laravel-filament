<?php

declare(strict_types=1);

namespace App\Jobs\Sms;

use App\Models\Customer;
use App\Models\SmsCampaign;
use App\Models\SmsLog;
use App\Services\Sms\SmsRecipients;
use App\Services\Sms\SmsRejection;
use App\Services\Sms\SmsSender;
use App\Support\Queue\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

/**
 * Starts one SMS campaign send (spec §2.10 F-2.10-001/004/006).
 *
 * The claim is a CONDITIONAL update — `scheduled` → `sending` scoped to the
 * campaign id — so the delayed dispatch and the `sms:send` sweep can both
 * point at the same campaign and only one wave ever runs (docs/ARCHITECTURE.md rule 6).
 * A stale delayed job (the schedule was moved after it was queued) is
 * recognised by comparing `scheduled_at` with the timestamp the job was
 * created for and simply returns.
 *
 * Per-recipient acceptance goes through SmsSender::accept, which applies the
 * opt-out register, credit reservation and link shortening, and whose
 * unique (campaign, subscriber) claim makes the fan-out itself idempotent.
 * Rejections are per-recipient and never abort the wave — except a credit
 * exhaustion, which stops it, because continuing would produce hundreds of
 * identical failures.
 */
class StartSmsCampaignJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(
        public readonly int $campaignId,
        public readonly ?int $scheduledFor = null,
    ) {
        $this->onQueue(Queues::CAMPAIGNS_HIGH);
    }

    public function handle(SmsSender $sender, SmsRecipients $recipients): void
    {
        $campaign = SmsCampaign::withoutTenancy()->find($this->campaignId);

        if ($campaign === null || $campaign->status !== SmsCampaign::STATUS_SCHEDULED) {
            return;
        }

        // Stale delayed job: the schedule moved after this job was queued.
        if ($this->scheduledFor !== null
            && $campaign->scheduled_at !== null
            && $campaign->scheduled_at->getTimestamp() !== $this->scheduledFor) {
            return;
        }

        $claimed = SmsCampaign::withoutTenancy()
            ->whereKey($campaign->id)
            ->where('status', SmsCampaign::STATUS_SCHEDULED)
            ->update([
                'status' => SmsCampaign::STATUS_SENDING,
                'send_started_at' => Carbon::now(),
            ]);

        if ($claimed === 0) {
            return; // another worker owns this wave
        }

        $campaign->refresh();

        $customer = Customer::query()->withoutGlobalScopes()->find($campaign->customer_id);
        $query = $recipients->query($campaign);
        $field = $recipients->phoneField($campaign);

        if ($customer === null || $query === null || $field === null) {
            $this->finish($campaign, 0);

            return;
        }

        $gateway = $campaign->sms_gateway_id !== null ? $campaign->gateway : null;
        $queued = 0;
        $stopped = false;

        $query->chunkById((int) config('emp-sms.campaign_batch_size', 500), function ($subscribers) use (
            $campaign, $customer, $field, $gateway, $recipients, $sender, &$queued, &$stopped
        ): bool {
            foreach ($subscribers as $subscriber) {
                $number = $recipients->numberFor($subscriber, $field);

                if ($number === null) {
                    continue;
                }

                try {
                    $sender->accept(
                        customer: $customer,
                        to: $number,
                        body: (string) $campaign->body,
                        gateway: $gateway,
                        senderId: $campaign->sender_id,
                        source: SmsLog::SOURCE_CAMPAIGN,
                        campaign: $campaign,
                        subscriber: $subscriber,
                        shortenLinks: (bool) $campaign->shorten_links,
                    );

                    $queued++;
                } catch (SmsRejection $rejection) {
                    if ($rejection->errorCode === 'no_credits') {
                        $stopped = true;

                        return false; // stop the chunk walk
                    }
                    // opted out / invalid number / already claimed: skip this
                    // recipient, keep the wave going.
                }
            }

            return ! $stopped;
        });

        $this->finish($campaign, $queued);
    }

    private function finish(SmsCampaign $campaign, int $queued): void
    {
        SmsCampaign::withoutTenancy()->whereKey($campaign->id)->update([
            'recipients_total' => $queued,
            'status' => SmsCampaign::STATUS_SENT,
            'send_finished_at' => Carbon::now(),
        ]);
    }
}
