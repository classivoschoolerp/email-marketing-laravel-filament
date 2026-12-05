<?php

declare(strict_types=1);

namespace App\Http\Middleware\Api;

use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Services\Api\PruneApiRequestLogs;
use App\Services\Settings\SettingsReader;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * API request logging (spec §3.25.7 F-3.25.7-007, §2.14.1 F-2.14.1-006).
 *
 * Sits near the top of the v1 chain (inside CORS, outside auth) so failed-auth
 * and rate-limited requests are recorded too — key_id is simply null/known
 * accordingly. Toggled by ApiSettings::request_logging_enabled at request time;
 * retention pruning piggybacks here via a 1-in-N lottery (PruneApiRequestLogs)
 * instead of a new cron name (D-40).
 */
final class ApiRequestLogger
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        $response = $next($request);

        try {
            if (! SettingsReader::api()->requestLoggingEnabled()) {
                return $response;
            }

            $key = $request->attributes->get(ApiAuthenticate::ATTRIBUTE);
            $key = $key instanceof ApiKey ? $key : null;

            ApiRequestLog::query()->create([
                'api_key_id' => $key?->id,
                'customer_id' => $key?->customer_id,
                'method' => substr($request->getMethod(), 0, 10),
                'path' => substr('/'.ltrim($request->path(), '/'), 0, 500),
                'status' => $response->getStatusCode(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'ip' => $request->ip(),
            ]);

            $lottery = max(1, (int) config('emp-api.log_prune_lottery', 100));

            if (random_int(1, $lottery) === 1) {
                app(PruneApiRequestLogs::class)();
            }
        } catch (Throwable) {
            // Logging must never break the API (settings missing pre-install, etc.).
        }

        return $response;
    }
}
