<?php

declare(strict_types=1);

namespace App\Services\Sms;

use RuntimeException;

/**
 * An SMS the platform refuses to accept (spec §2.10). `errorCode` is the
 * stable machine identifier the API renders into the Part 5 error envelope.
 */
final class SmsRejection extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function disabled(): self
    {
        return new self('sms_disabled', __('sms.errors.disabled'), 403);
    }

    public static function noGateway(): self
    {
        return new self('no_gateway', __('sms.errors.no_gateway'), 422);
    }

    public static function invalidNumber(string $number): self
    {
        return new self('invalid_number', __('sms.errors.invalid_number', ['number' => $number]), 422);
    }

    public static function optedOut(): self
    {
        return new self('opted_out', __('sms.errors.opted_out'), 422);
    }

    public static function noCredits(): self
    {
        return new self('no_credits', __('sms.errors.no_credits'), 422);
    }

    public static function emptyBody(): self
    {
        return new self('validation_failed', __('sms.errors.empty_body'), 422);
    }
}
