<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 — /api/v1/lists CRUD + counters + tenant fences
 * (F-Endpoints-to-impleme-001/002).
 */

use App\Enums\SubscriberStatus;
use App\Models\EmailList;
use App\Models\Subscriber;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('round-trips list CRUD through the envelope (F-Endpoints-to-impleme-001)', function (): void {
    $ctx = ApiTestHelpers::key();

    $created = $this->postJson('/api/v1/lists', [
        'name' => 'Newsletter',
        'from_name' => 'Acme',
        'from_email' => 'news@acme.test',
        'opt_in' => 'double',
    ], $ctx['headers'])->assertCreated();

    $uid = $created->json('data.uid');
    expect($uid)->not->toBeNull()
        ->and($created->json('data.opt_in'))->toBe('double');

    $this->getJson("/api/v1/lists/{$uid}", $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Newsletter');

    $this->putJson("/api/v1/lists/{$uid}", ['name' => 'Renamed'], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed');

    $this->deleteJson("/api/v1/lists/{$uid}", [], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    $this->getJson("/api/v1/lists/{$uid}", $ctx['headers'])->assertStatus(404);

    expect(EmailList::withoutTenancy()->where('uid', $uid)->exists())->toBeFalse();
});

it('returns live per-status counters on the detail endpoint (F-Endpoints-to-impleme-002)', function (): void {
    $ctx = ApiTestHelpers::key();

    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);
    Subscriber::factory()->count(2)->create(['list_id' => $list->id, 'status' => SubscriberStatus::Confirmed]);
    Subscriber::factory()->create(['list_id' => $list->id, 'status' => SubscriberStatus::Unsubscribed]);

    $this->getJson("/api/v1/lists/{$list->uid}", $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.counters.subscribers', 3)
        ->assertJsonPath('data.counters.by_status.confirmed', 2)
        ->assertJsonPath('data.counters.by_status.unsubscribed', 1)
        ->assertJsonStructure(['data' => ['counters' => ['bounces' => ['hard', 'soft']]]]);
});

it('never exposes another customer\'s lists — index or by uid (tenancy fence)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $foreign = EmailList::factory()->create(['customer_id' => $other['customer']->id, 'name' => 'Foreign']);
    EmailList::factory()->create(['customer_id' => $mine['customer']->id, 'name' => 'Own']);

    $index = $this->getJson('/api/v1/lists', $mine['headers'])->assertOk();

    expect(collect($index->json('data'))->pluck('name'))->toContain('Own')->not->toContain('Foreign');

    $this->getJson("/api/v1/lists/{$foreign->uid}", $mine['headers'])->assertStatus(404);
    $this->putJson("/api/v1/lists/{$foreign->uid}", ['name' => 'Stolen'], $mine['headers'])->assertStatus(404);
    $this->deleteJson("/api/v1/lists/{$foreign->uid}", [], $mine['headers'])->assertStatus(404);

    expect(EmailList::withoutTenancy()->where('uid', $foreign->uid)->value('name'))->toBe('Foreign');
});

it('enforces the max_lists quota on create (D-42)', function (): void {
    $ctx = ApiTestHelpers::key();
    $ctx['customer']->limitOverrides()->create(['key' => 'max_lists', 'value' => 1]);

    EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);

    $this->postJson('/api/v1/lists', [
        'name' => 'Two',
        'from_name' => 'Acme',
        'from_email' => 'news@acme.test',
    ], $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'quota_exceeded');
});
