<?php

declare(strict_types=1);

/*
 * WP-19 §3.25.7 — IP allow/block lists + per-key rate limiting with
 * X-RateLimit-* / Retry-After headers (F-3.25.7-003/004,
 * F-Endpoints-to-impleme-026).
 */

use App\Settings\ApiSettings;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

function wp19_ip_settings(callable $mutate): void
{
    $settings = app(ApiSettings::class);
    $mutate($settings);
    $settings->save();
}

it('blocks requests whose IP is on the global blocklist (F-3.25.7-003)', function (): void {
    $ctx = ApiTestHelpers::key();
    wp19_ip_settings(fn (ApiSettings $s) => $s->ip_blocklist = ['127.0.0.1']);

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'ip_blocked');
});

it('enforces a non-empty global allowlist (F-3.25.7-003)', function (): void {
    $ctx = ApiTestHelpers::key();
    wp19_ip_settings(fn (ApiSettings $s) => $s->ip_allowlist = ['203.0.113.0/24']);

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'ip_blocked');

    wp19_ip_settings(fn (ApiSettings $s) => $s->ip_allowlist = ['127.0.0.0/8']);

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk();
});

it('enforces the per-key IP whitelist including CIDR entries (F-2.14.1-003)', function (): void {
    $blocked = ApiTestHelpers::key(ipWhitelist: ['203.0.113.7']);

    $this->getJson('/api/v1/lists', $blocked['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'ip_blocked');

    $allowed = ApiTestHelpers::key(ipWhitelist: ['127.0.0.0/8']);

    $this->getJson('/api/v1/lists', $allowed['headers'])->assertOk();
});

it('rate limits per key per minute with headers and Retry-After (F-3.25.7-004, F-Endpoints-to-impleme-026)', function (): void {
    $this->travelTo(now()->startOfHour());

    $ctx = ApiTestHelpers::key();
    wp19_ip_settings(function (ApiSettings $s): void {
        $s->rate_limit_per_minute = 2;
        $s->rate_limit_per_hour = 0;
    });

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertOk()
        ->assertHeader('X-RateLimit-Limit', '2')
        ->assertHeader('X-RateLimit-Remaining', '1');

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertOk()
        ->assertHeader('X-RateLimit-Remaining', '0');

    $response = $this->getJson('/api/v1/lists', $ctx['headers']);
    $response->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('X-RateLimit-Limit', '2')
        ->assertHeader('X-RateLimit-Remaining', '0');

    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)
        ->and($response->headers->has('X-RateLimit-Reset'))->toBeTrue();
});

it('meters each key separately (per-key limits, §3.25.7)', function (): void {
    $this->travelTo(now()->startOfHour());
    wp19_ip_settings(function (ApiSettings $s): void {
        $s->rate_limit_per_minute = 1;
        $s->rate_limit_per_hour = 0;
    });

    $first = ApiTestHelpers::key();
    $second = ApiTestHelpers::key();

    $this->getJson('/api/v1/lists', $first['headers'])->assertOk();
    $this->getJson('/api/v1/lists', $first['headers'])->assertStatus(429);
    $this->getJson('/api/v1/lists', $second['headers'])->assertOk();
});

it('applies the hourly window when the minute window is unlimited (F-3.25.7-004)', function (): void {
    $this->travelTo(now()->startOfHour());

    $ctx = ApiTestHelpers::key();
    wp19_ip_settings(function (ApiSettings $s): void {
        $s->rate_limit_per_minute = 0;
        $s->rate_limit_per_hour = 2;
    });

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk()->assertHeader('X-RateLimit-Limit', '2');
    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk();
    $this->getJson('/api/v1/lists', $ctx['headers'])->assertStatus(429);
});

it('treats 0 as unlimited (D-23)', function (): void {
    $ctx = ApiTestHelpers::key();
    wp19_ip_settings(function (ApiSettings $s): void {
        $s->rate_limit_per_minute = 0;
        $s->rate_limit_per_hour = 0;
    });

    foreach (range(1, 5) as $i) {
        $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk();
    }
});

it('lets the §3.5 matrix api_requests_per_minute override beat the global setting (D-42)', function (): void {
    $this->travelTo(now()->startOfHour());

    $ctx = ApiTestHelpers::key();
    wp19_ip_settings(function (ApiSettings $s): void {
        $s->rate_limit_per_minute = 100;
        $s->rate_limit_per_hour = 0;
    });

    $ctx['customer']->limitOverrides()->create(['key' => 'api_requests_per_minute', 'value' => 1]);

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk()->assertHeader('X-RateLimit-Limit', '1');
    $this->getJson('/api/v1/lists', $ctx['headers'])->assertStatus(429);
});
