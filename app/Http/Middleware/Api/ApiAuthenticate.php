<?php

declare(strict_types=1);

namespace App\Http\Middleware\Api;

use App\Models\ApiKey;
use App\Services\Api\ApiKeyService;
use App\Services\Api\HmacSigner;
use App\Services\Quota\QuotaService;
use App\Services\Settings\SettingsReader;
use App\Support\Api\ApiEnvelope;
use App\Support\Tenancy\CurrentCustomer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * API v1 authentication (spec Part 5 + §3.25.7).
 *
 * Master switch first: ApiSettings::enabled=false → 503 for every caller
 * (F-3.25.7-001; the common.api_offline 503 is handled earlier by ApiOffline).
 *
 * Two credential schemes:
 *   1. MailWizz-compatible headers — X-API-KEY carries the public key. When
 *      signature verification is required (§3.25.7) the request MUST carry a
 *      valid X-API-SIGNATURE (see HmacSigner for the canonical string); when
 *      it is not required, the plaintext secret travels in X-API-SECRET
 *      (a valid signature is always accepted as the stronger alternative).
 *   2. Bearer token — Authorization: Bearer {public}:{secret}. Rejected while
 *      signature verification is required, since the raw secret on the wire is
 *      exactly what that switch forbids.
 *
 * On success the key's customer becomes the current tenant (global scopes make
 * every later query tenant-fenced), the key is exposed as the `api_key` request
 * attribute and last_used_at is stamped (F-2.14.1-002). A customer that cannot
 * log in or whose group lacks the `api.enabled` permission gets 403.
 */
final class ApiAuthenticate
{
    public const ATTRIBUTE = 'api_key';

    public function __construct(
        private readonly ApiKeyService $keys,
        private readonly HmacSigner $signer,
        private readonly QuotaService $quota,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $settings = SettingsReader::api();
            $enabled = $settings->enabled();
            $requireSignature = $settings->requireSignature();
        } catch (Throwable) {
            // Settings not migrated (installer boot) — behave as disabled.
            return ApiEnvelope::error('api_disabled', __('api.errors.disabled'), 503);
        }

        if (! $enabled) {
            return ApiEnvelope::error('api_disabled', __('api.errors.disabled'), 503);
        }

        [$publicKey, $secret] = $this->credentials($request);

        $key = $this->keys->findByPublicKey($publicKey);

        if (! $key instanceof ApiKey) {
            return $this->unauthenticated();
        }

        if ($requireSignature) {
            if (! $request->headers->has(HmacSigner::HEADER)) {
                return ApiEnvelope::error('signature_required', __('api.errors.signature_required'), 401);
            }

            if (! $this->signer->verify($request, $key->plainSecret())) {
                return ApiEnvelope::error('signature_invalid', __('api.errors.signature_invalid'), 401);
            }
        } elseif ($request->headers->has(HmacSigner::HEADER) && $secret === null) {
            // Optional signature scheme used voluntarily.
            if (! $this->signer->verify($request, $key->plainSecret())) {
                return ApiEnvelope::error('signature_invalid', __('api.errors.signature_invalid'), 401);
            }
        } else {
            if ($secret === null || ! $key->secretMatches($secret)) {
                return $this->unauthenticated();
            }
        }

        $customer = $key->customer;

        if ($customer === null || ! $customer->status->canLogin() || ! $this->quota->allows($customer, 'api.enabled')) {
            return ApiEnvelope::error('forbidden', __('api.errors.forbidden'), 403);
        }

        app(CurrentCustomer::class)->set($customer);
        $request->attributes->set(self::ATTRIBUTE, $key);

        ApiKey::withoutTenancy()->toBase()->where('id', $key->id)->update(['last_used_at' => now()]);

        return $next($request);
    }

    /**
     * @return array{0: string, 1: string|null} [publicKey, plaintext secret or null]
     */
    private function credentials(Request $request): array
    {
        $bearer = $request->bearerToken();

        if (is_string($bearer) && $bearer !== '' && str_contains($bearer, ':')) {
            [$public, $secret] = explode(':', $bearer, 2);

            return [$public, $secret];
        }

        $public = (string) $request->headers->get('X-API-KEY', '');
        $secret = $request->headers->get('X-API-SECRET');

        return [$public, is_string($secret) && $secret !== '' ? $secret : null];
    }

    private function unauthenticated(): Response
    {
        return ApiEnvelope::error('unauthenticated', __('api.errors.unauthenticated'), 401);
    }
}
