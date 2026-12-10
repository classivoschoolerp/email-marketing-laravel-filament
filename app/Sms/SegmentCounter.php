<?php

declare(strict_types=1);

namespace App\Sms;

/**
 * GSM-03.38 vs UCS-2 detection and segment counting (spec §2.10 F-2.10-001
 * "character/segment counter, unicode detection").
 *
 * The maths is the GSM standard, not an approximation:
 *
 *  - GSM-7: the basic alphabet plus the extension table (^{}\[~]|€), where an
 *    extension character costs TWO septets. A single message holds 160
 *    septets; a concatenated message spends 7 septets per part on the UDH,
 *    leaving 153.
 *  - UCS-2: any character outside the GSM alphabet forces the whole message
 *    to UCS-2. Length is counted in UTF-16 code units, so an emoji outside
 *    the BMP costs 2. A single message holds 70 units, concatenated parts 67.
 *
 * count() returns exactly what the gateway will bill, which is what the UI
 * counter must show and what sms_logs.credits records.
 */
final class SegmentCounter
{
    public const ENCODING_GSM7 = 'gsm7';

    public const ENCODING_UCS2 = 'ucs2';

    public const GSM7_SINGLE = 160;

    public const GSM7_CONCAT = 153;

    public const UCS2_SINGLE = 70;

    public const UCS2_CONCAT = 67;

    /**
     * The GSM 03.38 basic character set.
     *
     * The `$` is escaped: PHP identifiers accept bytes 0x80–0xFF, so an
     * unescaped `$¥` inside a double-quoted string parses as a variable and
     * the constant stops being a constant expression.
     */
    private const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
        .'¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';

    /** Extension-table characters — two septets each. */
    private const GSM_EXTENDED = '^{}\\[~]|€';

    /**
     * @return array{encoding: string, characters: int, units: int, segments: int, remaining: int}
     *                                                                                             characters = user-visible length; units = billable septets/code units
     */
    public function count(string $body): array
    {
        $unicode = ! $this->isGsm7($body);

        $units = $unicode ? $this->ucs2Units($body) : $this->gsm7Units($body);
        [$single, $concat] = $unicode
            ? [self::UCS2_SINGLE, self::UCS2_CONCAT]
            : [self::GSM7_SINGLE, self::GSM7_CONCAT];

        if ($units === 0) {
            $segments = 0;
            $remaining = $single;
        } elseif ($units <= $single) {
            $segments = 1;
            $remaining = $single - $units;
        } else {
            $segments = (int) ceil($units / $concat);
            $remaining = ($segments * $concat) - $units;
        }

        return [
            'encoding' => $unicode ? self::ENCODING_UCS2 : self::ENCODING_GSM7,
            'characters' => (int) mb_strlen($body, 'UTF-8'),
            'units' => $units,
            'segments' => $segments,
            'remaining' => $remaining,
        ];
    }

    public function segments(string $body): int
    {
        return $this->count($body)['segments'];
    }

    public function encoding(string $body): string
    {
        return $this->count($body)['encoding'];
    }

    public function isUnicode(string $body): bool
    {
        return ! $this->isGsm7($body);
    }

    private function isGsm7(string $body): bool
    {
        foreach ($this->characters($body) as $character) {
            if (! $this->inGsmAlphabet($character)) {
                return false;
            }
        }

        return true;
    }

    private function gsm7Units(string $body): int
    {
        $units = 0;

        foreach ($this->characters($body) as $character) {
            $units += mb_strpos(self::GSM_EXTENDED, $character, 0, 'UTF-8') === false ? 1 : 2;
        }

        return $units;
    }

    /** UTF-16 code units — astral-plane characters (most emoji) cost two. */
    private function ucs2Units(string $body): int
    {
        $units = 0;

        foreach ($this->characters($body) as $character) {
            $code = mb_ord($character, 'UTF-8');
            $units += ($code !== false && $code > 0xFFFF) ? 2 : 1;
        }

        return $units;
    }

    private function inGsmAlphabet(string $character): bool
    {
        return mb_strpos(self::GSM_BASIC, $character, 0, 'UTF-8') !== false
            || mb_strpos(self::GSM_EXTENDED, $character, 0, 'UTF-8') !== false;
    }

    /** @return list<string> */
    private function characters(string $body): array
    {
        return $body === '' ? [] : (preg_split('//u', $body, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
