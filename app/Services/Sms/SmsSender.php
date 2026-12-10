<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Jobs\Sms\SendSmsJob;
use App\Models\Customer;
use App\Models\SmsCampaign;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Models\Subscriber;
use App\Services\Content\MergeTags;
use App\Services\Quota\QuotaService;
use App\Sms\PhoneNumber;
use App\Sms\SegmentCounter;
use App\Sms\SmsGatewayRegistry;
use App\Sms\SmsMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * The SMS send path (spec §2.10 F-2.10-001/003/005/006/007/008, WP-32).
 *
 * Two phases, mirroring TransactionalSender:
 *
 *  accept()  — synchronous. Enforces `sms.enabled`, resolves the gateway,
 *              normalises and validates the number, honours the STOP/opt-out
 *              register (F-2.10-005), renders merge tags, shortens links
 *              (F-2.10-007) BEFORE counting segments so the billed count is
 *              honest, RESERVES the credits (F-2.10-003) and writes the
 *              sms_logs row in status `queued`.
 *  deliver() — queued (SendSmsJob). Hands the message to the gateway driver
 *              and records sent/failed plus the provider message id, which is
 *              what the delivery-report webhook later joins on.
 *
 * Credits are reserved at accept time, not at send time: a caller must be
 * told immediately that they are out of credit, and a message that never
 * reaches a gateway is refunded rather than silently billed.
 */
class SmsSender
{
    public function __construct(
        private readonly QuotaService $quota,
        private readonly SmsCredits $credits,
        private readonly SmsOptOutService $optOuts,
        private readonly ShortLinkService $shortLinks,
        private readonly SegmentCounter $counter,
        private readonly SmsGatewayRegistry $registry,
        private readonly MergeTags $mergeTags,
    ) {}

    public const PERMISSION_KEY = 'sms.enabled';

    /**
     * Validate + persist + queue one SMS.
     *
     * @param  array<string, string>  $variables
     *
     * @throws SmsRejection
     */
    public function accept(
        Customer $customer,
        string $to,
        string $body,
        ?SmsGatewayConfig $gateway = null,
        ?string $senderId = null,
        array $variables = [],
        string $source = SmsLog::SOURCE_TRANSACTIONAL,
        ?SmsCampaign $campaign = null,
        ?Subscriber $subscriber = null,
        bool $shortenLinks = true,
        bool $dispatch = true,
    ): SmsLog {
        if (! $this->quota->allows($customer, self::PERMISSION_KEY)) {
            throw SmsRejection::disabled();
        }

        $gateway ??= $this->defaultGateway($customer);

        if ($gateway === null) {
            throw SmsRejection::noGateway();
        }

        $number = PhoneNumber::normalize($to);

        if ($number === null) {
            throw SmsRejection::invalidNumber($to);
        }

        if ($this->optOuts->isOptedOut((int) $customer->id, $number)) {
            throw SmsRejection::optedOut();
        }

        $rendered = trim($this->render($body, $variables, $subscriber));

        if ($rendered === '') {
            throw SmsRejection::emptyBody();
        }

        $log = $this->claim($customer, $gateway, $number, $rendered, $senderId, $source, $campaign, $subscriber);

        if ($log === null) {
            throw SmsRejection::invalidNumber($to); // already claimed for this campaign+subscriber
        }

        if ($shortenLinks && $this->shortLinks->containsUrl($rendered)) {
            $rendered = $this->shortLinks->shorten((int) $customer->id, $rendered, [
                'sms_campaign_id' => $campaign?->id,
                'sms_log_id' => (int) $log->id,
                'subscriber_id' => $subscriber?->id,
            ]);
        }

        $count = $this->counter->count($rendered);

        if (! $this->credits->consume($customer, (int) $count['segments'])) {
            $log->delete();

            throw SmsRejection::noCredits();
        }

        $log->forceFill([
            'body' => $rendered,
            'segments' => (int) $count['segments'],
            'encoding' => (string) $count['encoding'],
            'credits' => (int) $count['segments'],
        ])->save();

        if ($dispatch) {
            SendSmsJob::dispatch((int) $log->id);
        }

        return $log;
    }

