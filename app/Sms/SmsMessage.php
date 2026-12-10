<?php

declare(strict_types=1);

namespace App\Sms;

/**
 * Transport-agnostic outbound SMS DTO — the SMS analogue of
 * App\Sending\Message and the seam between the SMS module and its gateway
 * drivers (spec §2.10 F-2.10-002). Nothing in App\Sms references campaigns,
 * subscribers or Filament.
 *
 * Properties are deliberately NOT readonly: instances may travel inside
 * queued jobs and readonly promoted props break unserialization (D-46).
 */
final class SmsMessage
{
    public function __construct(
        public string $to,
        public string $body,
        public ?string $senderId = null,
        /** Provider-visible reference (our sms_logs uid) for delivery reports. */
        public ?string $reference = null,
        /** Absolute URL the gateway should POST delivery reports to. */
        public ?string $callbackUrl = null,
    ) {}
}
