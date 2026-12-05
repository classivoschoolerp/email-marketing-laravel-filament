<?php

declare(strict_types=1);

namespace App\Http\Middleware\Api;

use App\Services\Settings\SettingsReader;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * CORS for API v1 (D-38): allowed origins are read from ApiSettings at request
 * time — config/cors.php is deliberately untouched. Runs OUTERMOST in the v1
 * chain so every response (401/403/429 included) carries CORS headers, and
 * answers preflight OPTIONS requests directly (an explicit OPTIONS route in
 * routes/modules/api/v1.php funnels preflights through this middleware).
 */
final class ApiCors
{
    private const ALLOWED_METHODS = 'GET, POST, PUT, PATCH, DELETE, OPTIONS';

    private const ALLOWED_HEADERS = 'Content-Type, Accept, Authorization, X-API-KEY, X-API-SECRET, X-API-SIGNATURE';

    public function handle(Request $request, Closure $next): Response
    {
        $origin = (string) $request->headers->get('Origin', '');

        if ($request->isMethod('OPTIONS')) {
            $response = response()->noContent();
            $response->headers->set('Access-Control-Allow-Methods', self::ALLOWED_METHODS);
            $response->headers->set('Access-Control-Allow-Headers', self::ALLOWED_HEADERS);
            $response->headers->set('Access-Control-Max-Age', '600');
        } else {
            $response = $next($request);
        }

        if ($origin !== '' && $this->originAllowed($origin)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Vary', 'Origin');
            $response->headers->set('Access-Control-Expose-Headers', 'X-RateLimit-Limit, X-RateLimit-Remaining, Retry-After');
        }

        return $response;
    }

    private function originAllowed(string $origin): bool
    {
        try {
            $allowed = SettingsReader::api()->corsOrigins();
        } catch (Throwable) {
            return false; // Settings not migrated yet — no cross-origin access.
        }

        foreach ($allowed as $candidate) {
            $candidate = trim($candidate);

            if ($candidate === '*') {
                return true;
            }

            if ($candidate !== '' && strcasecmp(rtrim($candidate, '/'), rtrim($origin, '/')) === 0) {
                return true;
            }
        }

        return false;
    }
}
