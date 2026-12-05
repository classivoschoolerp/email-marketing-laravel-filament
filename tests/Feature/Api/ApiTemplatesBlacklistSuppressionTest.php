<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 — /api/v1/templates CRUD, /blacklist with WP-16 isolation
 * (D-74), /suppression-lists (+emails), /countries + /zones
 * (F-Endpoints-to-impleme-014/018/019/023).
 */

use App\Models\EmailTemplate;
use App\Models\GlobalBlacklistEmail;
use App\Models\SuppressionList;
use App\Settings\BlacklistSettings;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

function wp19_blacklist_isolated(bool $isolated = true): void
{
    $settings = app(BlacklistSettings::class);
    $settings->shared_across_customers = ! $isolated;
    $settings->save();
}

it('round-trips template CRUD with content through the panel saver (F-Endpoints-to-impleme-014)', function (): void {
    $ctx = ApiTestHelpers::key();

    $created = $this->postJson('/api/v1/templates', [
        'name' => 'Welcome',
        'content_html' => '<html><body>Hi [UNSUBSCRIBE_URL]</body></html>',
    ], $ctx['headers'])->assertCreated();

    $uid = $created->json('data.uid');
    expect($created->json('data.builder'))->toBe('html')
        ->and($created->json('data.content_html'))->toContain('UNSUBSCRIBE_URL');

    $this->getJson('/api/v1/templates', $ctx['headers'])->assertOk()->assertJsonCount(1, 'data');

    $this->putJson("/api/v1/templates/{$uid}", ['name' => 'Welcome v2'], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Welcome v2');

    $this->deleteJson("/api/v1/templates/{$uid}", [], $ctx['headers'])->assertOk();

    $this->getJson("/api/v1/templates/{$uid}", $ctx['headers'])->assertStatus(404);
});

it('fences templates to the key\'s tenant (tenancy fence)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $foreign = EmailTemplate::factory()->create(['customer_id' => $other['customer']->id]);

    $this->getJson('/api/v1/templates', $mine['headers'])->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/templates/{$foreign->uid}", $mine['headers'])->assertStatus(404);
    $this->deleteJson("/api/v1/templates/{$foreign->uid}", [], $mine['headers'])->assertStatus(404);

    expect(EmailTemplate::withoutTenancy()->whereKey($foreign->id)->exists())->toBeTrue();
});

it('adds, lists and deletes own blacklist rows (F-Endpoints-to-impleme-018)', function (): void {
    $ctx = ApiTestHelpers::key();

    $this->postJson('/api/v1/blacklist', [
        'email' => 'Spam@Trap.test',
        'reason' => 'trap',
    ], $ctx['headers'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'spam@trap.test')
        ->assertJsonPath('data.scope', 'customer');

    $this->postJson('/api/v1/blacklist', [
        'email' => 'baddomain.test',
        'is_domain' => true,
    ], $ctx['headers'])->assertCreated()->assertJsonPath('data.is_domain', true);

    $this->getJson('/api/v1/blacklist', $ctx['headers'])->assertOk()->assertJsonCount(2, 'data');

    $this->deleteJson('/api/v1/blacklist/spam@trap.test', [], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(GlobalBlacklistEmail::query()->where('email', 'spam@trap.test')->exists())->toBeFalse();
});

it('applies the WP-16 isolation rules to reads and never lets a customer delete foreign rows (D-74)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    GlobalBlacklistEmail::query()->create(['email' => 'mine@x.test', 'customer_id' => $mine['customer']->id]);
    GlobalBlacklistEmail::query()->create(['email' => 'other@x.test', 'customer_id' => $other['customer']->id]);
    GlobalBlacklistEmail::query()->create(['email' => 'global@x.test']);

    // Shared mode (default): every row is visible.
    $shared = $this->getJson('/api/v1/blacklist', $mine['headers'])->assertOk();
    expect(collect($shared->json('data'))->pluck('email'))->toContain('other@x.test');

    // Isolated mode: only own rows (mirrors the customer panel view).
    wp19_blacklist_isolated();
    $isolated = $this->getJson('/api/v1/blacklist', $mine['headers'])->assertOk();
    expect(collect($isolated->json('data'))->pluck('email')->all())->toBe(['mine@x.test']);

    // Deleting foreign or install-wide rows is impossible in BOTH modes.
    wp19_blacklist_isolated(false);
    $this->deleteJson('/api/v1/blacklist/other@x.test', [], $mine['headers'])->assertStatus(404);
    $this->deleteJson('/api/v1/blacklist/global@x.test', [], $mine['headers'])->assertStatus(404);

    expect(GlobalBlacklistEmail::query()->where('email', 'other@x.test')->exists())->toBeTrue()
        ->and(GlobalBlacklistEmail::query()->where('email', 'global@x.test')->exists())->toBeTrue();
});

it('creates suppression lists and adds emails through the panel service (F-Endpoints-to-impleme-019)', function (): void {
    $ctx = ApiTestHelpers::key();

    $created = $this->postJson('/api/v1/suppression-lists', [
        'name' => 'Do not contact',
    ], $ctx['headers'])->assertCreated();

    $uid = $created->json('data.uid');

    $this->postJson("/api/v1/suppression-lists/{$uid}/emails", [
        'emails' => ['a@example.com', 'b@example.com', 'a@example.com', 'invalid'],
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.added', 2)
        ->assertJsonPath('data.emails_count', 2);

    $this->postJson("/api/v1/suppression-lists/{$uid}/emails", [
        'emails' => "c@example.com\nd@example.com",
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.emails_count', 4);

    $this->getJson('/api/v1/suppression-lists', $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.0.emails_count', 4);
});

it('fences suppression lists to the key\'s tenant (tenancy fence)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $foreign = SuppressionList::query()->create([
        'customer_id' => $other['customer']->id,
        'name' => 'Foreign',
    ]);

    $this->getJson('/api/v1/suppression-lists', $mine['headers'])->assertOk()->assertJsonCount(0, 'data');
    $this->postJson("/api/v1/suppression-lists/{$foreign->uid}/emails", [
        'emails' => ['x@example.com'],
    ], $mine['headers'])->assertStatus(404);

    expect($foreign->refresh()->emails_count)->toBe(0);
});

it('lists countries and serves the honest empty zones collection (F-Endpoints-to-impleme-023)', function (): void {
    $ctx = ApiTestHelpers::key();

    $countries = $this->getJson('/api/v1/countries', $ctx['headers'])->assertOk();

    expect(collect($countries->json('data'))->firstWhere('code', 'DE'))->toBe(['code' => 'DE', 'name' => 'Germany'])
        ->and(count($countries->json('data')))->toBeGreaterThan(150);

    $this->getJson('/api/v1/zones?country=US', $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.country', 'US')
        ->assertJsonStructure(['meta' => ['note']]);

    $this->getJson('/api/v1/zones?country=XX', $ctx['headers'])->assertStatus(404);
});
