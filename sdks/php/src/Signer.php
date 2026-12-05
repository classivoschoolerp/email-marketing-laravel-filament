<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Signer, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk;

/**
 * The API's HMAC request-signature scheme.
 *
 * Canonical string, joined with "\n":
 *
 *     METHOD        uppercase HTTP verb
 *     PATH          absolute request path without query, e.g. /api/v1/lists
 *     SORTED-QUERY  RFC 3986 encoded key=value pairs sorted bytewise by
 *                   key then value and joined with "&"; "" when none.
 *                   Nested arrays use PHP bracket notation, so
 *                   page[size]=10 encodes as page%5Bsize%5D=10
 *     BODY-SHA256   lowercase hex SHA-256 of the raw body ("" hashes to
 *                   e3b0c442… — that is the value for a bodyless GET)
 *
 * The signature is the lowercase hex HMAC-SHA-256 of that string keyed
 * with the API secret, sent in X-API-SIGNATURE.
 */
final class Signer
{
    public const HEADER = 'X-API-SIGNATURE';

    /**
     * @param array<string, mixed> $query
     */
    public function canonicalString(string $method, string $path, array $query, string $body): string
    {
        return implode("\n", [
            strtoupper($method),
            '/' . ltrim($path, '/'),
            $this->sortedQuery($query),
            hash('sha256', $body),
        ]);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function sign(string $method, string $path, array $query, string $body, string $secret): string
    {
        return hash_hmac('sha256', $this->canonicalString($method, $path, $query, $body), $secret);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function sortedQuery(array $query): string
    {
        $pairs = [];
        $this->flatten($query, '', $pairs);

        usort($pairs, static function (array $a, array $b): int {
            return $a[0] === $b[0] ? strcmp($a[1], $b[1]) : strcmp($a[0], $b[0]);
        });

        return implode('&', array_map(
            static fn (array $pair): string => $pair[0] . '=' . $pair[1],
            $pairs,
        ));
    }

    /**
     * @param array<array-key, mixed> $query
     * @param list<array{0: string, 1: string}> $pairs
     */
    private function flatten(array $query, string $prefix, array &$pairs): void
    {
        foreach ($query as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix . '[' . $key . ']';

            if (is_array($value)) {
                $this->flatten($value, $name, $pairs);

                continue;
            }

            $pairs[] = [rawurlencode($name), rawurlencode((string) $value)];
        }
    }
}
