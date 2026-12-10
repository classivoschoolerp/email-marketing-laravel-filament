<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\ShortLink;
use Illuminate\Support\Str;

/**
 * Link shortener with click tracking (spec §2.10 F-2.10-007).
 *
 * SMS has no markup to rewrite, so shortening IS the tracking: every http(s)
 * URL in the body is replaced by /s/{code} before the message goes out. A
 * code is minted PER (customer, url, sms_log) so clicks attribute to the
 * individual recipient, which is what "clicks on short links" in the delivery
 * report (F-2.10-006) means; campaign-level totals are the sum over the
 * campaign's codes.
 *
 * Shortening also matters for billing: a 60-character URL can push a message
 * over a segment boundary, so replacing it before SegmentCounter runs is what
 * makes the counter honest.
 */
class ShortLinkService
{
    private const URL_PATTERN = '/\bhttps?:\/\/[^\s<>"\']+/iu';

    /**
     * Replace every URL in $body with a tracked short link.
     *
     * @param  array{sms_campaign_id?: int|null, sms_log_id?: int|null, subscriber_id?: int|null}  $context
     */
    public function shorten(int $customerId, string $body, array $context = []): string
    {
        return (string) preg_replace_callback(
            self::URL_PATTERN,
            function (array $match) use ($customerId, $context): string {
                $url = rtrim($match[0], '.,;:)]');
                $trailing = substr($match[0], strlen($url));

                return $this->linkFor($customerId, $url, $context)->shortUrl().$trailing;
            },
            $body,
        );
    }

    public function containsUrl(string $body): bool
    {
        return preg_match(self::URL_PATTERN, $body) === 1;
    }

    /**
     * @param  array{sms_campaign_id?: int|null, sms_log_id?: int|null, subscriber_id?: int|null}  $context
     */
    public function linkFor(int $customerId, string $url, array $context = []): ShortLink
    {
        $attributes = [
            'customer_id' => $customerId,
            'target_url' => $url,
            'sms_campaign_id' => $context['sms_campaign_id'] ?? null,
            'sms_log_id' => $context['sms_log_id'] ?? null,
            'subscriber_id' => $context['subscriber_id'] ?? null,
        ];

        $existing = ShortLink::withoutTenancy()
            ->where('customer_id', $customerId)
            ->where('target_url', $url)
            ->where('sms_campaign_id', $attributes['sms_campaign_id'])
            ->where('sms_log_id', $attributes['sms_log_id'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return ShortLink::withoutTenancy()->create($attributes + ['code' => $this->uniqueCode()]);
    }

    /** Total clicks recorded across a campaign's short links. */
    public function campaignClicks(int $campaignId): int
    {
        return (int) ShortLink::withoutTenancy()
            ->where('sms_campaign_id', $campaignId)
            ->sum('clicks_count');
    }

    private function uniqueCode(): string
    {
        $length = max(4, (int) config('emp-sms.short_code_length', 7));

        do {
            $code = Str::lower(Str::random($length));
        } while (ShortLink::withoutTenancy()->where('code', $code)->exists());

        return $code;
    }
}
