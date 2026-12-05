<?php

declare(strict_types=1);

/*
 * Part 5 F-Endpoints-to-impleme-015 — `GET|POST|PUT|DELETE /delivery-servers`.
 *
 * Pins the three decisions the endpoint has to honour:
 *   D-47  servers.delivery.add permission + the per-type whitelist chain;
 *   D-48  password / api_key / dkim_private_key never appear in a response;
 *   D-53  system rows are visible but strictly read-only for a customer.
 */

use App\Enums\DeliveryServerStatus;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DeliveryServer;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('round-trips delivery-server CRUD through the envelope (F-Endpoints-to-impleme-015)', function (): void {
    $ctx = ApiTestHelpers::key();

    $created = $this->postJson('/api/v1/delivery-servers', [
        'type' => 'smtp',
        'name' => 'Primary SMTP',
        'hostname' => 'smtp.acme.test',
        'port' => 587,
        'protocol' => 'tls',
        'username' => 'acme',
        'password' => 'sup3rsecret',
        'from_email' => 'news@acme.test',
        'status' => 'active',
    ], $ctx['headers'])->assertCreated();

    $uid = $created->json('data.uid');

    expect($uid)->not->toBeNull();

    $created->assertJsonPath('data.type', 'smtp')
        ->assertJsonPath('data.name', 'Primary SMTP')
        ->assertJsonPath('data.hostname', 'smtp.acme.test')
        ->assertJsonPath('data.port', 587)
        ->assertJsonPath('data.protocol', 'tls')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.is_system', false)
        ->assertJsonPath('data.editable', true)
        ->assertJsonPath('data.has_password', true);

    $this->getJson('/api/v1/delivery-servers', $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.0.uid', $uid)
        ->assertJsonPath('meta.pagination.total', 1);

    $this->getJson("/api/v1/delivery-servers/{$uid}", $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Primary SMTP');

    $this->putJson("/api/v1/delivery-servers/{$uid}", [
        'name' => 'Renamed SMTP',
        'hourly_quota' => 500,
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed SMTP')
        ->assertJsonPath('data.hourly_quota', 500)
        // Omitting the secret must not wipe it.
        ->assertJsonPath('data.has_password', true);

    $this->deleteJson("/api/v1/delivery-servers/{$uid}", [], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    $this->getJson("/api/v1/delivery-servers/{$uid}", $ctx['headers'])->assertStatus(404);
});

it('never returns a delivery-server secret in any response (D-48, F-Endpoints-to-impleme-015)', function (): void {
    $ctx = ApiTestHelpers::key();

    $server = DeliveryServer::factory()->create([
        'customer_id' => $ctx['customer']->id,
        'type' => 'smtp',
        'password' => 'plain-text-password',
        'api_key' => 'plain-text-api-key',
        'dkim_private_key' => 'plain-text-dkim-key',
    ]);

    $responses = [
        $this->getJson('/api/v1/delivery-servers', $ctx['headers'])->assertOk(),
        $this->getJson("/api/v1/delivery-servers/{$server->uid}", $ctx['headers'])->assertOk(),
        $this->putJson("/api/v1/delivery-servers/{$server->uid}", ['name' => 'Touched'], $ctx['headers'])->assertOk(),
    ];

    foreach ($responses as $response) {
        $payload = $response->getContent();

        expect($payload)->not->toContain('plain-text-password')
            ->and($payload)->not->toContain('plain-text-api-key')
            ->and($payload)->not->toContain('plain-text-dkim-key');

        $response->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.api_key')
            ->assertJsonMissingPath('data.dkim_private_key')
            ->assertJsonMissingPath('data.validation_token');
    }

    // The presence flags are the only thing that leaks, and only as booleans.
    $this->getJson("/api/v1/delivery-servers/{$server->uid}", $ctx['headers'])
        ->assertJsonPath('data.has_password', true)
        ->assertJsonPath('data.has_api_key', true)
        ->assertJsonPath('data.has_dkim_private_key', true);

    // Still encrypted at rest (D-48), and still the value that was written.
    // toBase() skips the model casts, so this reads the raw column.
    expect($server->refresh()->password)->toBe('plain-text-password')
        ->and(DeliveryServer::withoutTenancy()->toBase()->where('id', $server->id)->value('password'))
        ->not->toBe('plain-text-password');
});

it('lets a customer read but never write a system delivery server (D-53, F-Endpoints-to-impleme-015)', function (): void {
    $group = CustomerGroup::factory()->create();
    $customer = Customer::factory()->create(['customer_group_id' => $group->id]);
    $ctx = ApiTestHelpers::key($customer);

    // customer_groups NULL = assigned to every group.
    $system = DeliveryServer::factory()->system()->create([
        'name' => 'Platform relay',
        'customer_groups' => null,
    ]);

    $this->getJson('/api/v1/delivery-servers', $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.0.uid', $system->uid)
        ->assertJsonPath('data.0.is_system', true)
        ->assertJsonPath('data.0.editable', false);

    $this->getJson("/api/v1/delivery-servers/{$system->uid}", $ctx['headers'])->assertOk();

    $this->putJson("/api/v1/delivery-servers/{$system->uid}", ['name' => 'Hijacked'], $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');

    $this->deleteJson("/api/v1/delivery-servers/{$system->uid}", [], $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');

    $fresh = DeliveryServer::withoutTenancy()->whereKey($system->id)->first();

    expect($fresh)->not->toBeNull()
        ->and($fresh->name)->toBe('Platform relay')
        ->and($fresh->deleted_at)->toBeNull();

    // An admin-locked row of the customer's own is read-only too (F-2.9.2-040).
    $locked = DeliveryServer::factory()->locked()->create(['customer_id' => $customer->id]);

    $this->putJson("/api/v1/delivery-servers/{$locked->uid}", ['name' => 'Nope'], $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');
});

it('applies the D-47 permission and type-whitelist chain on create (F-Endpoints-to-impleme-015)', function (): void {
    $ctx = ApiTestHelpers::key();

    // Unknown driver key — 422, not a 500.
    $this->postJson('/api/v1/delivery-servers', [
        'type' => 'not-a-real-driver',
        'name' => 'Ghost',
    ], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');

    // servers.delivery.add revoked (D-42/D-43 override) — 403.
    $ctx['customer']->permissionOverrides()->create(['key' => 'servers.delivery.add', 'allowed' => false]);

    $this->postJson('/api/v1/delivery-servers', [
        'type' => 'smtp',
        'name' => 'Denied',
    ], $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'quota_exceeded');

    $ctx['customer']->permissionOverrides()->delete();

    // Driver type not whitelisted for this customer — 403.
    $ctx['customer']->permissionOverrides()->create(['key' => 'servers.type.smtp', 'allowed' => false]);

    $this->postJson('/api/v1/delivery-servers', [
        'type' => 'smtp',
        'name' => 'Wrong type',
    ], $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');

    expect(DeliveryServer::withoutTenancy()->where('customer_id', $ctx['customer']->id)->count())->toBe(0);
});

it('fences delivery servers to the key\'s tenant (tenancy fence, F-Endpoints-to-impleme-015)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $foreign = DeliveryServer::factory()->create([
        'customer_id' => $other['customer']->id,
        'name' => 'Their server',
        'status' => DeliveryServerStatus::Active,
    ]);

    $this->getJson('/api/v1/delivery-servers', $mine['headers'])
        ->assertOk()
        ->assertJsonPath('meta.pagination.total', 0);

    $this->getJson("/api/v1/delivery-servers/{$foreign->uid}", $mine['headers'])->assertStatus(404);
    $this->putJson("/api/v1/delivery-servers/{$foreign->uid}", ['name' => 'X'], $mine['headers'])->assertStatus(404);
    $this->deleteJson("/api/v1/delivery-servers/{$foreign->uid}", [], $mine['headers'])->assertStatus(404);

    $fresh = DeliveryServer::withoutTenancy()->whereKey($foreign->id)->first();

    expect($fresh)->not->toBeNull()
        ->and($fresh->name)->toBe('Their server')
        ->and($fresh->deleted_at)->toBeNull();
});
