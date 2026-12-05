<?php

declare(strict_types=1);

namespace App\Services\Api;

use Illuminate\Http\Request;

/**
 * HMAC request-signature scheme for API v1 (spec Part 5, MailWizz-compatible
 * signing; §3.25.7 "require request signature verification").
 *
 * Canonical string (joined with "\n"):
 *
 *     METHOD        uppercase HTTP verb, e.g. "POST"
 *     PATH          absolute request path without query, e.g. "/api/v1/lists"
 *     SORTED-QUERY  query pairs sorted bytewise by key (then value),
 *                   RFC 3986 encoded as key=value joined by "&"; "" when none
 *     BODY-SHA256   lowercase hex SHA-256 of the raw request body
 *                   (the empty-body hash e3b0c442... when there is no body)
 *
 * Signature = lowercase hex HMAC-SHA-256 of the canonical string keyed with
 * the API secret, sent in the X-API-SIGNATURE header. Comparison is
 * constant-time and case-insensitive.
 */
final class HmacSigner
{
    public const HEADER = 'X-API-SIGNATURE';

    public function canonicalString(string $method, string $path, array $query, string $body): string
    {
        return implode("\n", [
            strtoupper($method),
            '/'.ltrim($path, '/'),
            $this->sortedQuery($query),
            hash('sha256', $body),
        ]);
    }

    public function sign(string $method, string $path, array $query, string $body, string $secret): string
    {
        return hash_hmac('sha256', $this->canonicalString($method, $path, $query, $body), $secret);
    }

    public function signRequest(Request $request, string $secret): string
    {
        return $this->sign(
            $request->getMethod(),
            $request->getPathInfo(),
            $request->query->all(),
            (string) $request->getContent(),
            $secret,
        );
    }

    public function verify(Request $request, string $secret): bool
    {
        $provided = (string) $request->headers->get(self::HEADER, '');

        if ($provided === '') {
            return false;
        }

        return hash_equals($this->signRequest($request, $secret), strtolower($provided));
    }

    /**
     * @param  array<array-key, mixed>  $query
     */
    private function sortedQuery(array $query): string
    {
        $pairs = [];
        $this->flatten($query, '', $pairs);

        usort($pairs, static function (array $a, array $b): int {
            return $a[0] === $b[0] ? strcmp($a[1], $b[1]) : strcmp($a[0], $b[0]);
        });

        return implode('&', array_map(
            static fn (array $pair): string => $pair[0].'='.$pair[1],
            $pairs,
        ));
    }

    /**
     * Flattens nested query arrays into RFC 3986 encoded [key, value] pairs
     * using PHP bracket notation for nesting (page[size]=10 → "page%5Bsize%5D=10").
     *
     * @param  array<array-key, mixed>  $query
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    private function flatten(array $query, string $prefix, array &$pairs): void
    {
        foreach ($query as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';

            if (is_array($value)) {
                $this->flatten($value, $name, $pairs);

                continue;
            }

            $pairs[] = [rawurlencode($name), rawurlencode((string) $value)];
        }
    }
}
