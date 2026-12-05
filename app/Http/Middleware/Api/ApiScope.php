<?php

declare(strict_types=1);

namespace App\Http\Middleware\Api;

use App\Models\ApiKey;
use App\Services\Quota\QuotaService;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\ApiScopes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per-key scope enforcement (spec §2.14.1 F-2.14.1-004).
 *
 * Innermost link of the v1 chain — it runs after ApiAuthenticate has resolved
 * the key and bound the tenant, and after the rate limiter, so a scope denial
 * still counts against the caller's quota. The scope a route needs comes from
 * the {@see ApiScopes::ROUTES} table keyed by route name.
 *
 * A key with no scopes selected holds every non-privileged scope (see the
 * ApiScopes docblock), so existing integrations are unaffected. Privileged
 * scopes must be listed on the key AND backed by the `api.admin` D-42
 * permission, re-checked here on every request.
 *
 * Denial is the standard envelope: 403 `insufficient_scope` with the required
 * scope in `details.required_scope`.
 */
final class ApiScope
{
    public function __construct(private readonly QuotaService $quota) {}

    public function handle(Request $request, Closure $next): Response
    {
        $required = ApiScopes::requiredFor($request->route()?->getName());

        if ($required === null) {
            return $next($request);
        }

        $key = $request->attributes->get(ApiAuthenticate::ATTRIBUTE);

        if (! $key instanceof ApiKey) {
            return $next($request); // Unauthenticated paths never reach here.
        }

        if (! ApiScopes::keyAllows($key, $required)) {
            return $this->denied($required);
        }

        if (ApiScopes::isPrivileged($required)) {
            $customer = $key->customer;

            if ($customer === null || ! $this->quota->allows($customer, ApiScopes::ADMIN_PERMISSION)) {
                return $this->denied($required);
            }
        }

        return $next($request);
    }

    private function denied(string $required): Response
    {
        return ApiEnvelope::error(
            'insufficient_scope',
            __('api.errors.insufficient_scope', ['scope' => $required]),
            403,
            ['required_scope' => [$required]],
        );
    }
}