    /**
     * Queued delivery of one accepted message.
     *
     * @return array{sent: bool, transient: bool, error: ?string}
     */
    public function deliver(SmsLog $log): array
    {
        $gateway = $log->sms_gateway_id === null
            ? null
            : SmsGatewayConfig::withoutTenancy()->find($log->sms_gateway_id);

        if ($gateway === null || ! $gateway->is_active) {
            $this->refund($log);
            $this->markFailed($log, __('sms.errors.no_gateway'));

            return ['sent' => false, 'transient' => false, 'error' => __('sms.errors.no_gateway')];
        }

        $message = new SmsMessage(
            to: (string) $log->to_number,
            body: (string) $log->body,
            senderId: $log->sender_id ?? $gateway->sender_id,
            reference: (string) $log->uid,
            callbackUrl: route('sms.webhook.delivery', ['gateway_uid' => $gateway->uid]),
        );

        $result = $this->registry->forGateway($gateway)->send($message, $gateway);

        if ($result->ok) {
            $log->forceFill([
                'status' => SmsLog::STATUS_SENT,
                'gateway_message_id' => $result->messageId,
                'driver' => $gateway->driver,
                'error' => null,
                'sent_at' => Carbon::now(),
            ])->save();

            $this->bumpCampaign($log, 'sent_count');

            return ['sent' => true, 'transient' => false, 'error' => null];
        }

        if ($result->transient) {
            $log->forceFill(['error' => mb_substr((string) $result->error, 0, 500)])->save();

            return ['sent' => false, 'transient' => true, 'error' => (string) $result->error];
        }

        $this->refund($log);
        $this->markFailed($log, (string) $result->error);

        return ['sent' => false, 'transient' => false, 'error' => (string) $result->error];
    }

    /** The account's default gateway, or its only active one. */
    public function defaultGateway(Customer $customer): ?SmsGatewayConfig
    {
        $query = SmsGatewayConfig::withoutTenancy()
            ->where('customer_id', $customer->id)
            ->where('is_active', true);

        return (clone $query)->where('is_default', true)->orderBy('id')->first()
            ?? $query->orderBy('id')->first();
    }

    public function markFailed(SmsLog $log, string $error): void
    {
        $log->forceFill([
            'status' => SmsLog::STATUS_FAILED,
            'error' => mb_substr($error, 0, 500),
        ])->save();

        $this->bumpCampaign($log, 'failed_count');
    }

    /**
     * Give back the credits reserved at accept time when the message never
     * reached a gateway.
     */
    public function refund(SmsLog $log): void
    {
        $customer = Customer::query()->withoutGlobalScopes()->find($log->customer_id);

        if ($customer !== null) {
            $this->credits->refund($customer, (int) $log->credits);
        }
    }

    /**
     * Insert the claim row. For campaign sends the unique
     * (sms_campaign_id, subscriber_id) index is the idempotency arbiter — a
     * second worker racing the same recipient gets null and stops
     * (docs/ARCHITECTURE.md rule 6). Transactional rows carry NULLs, which SQL treats as
     * distinct, so they are never blocked.
     */
    private function claim(
        Customer $customer,
        SmsGatewayConfig $gateway,
        string $number,
        string $body,
        ?string $senderId,
        string $source,
        ?SmsCampaign $campaign,
        ?Subscriber $subscriber,
    ): ?SmsLog {
        try {
            return SmsLog::withoutTenancy()->create([
                'customer_id' => $customer->id,
                'sms_campaign_id' => $campaign?->id,
                'subscriber_id' => $subscriber?->id,
                'sms_gateway_id' => $gateway->id,
                'to_number' => $number,
                'sender_id' => $senderId ?? $gateway->sender_id,
                'body' => $body,
                'status' => SmsLog::STATUS_QUEUED,
                'source' => $source,
                'driver' => $gateway->driver,
                'credits' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function bumpCampaign(SmsLog $log, string $column): void
    {
        if ($log->sms_campaign_id !== null) {
            SmsCampaign::withoutTenancy()->whereKey($log->sms_campaign_id)->increment($column);
        }
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function render(string $body, array $variables, ?Subscriber $subscriber): string
    {
        $values = $variables;

        if ($subscriber !== null) {
            $list = $subscriber->list()->withoutGlobalScopes()->first();
            $values += $this->mergeTags->values(null, $list, $subscriber);
        } else {
            $values += $this->mergeTags->values();
        }

        return $this->mergeTags->render($body, $values);
    }
}
