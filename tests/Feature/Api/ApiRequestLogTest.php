<?php

declare(strict_types=1);

/*
 * WP-19 §3.25.7 F-3.25.7-007 + §2.14.1 F-2.14.1-006 — API request logging:
 * toggle, row contents, per-key attribution, retention pruning.
 */

use App\Models\ApiRequestLog;
use App\Services\Api\PruneApiRequestLogs;
use App\Settings\ApiSettings;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

function wp19_log_settings(callable $mutate): void
{
    $settings = app(ApiSettings::class);
    $mutate($settings);
    $settings->save();
}

it('writes no rows while request logging is off (F-3.25.7-007)', function (): void {
    $ctx = ApiTestHelpers::key();

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk();

    expect(ApiRequestLog::query()->count())->toBe(0);
});

it('records method, path, status, duration and ip per key when enabled (F-2.14.1-006)', function (): void {
    $ctx = ApiTestHelpers::key();
    wp19_log_settings(fn (ApiSettings $s) => $s->request_logging_enabled = true);

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk();

    $log = ApiRequestLog::query()->sole();

    expect($log->api_key_id)->toBe($ctx['key']->id)
        ->and($log->customer_id)->toBe($ctx['customer']->id)
        ->and($log->method)->toBe('GET')
        ->and($log->path)->toBe('/api/v1/lists')
        ->and($log->status)->toBe(200)
        ->and($log->ip)->not->toBeNull();
});

it('logs failed-auth requests with a null key id (F-3.25.7-007)', function (): void {
    wp19_log_settings(fn (ApiSettings $s) => $s->request_logging_enabled = true);

    $this->getJson('/api/v1/lists')->assertStatus(401);

    $log = ApiRequestLog::query()->sole();

    expect($log->api_key_id)->toBeNull()
        ->and($log->status)->toBe(401);
});

it('prunes rows past the retention window and keeps everything on 0 (F-3.25.7-007, D-23)', function (): void {
    $ctx = ApiTestHelpers::key();

    ApiRequestLog::query()->create([
        'api_key_id' => $ctx['key']->id,
        'customer_id' => $ctx['customer']->id,
        'method' => 'GET',
        'path' => '/api/v1/lists',
        'status' => 200,
        'duration_ms' => 5,
        'ip' => '127.0.0.1',
        'created_at' => now()->subDays(90),
    ]);

    wp19_log_settings(fn (ApiSettings $s) => $s->request_log_retention_days = 0);
    expect(app(PruneApiRequestLogs::class)())->toBe(0);

    wp19_log_settings(fn (ApiSettings $s) => $s->request_log_retention_days = 30);
    expect(app(PruneApiRequestLogs::class)())->toBe(1)
        ->and(ApiRequestLog::query()->count())->toBe(0);
});

it('runs the prune lottery from the middleware without a dedicated cron (D-40)', function (): void {
    config(['emp-api.log_prune_lottery' => 1]); // 1-in-1 — always prune.

    $ctx = ApiTestHelpers::key();
    wp19_log_settings(function (ApiSettings $s): void {
        $s->request_logging_enabled = true;
        $s->request_log_retention_days = 30;
    });

    ApiRequestLog::query()->create([
        'api_key_id' => null,
        'customer_id' => null,
        'method' => 'GET',
        'path' => '/api/v1/old',
        'status' => 200,
        'duration_ms' => 5,
        'ip' => '127.0.0.1',
        'created_at' => now()->subDays(90),
    ]);

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk();

    expect(ApiRequestLog::query()->where('path', '/api/v1/old')->exists())->toBeFalse()
        ->and(ApiRequestLog::query()->where('path', '/api/v1/lists')->exists())->toBeTrue();
});
