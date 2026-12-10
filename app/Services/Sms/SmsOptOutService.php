<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\Customer;
use App\Models\SmsOptOut;
use App\Sms\PhoneNumber;
use Illuminate\Support\Carbon;

/**
 * Opt-in / opt-out register and STOP-keyword handling (spec §2.10
 * F-2.10-005).
 *
 * Carriers require the first word of an inbound message to be matched
 * case-insensitively against the STOP family; anything else is left alone.
 * keywordFor() returns the action so the inbound webhook can log what was
 * recognised, and the numbers are normalised (PhoneNumber) so one register
 * row covers every formatting of the same MSISDN.
 */
class SmsOptOutService
{
    public const ACTION_STOP = 'stop';

    public const ACTION_START = 'start';

    /** The recognised action for an inbound message body, or null. */
    public function keywordFor(string $text): ?string
    {
        $first = $this->firstWord($text);

        if ($first === '') {
            return null;
        }

        if (in_array($first, $this->keywords('stop_keywords'), true)) {
            return self::ACTION_STOP;
        }

        if (in_array($first, $this->keywords('start_keywords'), true)) {
            return self::ACTION_START;
        }

        return null;
    }

    /** Record an opt-out. Returns false when the number is unusable. */
    public function optOut(Customer $customer, string $phone, string $source = SmsOptOut::SOURCE_INBOUND, ?string $keyword = null): bool
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            return false;
        }

        SmsOptOut::withoutTenancy()->updateOrCreate(
            ['customer_id' => $customer->id, 'phone' => $normalized],
            [
                'status' => SmsOptOut::STATUS_OPTED_OUT,
                'source' => $source,
                'keyword' => $keyword,
                'opted_out_at' => Carbon::now(),
            ],
        );

        return true;
    }

    /** Record an opt-in (START / UNSTOP, or an explicit consent capture). */
    public function optIn(Customer $customer, string $phone, string $source = SmsOptOut::SOURCE_INBOUND, ?string $keyword = null): bool
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            return false;
        }

        SmsOptOut::withoutTenancy()->updateOrCreate(
            ['customer_id' => $customer->id, 'phone' => $normalized],
            [
                'status' => SmsOptOut::STATUS_OPTED_IN,
                'source' => $source,
                'keyword' => $keyword,
                'opted_in_at' => Carbon::now(),
            ],
        );

        return true;
    }

    /** The one question the send path asks. */
    public function isOptedOut(int $customerId, string $phone): bool
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            return false;
        }

        return SmsOptOut::withoutTenancy()
            ->where('customer_id', $customerId)
            ->where('phone', $normalized)
            ->where('status', SmsOptOut::STATUS_OPTED_OUT)
            ->exists();
    }

    /**
     * Apply an inbound message: returns the action taken, or null when the
     * text carried no recognised keyword.
     */
    public function handleInbound(Customer $customer, string $phone, string $text): ?string
    {
        $action = $this->keywordFor($text);

        if ($action === self::ACTION_STOP) {
            return $this->optOut($customer, $phone, SmsOptOut::SOURCE_INBOUND, $this->firstWord($text))
                ? self::ACTION_STOP
                : null;
        }

        if ($action === self::ACTION_START) {
            return $this->optIn($customer, $phone, SmsOptOut::SOURCE_INBOUND, $this->firstWord($text))
                ? self::ACTION_START
                : null;
        }

        return null;
    }

    private function firstWord(string $text): string
    {
        $trimmed = trim(mb_strtolower($text));

        if ($trimmed === '') {
            return '';
        }

        $parts = preg_split('/\s+/u', $trimmed) ?: [];

        return trim((string) ($parts[0] ?? ''), " \t\n\r\0\x0B.,!?;:");
    }

    /**
     * @return list<string>
     */
    private function keywords(string $key): array
    {
        return array_map(
            static fn ($word): string => mb_strtolower(trim((string) $word)),
            (array) config('emp-sms.'.$key, []),
        );
    }
}
