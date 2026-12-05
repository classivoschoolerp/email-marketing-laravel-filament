<?php

declare(strict_types=1);

/*
 * WP-19 §2.14.1 — customer-panel API keys resource: reveal-once creation,
 * regenerate invalidation, revoke, IP whitelist editing, rate-limit display,
 * per-key request log, quota/permission gates, tenant fences.
 */

use App\Filament\Customer\Resources\ApiKeyResource;
use App\Filament\Customer\Resources\ApiKeyResource\Pages\ManageApiKeys;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\Customer;
use App\Settings\ApiSettings;
use App\Support\Api\ApiScopes;
use App\Support\Tenancy\CurrentCustomer;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\ApiTestHelpers;

beforeEach(function (): void {
    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
    Filament::setCurrentPanel(Filament::getPanel('customer'));
    app(CurrentCustomer::class)->set($this->customer);
});

afterEach(fn () => app(CurrentCustomer::class)->set(null));

/** Pulls the reveal-once modal arguments off the page component. */
function wp19_revealed(\Livewire\Features\SupportTesting\Testable $component): array
{
    $instance = $component->instance();

    expect($instance->mountedActions)->toContain('revealSecret');

    return collect($instance->mountedActionsArguments)->last() ?? [];
}

it('lists only the tenant\'s keys with created and last-used stamps (F-2.14.1-002)', function (): void {
    $own = ApiTestHelpers::key($this->customer);
    $foreign = ApiTestHelpers::key();

    $this->get(ApiKeyResource::getUrl('index', panel: 'customer'))->assertOk();

    Livewire::test(ManageApiKeys::class)
        ->assertCanSeeTableRecords([$own['key']])
        ->assertCanNotSeeTableRecords([$foreign['key']]);
});

it('creates a key pair and reveals the secret exactly once (F-2.14.1-001)', function (): void {
    $component = Livewire::test(ManageApiKeys::class)
        ->callAction('create', data: ['name' => 'CI key', 'ip_whitelist' => ['127.0.0.0/8']])
        ->assertHasNoActionErrors();

    $key = ApiKey::withoutTenancy()->where('customer_id', $this->customer->id)->sole();

    expect($key->name)->toBe('CI key')
        ->and($key->ip_whitelist)->toBe(['127.0.0.0/8']);

    $revealed = wp19_revealed($component);

    expect($revealed['public_key'] ?? null)->toBe($key->public_key)
        ->and($revealed['secret'] ?? '')->not->toBe('')
        // The reveal is honest: the shown secret is the one that verifies.
        ->and(hash('sha256', $revealed['secret']))->toBe($key->secret_hash)
        // And it is never stored in plaintext.
        ->and($key->secret_hash)->not->toBe($revealed['secret']);

    // The freshly revealed pair authenticates against the API.
    $this->getJson('/api/v1/lists', [
        'X-API-KEY' => $key->public_key,
        'X-API-SECRET' => $revealed['secret'],
    ])->assertOk();
});

it('regenerates the secret and invalidates the old one immediately (F-2.14.1-005)', function (): void {
    $ctx = ApiTestHelpers::key($this->customer);

    $component = Livewire::test(ManageApiKeys::class)
        ->callTableAction('regenerate', $ctx['key'])
        ->assertHasNoTableActionErrors();

    $revealed = wp19_revealed($component);

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertStatus(401);

    $this->getJson('/api/v1/lists', [
        'X-API-KEY' => $ctx['key']->public_key,
        'X-API-SECRET' => $revealed['secret'],
    ])->assertOk();
});

it('revokes keys via delete (F-2.14.1-005)', function (): void {
    $ctx = ApiTestHelpers::key($this->customer);

    Livewire::test(ManageApiKeys::class)
        ->callTableAction('delete', $ctx['key'])
        ->assertHasNoTableActionErrors();

    expect(ApiKey::withoutTenancy()->whereKey($ctx['key']->id)->exists())->toBeFalse();

    $this->getJson('/api/v1/lists', $ctx['headers'])->assertStatus(401);
});

it('edits the per-key IP whitelist (F-2.14.1-003)', function (): void {
    $ctx = ApiTestHelpers::key($this->customer);

    Livewire::test(ManageApiKeys::class)
        ->callTableAction('edit', $ctx['key'], data: [
            'name' => 'Renamed key',
            'ip_whitelist' => ['203.0.113.7', '10.0.0.0/8'],
        ])
        ->assertHasNoTableActionErrors();

    $key = $ctx['key']->refresh();

    expect($key->name)->toBe('Renamed key')
        ->and($key->ip_whitelist)->toBe(['203.0.113.7', '10.0.0.0/8']);
});

