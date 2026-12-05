<?php

declare(strict_types=1);

namespace App\Http\Middleware\Api;

use App\Models\ApiKey;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\IpMatcher;
use App\Services\Settings\SettingsReader;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * IP gate for API v1 (spec §3.25.7 F-3.25.7-003 global lists + §2.14.1
 * F-2.14.1-003 per-key whitelist). Runs after ApiAuthenticate. Precedence:
 * global blocklist always wins; a non-empty global allowlist must match; a
 * non-empty per-key whitelist must match. Empty lists = no restriction.
 */
final class ApiIpAllowlist
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();
        $settings = SettingsReader::api();

        if (IpMatcher::matches($ip, $settings->ipBlocklist())) {
            return $this->blocked();
        }

        $allowlist = $settings->ipAllowlist();

        if ($allowlist !== [] && ! IpMatcher::matches($ip, $allowlist)) {
            return $this->blocked();
        }

        $key = $request->attributes->get(ApiAuthenticate::ATTRIBUTE);

        if ($key instanceof ApiKey) {
            $whitelist = $key->ipWhitelist();

            if ($whitelist !== [] && ! IpMatcher::matches($ip, $whitelist)) {
                return $this->blocked();
            }
        }

        return $next($request);
    }

    private function blocked(): Response
    {
        return ApiEnvelope::error('ip_blocked', __('api.errors.ip_blocked'), 403);
    }
}
