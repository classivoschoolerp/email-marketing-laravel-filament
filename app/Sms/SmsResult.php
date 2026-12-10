<?php

declare(strict_types=1);

namespace App\Sms;

/**
 * Honest outcome of a single gateway send (spec §2.10). `transient` drives
 * the retry decision exactly as App\Sending\SendResult does for email:
 * throttling, connection drops and HTTP 429/5xx may be retried; rejected
 * numbers, auth failures and bad config must not be.
 *
 * Not readonly: may be captured by queued jobs (D-46).
 */
final class SmsResult
{
    public function __construct(
        public bool $ok,
        public ?string $messageId = null,
        public ?string $error = null,
        public bool $transient = false,
    ) {}

    public static function success(?string $messageId = null): self
    {
        return new self(ok: true, messageId: $messageId);
    }

    public static function transientFailure(string $error): self
    {
        return new self(ok: false, error: $error, transient: true);
    }

    public static function permanentFailure(string $error): self
    {
        return new self(ok: false, error: $error, transient: false);
    }

    public function failed(): bool
    {
        return ! $this->ok;
    }
}
