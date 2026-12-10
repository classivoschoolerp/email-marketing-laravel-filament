<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Jobs\Sms\StartSmsCampaignJob;
use App\Models\SmsCampaign;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * SMS campaign scheduling with timezone support (spec §2.10 F-2.10-004).
 *
 * The user picks a wall-clock time plus a timezone; the maths happens in that
 * timezone and `scheduled_at` is stored UTC — the same rule as the email
 * recurring scheduler (D-56). Two independent mechanisms start a scheduled
 * campaign, deliberately:
 *
 *  1. a DELAYED StartSmsCampaignJob dispatched at schedule time — precise to
 *     the second and needs no cron;
 *  2. the `sms:send` sweep, which picks up any campaign still `scheduled`
 *     past its time — the self-heal for a queue that was down, a delayed job
 *     lost by a driver, or a schedule edited after dispatch.
 *
 * Both are safe together because StartSmsCampaignJob claims the campaign with
 * a conditional scheduled → sending update: whichever arrives second finds
 * nothing to claim and returns.
 */
class SmsCampaignScheduler
{
    /** Convert wall-clock + timezone to the stored UTC instant. */
    public function toUtc(string $localTime, ?string $timezone): Carbon
    {
        try {
            return Carbon::parse($localTime, $timezone ?: 'UTC')->utc();
        } catch (Throwable) {
            return Carbon::parse($localTime)->utc();
        }
    }

    /** The campaign's send time rendered back in its own timezone. */
    public function localSendTime(SmsCampaign $campaign): ?Carbon
    {
        if ($campaign->scheduled_at === null) {
            return null;
        }

        try {
            return $campaign->scheduled_at->copy()->setTimezone($campaign->timezone ?: 'UTC');
        } catch (Throwable) {
            return $campaign->scheduled_at->copy();
        }
    }

    /** Park the campaign in `scheduled` and queue the delayed starter. */
    public function schedule(SmsCampaign $campaign, Carbon $sendAtUtc, ?string $timezone = null): SmsCampaign
    {
        $campaign->forceFill([
            'status' => SmsCampaign::STATUS_SCHEDULED,
            'scheduled_at' => $sendAtUtc,
            'timezone' => $timezone ?? $campaign->timezone,
        ])->save();

        StartSmsCampaignJob::dispatch((int) $campaign->id, $sendAtUtc->getTimestamp())
            ->delay($sendAtUtc);

        return $campaign;
    }

    /** Send immediately. */
    public function sendNow(SmsCampaign $campaign): SmsCampaign
    {
        $now = Carbon::now();

        $campaign->forceFill([
            'status' => SmsCampaign::STATUS_SCHEDULED,
            'scheduled_at' => $now,
        ])->save();

        StartSmsCampaignJob::dispatch((int) $campaign->id, $now->getTimestamp());

        return $campaign;
    }

    /** Campaigns whose time has come but which have not started. */
    public function due(?Carbon $now = null): iterable
    {
        return SmsCampaign::withoutTenancy()
            ->where('status', SmsCampaign::STATUS_SCHEDULED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', $now ?? Carbon::now())
            ->orderBy('scheduled_at')
            ->cursor();
    }
}
