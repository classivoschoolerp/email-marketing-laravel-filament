<?php

declare(strict_types=1);

namespace App\Http\Middleware\Api;

use App\Models\ApiKey;
use App\Services\Quota\QuotaService;
use App\Services\Settings\SettingsReader;
use App\Support\Api\ApiEnvelope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per-key rate limiting (spec §3.25.7 F-3.25.7-004 + Part 5 "Rate limiting
 * headers"). Fixed minute + hour windows keyed by api_keys.id.
 *
 * Limit resolution: per-minute honours the §3.5 matrix override
 * (`api_requests_per_minute`, D-42: <=0 = unlimited) before falling back to
 * ApiSettings::rate_limit_per_minute; per-hour comes from ApiSettings only.
 * 0 = unlimited (D-23).
 *
 * Every limited response carries X-RateLimit-Limit / X-RateLimit-Remaining for
 * the tightest active window; 429s add Retry-After + X-RateLimit-Reset.
 */
final class ApiRateLimit
{
    public function __construct(private readonly QuotaService $quota) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->attributes->get(ApiAuthenticate::ATTRIBUTE);

        if (! $key instanceof ApiKey) {
            return $next($request); // Auth failed earlier; nothing to meter.
        }

        [$perMinute, $perHour] = $this->limits($key);

        if ($perMinute === 0 && $perHour === 0) {
            return $next($request);
        }

        $now = now()->getTimestamp();
        $minuteWindow = intdiv($now, 60);
        $hourWindow = intdiv($now, 3600);

        $minuteUsed = $perMinute > 0 ? $this->hit("api-rate:{$key->id}:m:{$minuteWindow}", 120) : 0;
        $hourUsed = $perHour > 0 ? $this->hit("api-rate:{$key->id}:h:{$hourWindow}", 3700) : 0;

        if ($perMinute > 0 && $minuteUsed > $perMinute) {
            return $this->tooMany($perMinute, 60 - ($now % 60));
        }

        if ($perHour > 0 && $hourUsed > $perHour) {
            return $this->tooMany($perHour, 3600 - ($now % 3600));
        }

        $response = $next($request);

        if ($perMinute > 0) {
            $response->headers->set('X-RateLimit-Limit', (string) $perMinute);
            $response->headers->set('X-RateLimit-Remaining', (string) max(0, $perMinute - $minuteUsed));
        } else {
            $response->headers->set('X-RateLimit-Limit', (string) $perHour);
            $response->headers->set('X-RateLimit-Remaining', (string) max(0, $perHour - $hourUsed));
        }

        return $response;
    }

    /**
     * @return array{0: int, 1: int} [perMinute, perHour] — 0 = unlimited.
     */
    private function limits(ApiKey $key): array
    {
        $settings = SettingsReader::api();

        $perMinute = $settings->rateLimitPerMinute();

        $customer = $key->customer;

        if ($customer !== null) {
            $override = $this->quota->limitFor($customer, 'api_requests_per_minute');

            if ($override !== null) {
                $perMinute = max(0, $override); // D-42: -1 (unlimited) → 0 (D-23 convention).
            }
        }

        return [max(0, $perMinute), max(0, $settings->rateLimitPerHour())];
    }

    private function hit(string $cacheKey, int $ttlSeconds): int
    {
        Cache::add($cacheKey, 0, $ttlSeconds);

        return (int) Cache::increment($cacheKey);
    }

    private function tooMany(int $limit, int $retryAfter): Response
    {
        $response = ApiEnvelope::error(
            'rate_limited',
            __('api.errors.rate_limited', ['seconds' => $retryAfter]),
            429,
        );

        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', '0');
        $response->headers->set('X-RateLimit-Reset', (string) (now()->getTimestamp() + $retryAfter));
        $response->headers->set('Retry-After', (string) $retryAfter);

        return $response;
    }
}
