<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 + §3.25.7 — API v1 authentication matrix: header pair, Bearer,
 * HMAC signatures, revoked keys, disabled API, group permission, blocked
 * customers, last-used stamping.
 */

use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Services\Api\ApiKeyService;
use App\Services\Api\HmacSigner;
use App\Settings\ApiSettings;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

function wp19_auth_settings(callable $mutate): void
{
    $settings = app(ApiSettings::class);
    $mutate($settings);
    $settings->save();
}

it('rejects requests without credentials with a 401 error envelope (F-Endpoints-to-impleme-025)', function (): void {
    $this->getJson('/api/v1/lists')
        ->assertStatus(401)
        ->assertJsonStructure(['error' => ['code', 'message']])
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('rejects an unknown public key and a wrong secret (Part 5 auth)', function (): void {
    $ctx = ApiTestHelpers::key();

    $this->getJson('/api/v1/lists', ['X-API-KEY' => 'ffffffffffffffffffffffffffffffffffffffff', 'X-API-SECRET' => $ctx['secret']])
        ->assertStatus(401);

    $this->getJson('/api/v1/lists', ['X-API-KEY' => $ctx['key']->public_key, 'X-API-SECRET' => 'wrong-secret'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('authenticates the MailWizz-compatible header pair (F-2.14.1-001)', function (): void {
    $ctx = ApiTestHelpers::key();

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['pagination' => ['page', 'per_page', 'total', 'total_pages']]]);
});

it('authenticates a Bearer public:secret token (Part 5 auth)', function (): void {
    $ctx = ApiTestHelpers::key();

    $this->getJson('/api/v1/lists', ApiTestHelpers::bearerHeaders($ctx['key'], $ctx['secret']))
        ->assertOk();
});

it('rejects a revoked (deleted) key immediately (F-2.14.1-005)', function (): void {
    $ctx = ApiTestHelpers::key();

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk();

    $ctx['key']->delete();

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('regeneration invalidates the old secret while the new one works (F-2.14.1-005)', function (): void {
    $ctx = ApiTestHelpers::key();

    $newSecret = app(ApiKeyService::class)->regenerate($ctx['key']);

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertStatus(401);

    $this->getJson('/api/v1/lists', [
        'X-API-KEY' => $ctx['key']->public_key,
        'X-API-SECRET' => $newSecret,
    ])->assertOk();
});

it('requires a valid HMAC signature when signature verification is on (F-3.25.7-002)', function (): void {
    $ctx = ApiTestHelpers::key();
    wp19_auth_settings(fn (ApiSettings $s) => $s->require_signature = true);

    // Raw secret on the wire is refused…
    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'signature_required');

    // …a bad signature is refused…
    $this->getJson('/api/v1/lists', [
        'X-API-KEY' => $ctx['key']->public_key,
        HmacSigner::HEADER => str_repeat('0', 64),
    ])->assertStatus(401)->assertJsonPath('error.code', 'signature_invalid');

    // …a correct signature over the canonical string authenticates.
    $signature = app(HmacSigner::class)->sign('GET', '/api/v1/lists', [], '', $ctx['secret']);

    $this->get('/api/v1/lists', [
        'X-API-KEY' => $ctx['key']->public_key,
        'Accept' => 'application/json',
        HmacSigner::HEADER => $signature,
    ])->assertOk();
});

it('accepts a voluntary valid signature when signatures are optional (F-3.25.7-002)', function (): void {
    $ctx = ApiTestHelpers::key();

    $signature = app(HmacSigner::class)->sign('GET', '/api/v1/lists', [], '', $ctx['secret']);

    $this->get('/api/v1/lists', [
        'X-API-KEY' => $ctx['key']->public_key,
        'Accept' => 'application/json',
        HmacSigner::HEADER => $signature,
    ])->assertOk();

    $this->getJson('/api/v1/lists', [
        'X-API-KEY' => $ctx['key']->public_key,
        HmacSigner::HEADER => str_repeat('0', 64),
    ])->assertStatus(401)->assertJsonPath('error.code', 'signature_invalid');
});

it('returns 503 for every caller while the API master switch is off (F-3.25.7-001)', function (): void {
    $ctx = ApiTestHelpers::key();
    wp19_auth_settings(fn (ApiSettings $s) => $s->enabled = false);

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'api_disabled');
});

it('returns 403 when the group permission api.enabled is off (§3.25.7 + D-42)', function (): void {
    $ctx = ApiTestHelpers::key();

    $ctx['customer']->permissionOverrides()->create(['key' => 'api.enabled', 'allowed' => false]);

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('denies keys of customers who cannot log in (blocked account)', function (): void {
    $customer = Customer::factory()->blocked()->create();
    $ctx = ApiTestHelpers::key($customer);

    $this->getJson('/api/v1/lists', $ctx['headers'])
        ->assertStatus(403);
});

it('stamps last_used_at on successful authentication (F-2.14.1-002)', function (): void {
    $ctx = ApiTestHelpers::key();

    expect($ctx['key']->last_used_at)->toBeNull();

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertOk();

    expect($ctx['key']->refresh()->last_used_at)->not->toBeNull();
});

it('keeps the offline-switch 503 from WP-05 in front of authentication (F-3.25.1-008)', function (): void {
    $common = app(App\Settings\CommonSettings::class);
    $common->api_offline = true;
    $common->save();

    $ctx = ApiTestHelpers::key();

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertStatus(503);
});
