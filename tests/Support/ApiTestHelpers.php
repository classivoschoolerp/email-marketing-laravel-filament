<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\ApiKey;
use App\Models\Customer;
use App\Services\Api\ApiKeyService;
use App\Support\Api\ApiScopes;

/**
 * WP-19 test scaffolding: creates a customer + API key pair and returns the
 * ready-to-send auth headers (MailWizz-compatible header pair by default).
 */
final class ApiTestHelpers
{
    /**
     * @param  list<string>  $ipWhitelist
     * @return array{customer: Customer, key: ApiKey, secret: string, headers: array<string, string>}
     */
    public static function key(?Customer $customer = null, array $ipWhitelist = []): array
    {
        $customer ??= Customer::factory()->create();

        $result = app(ApiKeyService::class)->create($customer, 'Test key', $ipWhitelist);

        return [
            'customer' => $customer,
            'key' => $result['key'],
            'secret' => $result['secret'],
            'headers' => [
                'X-API-KEY' => $result['key']->public_key,
                'X-API-SECRET' => $result['secret'],
                'Accept' => 'application/json',
            ],
        ];
    }

    /**
     * A key with an explicit scope selection (F-2.14.1-004). Scopes the
     * customer is not entitled to hold are dropped by ApiKeyService, which is
     * the point of routing through it here rather than writing the column.
     *
     * @param  list<string>  $scopes
     * @return array{customer: Customer, key: ApiKey, secret: string, headers: array<string, string>}
     */
    public static function scopedKey(array $scopes, ?Customer $customer = null): array
    {
        $customer ??= Customer::factory()->create();

        $result = app(ApiKeyService::class)->create($customer, 'Scoped key', [], $scopes);

        return [
            'customer' => $customer,
            'key' => $result['key'],
            'secret' => $result['secret'],
            'headers' => [
                'X-API-KEY' => $result['key']->public_key,
                'X-API-SECRET' => $result['secret'],
                'Accept' => 'application/json',
            ],
        ];
    }

    /**
     * A key whose owner is allowed to hold the privileged `admin` scope
     * (F-Endpoints-to-impleme-022): the `api.admin` matrix permission is denied
     * by default, so a platform admin has to grant it first.
     *
     * @return array{customer: Customer, key: ApiKey, secret: string, headers: array<string, string>}
     */
    public static function adminKey(?Customer $customer = null): array
    {
        $customer ??= Customer::factory()->create();
        $customer->permissionOverrides()->create(['key' => ApiScopes::ADMIN_PERMISSION, 'allowed' => true]);

        return self::scopedKey([ApiScopes::ADMIN], $customer);
    }

    /**
     * @return array<string, string>
     */
    public static function bearerHeaders(ApiKey $key, string $secret): array
    {
        return [
            'Authorization' => 'Bearer '.$key->public_key.':'.$secret,
            'Accept' => 'application/json',
        ];
    }
}