it('selects scopes per key and never offers admin without the permission (F-2.14.1-004)', function (): void {
    // The privileged scope is not even an option for an ordinary customer.
    expect(array_keys(ApiKeyResource::scopeOptions()))->toBe(ApiScopes::ALL)
        ->and(ApiKeyResource::scopeOptions())->not->toHaveKey(ApiScopes::ADMIN);

    // Creating with a selection stores exactly that selection.
    Livewire::test(ManageApiKeys::class)
        ->callAction('create', data: [
            'name' => 'Read-only key',
            'scopes' => [ApiScopes::LISTS_READ, ApiScopes::SUBSCRIBERS_READ],
        ])
        ->assertHasNoActionErrors();

    $key = ApiKey::withoutTenancy()->where('customer_id', $this->customer->id)->sole();

    expect($key->scopes)->toBe([ApiScopes::LISTS_READ, ApiScopes::SUBSCRIBERS_READ]);

    // Editing rewrites it, and a crafted `admin` value is dropped on the way in.
    Livewire::test(ManageApiKeys::class)
        ->callTableAction('edit', $key, data: [
            'name' => 'Read-only key',
            'scopes' => [ApiScopes::LISTS_READ, ApiScopes::ADMIN],
        ])
        ->assertHasNoTableActionErrors();

    expect($key->refresh()->scopes)->toBe([ApiScopes::LISTS_READ]);

    // Once a platform admin grants api.admin, the option appears.
    $this->customer->permissionOverrides()->create(['key' => ApiScopes::ADMIN_PERMISSION, 'allowed' => true]);

    expect(ApiKeyResource::scopeOptions())->toHaveKey(ApiScopes::ADMIN);
});

it('displays the effective rate limit from settings and matrix override (F-2.14.1-007)', function (): void {
    $ctx = ApiTestHelpers::key($this->customer);

    expect(ApiKeyResource::rateLimitDisplay($ctx['key']))->toContain('60')->toContain('1000');

    $this->customer->limitOverrides()->create(['key' => 'api_requests_per_minute', 'value' => 5]);
    expect(ApiKeyResource::rateLimitDisplay($ctx['key']->refresh()))->toContain('5');

    $settings = app(ApiSettings::class);
    $settings->rate_limit_per_minute = 0;
    $settings->rate_limit_per_hour = 0;
    $settings->save();
    $this->customer->limitOverrides()->delete();

    expect(ApiKeyResource::rateLimitDisplay($ctx['key']->refresh()))->toBe(__('api.keys.rate_limit_unlimited'));
});

it('shows the per-key request log in a modal (F-2.14.1-006)', function (): void {
    Carbon::setTestNow('2026-08-09 11:22:33');

    $ctx = ApiTestHelpers::key($this->customer);

    ApiRequestLog::query()->create([
        'api_key_id' => $ctx['key']->id,
        'customer_id' => $this->customer->id,
        'method' => 'GET',
        'path' => '/api/v1/lists',
        'status' => 200,
        'duration_ms' => 12,
        'ip' => '127.0.0.1',
    ]);

    // A second row with a failing status, so "status" is proven as a rendered
    // per-row value and not a coincidence of the 200 above.
    ApiRequestLog::query()->create([
        'api_key_id' => $ctx['key']->id,
        'customer_id' => $this->customer->id,
        'method' => 'DELETE',
        'path' => '/api/v1/lists/gone',
        'status' => 404,
        'duration_ms' => 7,
        'ip' => '127.0.0.1',
    ]);

    // Another tenant's key logged something too — it must not show up here.
    $foreign = ApiTestHelpers::key();

    ApiRequestLog::query()->create([
        'api_key_id' => $foreign['key']->id,
        'customer_id' => $foreign['customer']->id,
        'method' => 'GET',
        'path' => '/api/v1/campaigns-of-another-tenant',
        'status' => 500,
        'duration_ms' => 999,
        'ip' => '203.0.113.9',
    ]);

    Livewire::test(ManageApiKeys::class)
        ->mountTableAction('logs', $ctx['key'])
        // Endpoint …
        ->assertSee('/api/v1/lists')
        ->assertSee('/api/v1/lists/gone')
        ->assertSee('GET')
        ->assertSee('DELETE')
        // … status …
        ->assertSee('200')
        ->assertSee('404')
        // … timestamp …
        ->assertSee('2026-08-09 11:22:33')
        // … plus the duration/IP the modal also carries.
        ->assertSee('12 ms')
        ->assertSee('7 ms')
        ->assertSee('127.0.0.1')
        // Tenant fence: the relation is per-key, so a foreign row cannot leak.
        ->assertDontSee('/api/v1/campaigns-of-another-tenant')
        ->assertDontSee('203.0.113.9');

    Carbon::setTestNow();
});

it('hides creation once max_api_keys is reached (D-42 quota gate)', function (): void {
    $this->customer->limitOverrides()->create(['key' => 'max_api_keys', 'value' => 1]);

    ApiTestHelpers::key($this->customer);

    Livewire::test(ManageApiKeys::class)->assertActionHidden('create');

    expect($this->customer->can('create', ApiKey::class))->toBeFalse();
});

it('denies the whole resource without the api.enabled permission (§3.25.7 + D-42)', function (): void {
    $this->customer->permissionOverrides()->create(['key' => 'api.enabled', 'allowed' => false]);

    $this->get(ApiKeyResource::getUrl('index', panel: 'customer'))->assertForbidden();
});

it('never lets a customer act on another tenant\'s key (tenancy fence)', function (): void {
    $foreign = ApiTestHelpers::key();

    expect($this->customer->can('regenerate', $foreign['key']))->toBeFalse()
        ->and($this->customer->can('delete', $foreign['key']))->toBeFalse()
        ->and($this->customer->can('update', $foreign['key']))->toBeFalse();
});
