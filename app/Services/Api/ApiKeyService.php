<?php

declare(strict_types=1);

namespace App\Services\Api;

use App\Models\ApiKey;
use App\Models\Customer;
use App\Services\Quota\QuotaService;
use App\Support\Api\ApiScopes;
use Illuminate\Support\Facades\Crypt;

/**
 * Lifecycle of customer API key pairs (WP-19, spec §2.14.1).
 *
 * The plaintext secret exists only in the return values of create()/regenerate()
 * — callers show it once and drop it. Verification afterwards uses the SHA-256
 * hash (pair/Bearer) or the encrypted copy (HMAC signatures).
 */
final class ApiKeyService
{
    /**
     * @param  list<string>  $ipWhitelist
     * @param  list<string>  $scopes  F-2.14.1-004 — empty means "no selection",
     *                                which grants every non-privileged scope
     *                                (see App\Support\Api\ApiScopes)
     * @return array{key: ApiKey, secret: string}
     */
    public function create(Customer $customer, string $name, array $ipWhitelist = [], array $scopes = []): array
    {
        $secret = $this->randomToken();

        $key = new ApiKey;
        $key->customer_id = $customer->id;
        $key->name = $name;
        $key->public_key = $this->randomToken();
        $key->secret_hash = hash('sha256', $secret);
        $key->secret_encrypted = Crypt::encryptString($secret);
        $key->ip_whitelist = $this->normalizeIps($ipWhitelist);
        $key->scopes = $this->normalizeScopes($customer, $scopes);
        $key->save();

        return ['key' => $key, 'secret' => $secret];
    }

    /**
     * Keep only scopes that exist AND that this customer is entitled to hold.
     * A privileged scope (`admin`) survives only while the `api.admin` D-42
     * permission is granted, so a tenant can never self-issue one by posting a
     * crafted form payload.
     *
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public function normalizeScopes(Customer $customer, array $scopes): array
    {
        $allowed = ApiScopes::ALL;

        if (app(QuotaService::class)->allows($customer, ApiScopes::ADMIN_PERMISSION)) {
            $allowed = array_merge($allowed, ApiScopes::PRIVILEGED);
        }

        return array_values(array_unique(array_filter(
            array_map(static fn ($scope): string => trim((string) $scope), $scopes),
            static fn (string $scope): bool => in_array($scope, $allowed, true),
        )));
    }

    /**
     * New secret for an existing key — the old secret stops working immediately
     * (F-2.14.1-005). The public key is unchanged so integrations only swap the
     * secret half.
     */
    public function regenerate(ApiKey $key): string
    {
        $secret = $this->randomToken();

        $key->secret_hash = hash('sha256', $secret);
        $key->secret_encrypted = Crypt::encryptString($secret);
        $key->save();

        return $secret;
    }

    public function findByPublicKey(string $publicKey): ?ApiKey
    {
        if ($publicKey === '') {
            return null;
        }

        /** @var ApiKey|null */
        return ApiKey::withoutTenancy()->where('public_key', $publicKey)->first();
    }

    /** 40 lowercase hex chars — MailWizz-sized API tokens. */
    private function randomToken(): string
    {
        return bin2hex(random_bytes(20));
    }

    /**
     * @param  list<string>  $entries
     * @return list<string>
     */
    private function normalizeIps(array $entries): array
    {
        return array_values(array_filter(array_map(
            static fn ($entry): string => trim((string) $entry),
            $entries,
        ), static fn (string $entry): bool => $entry !== ''));
    }
}
