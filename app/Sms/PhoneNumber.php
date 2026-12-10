<?php

declare(strict_types=1);

namespace App\Sms;

/**
 * Minimal E.164 normalisation for the SMS module (spec §2.10).
 *
 * Deliberately NOT a full libphonenumber port — no country metadata is
 * vendored, so this cannot infer a country from a national number. What it
 * DOES guarantee is that the same subscriber number always collapses to one
 * canonical string, which is what the opt-out register and the per-recipient
 * idempotency depend on:
 *
 *   "+1 (555) 010-0"  →  "+15550100"
 *   "0015550100"      →  "+15550100"   (00 = international prefix)
 *   "15550100"        →  "+15550100"   (bare digits assumed international)
 *
 * A number with no digits at all is rejected (null), and anything shorter
 * than E.164's minimum of 8 digits or longer than 15 is rejected too — those
 * are typos or short codes, and silently sending to them wastes credits.
 */
final class PhoneNumber
{
    public const MIN_DIGITS = 8;

    public const MAX_DIGITS = 15;

    public static function normalize(?string $raw): ?string
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

        $hadPlus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (! $hadPlus && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        $digits = ltrim($digits, '0');

        if ($digits === '' || strlen($digits) < self::MIN_DIGITS || strlen($digits) > self::MAX_DIGITS) {
            return null;
        }

        return '+'.$digits;
    }

    public static function isValid(?string $raw): bool
    {
        return self::normalize($raw) !== null;
    }
}
