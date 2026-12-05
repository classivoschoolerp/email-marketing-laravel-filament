<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 — /api/v1/lists/{uid}/subscribers: CRUD, duplicate strategies,
 * blacklist guard, real-time verification gate, bulk sync/queued, search,
 * unsubscribe endpoints, tenant fences (F-Endpoints-to-impleme-003..007).
 */

use App\Enums\SubscriberStatus;
use App\Jobs\Api\ProcessSubscriberBulkChunk;
use App\Models\EmailList;
use App\Models\GlobalBlacklistEmail;
use App\Models\ListField;
use App\Models\Subscriber;
use App\Services\Verification\RealTimeGate;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

function wp19_list(array $ctx): EmailList
{
    return EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);
}

it('creates a subscriber with typed custom fields and api source (F-Endpoints-to-impleme-003)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    ListField::factory()->create([
        'list_id' => $list->id,
        'tag' => 'FNAME',
        'type' => 'text',
        'label' => 'First name',
    ]);

    $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'Jane@Example.com',
        'fields' => ['FNAME' => 'Jane'],
    ], $ctx['headers'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'jane@example.com')
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.source', 'api')
        ->assertJsonPath('data.fields.FNAME', 'Jane');
});

it('rejects invalid custom field values per ListFieldType (F-Endpoints-to-impleme-003)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    ListField::factory()->create([
        'list_id' => $list->id,
        'tag' => 'AGE',
        'type' => 'number',
        'label' => 'Age',
    ]);

    $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'jane@example.com',
        'fields' => ['AGE' => 'not-a-number'],
    ], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');

    expect(Subscriber::withoutTenancy()->where('email', 'jane@example.com')->exists())->toBeFalse();
});

it('returns 409 on duplicates unless on_duplicate=update (F-Endpoints-to-impleme-003)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    Subscriber::factory()->create([
        'list_id' => $list->id,
        'email' => 'dupe@example.com',
        'status' => SubscriberStatus::Unconfirmed,
    ]);

    $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'dupe@example.com',
    ], $ctx['headers'])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'duplicate_subscriber');

    $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'dupe@example.com',
        'status' => 'confirmed',
        'on_duplicate' => 'update',
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed');
});

it('skips blacklisted addresses with the import-guard semantics (WP-16, D-74)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    GlobalBlacklistEmail::query()->create(['email' => 'bad@example.com']);

    $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'bad@example.com',
    ], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'email_blacklisted');

    expect(Subscriber::withoutTenancy()->where('email', 'bad@example.com')->exists())->toBeFalse();
});

it('runs the RealTimeGate at the API insert hook (§2.9.12)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    $this->mock(RealTimeGate::class)
        ->shouldReceive('rejects')
        ->once()
        ->andReturn('undeliverable');

    $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'gate@example.com',
    ], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'email_rejected');

    expect(Subscriber::withoutTenancy()->where('email', 'gate@example.com')->exists())->toBeFalse();
});

it('processes small bulk payloads synchronously with per-item results (F-Endpoints-to-impleme-004)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    Subscriber::factory()->create(['list_id' => $list->id, 'email' => 'existing@example.com']);

    $response = $this->postJson("/api/v1/lists/{$list->uid}/subscribers/bulk", [
        'subscribers' => [
            ['email' => 'one@example.com'],
            ['email' => 'existing@example.com', 'status' => 'unsubscribed'],
            ['email' => 'not-an-email'],
        ],
    ], $ctx['headers'])->assertOk();

    expect($response->json('data.queued'))->toBeFalse()
        ->and($response->json('data.summary.created'))->toBe(1)
        ->and($response->json('data.summary.updated'))->toBe(1);

    expect(Subscriber::withoutTenancy()->where('email', 'one@example.com')->exists())->toBeTrue()
        ->and((string) Subscriber::withoutTenancy()->where('email', 'existing@example.com')->toBase()->value('status'))
        ->toBe(SubscriberStatus::Unsubscribed->value);
});

it('queues large bulk payloads in chunks (F-Endpoints-to-impleme-004)', function (): void {
    Queue::fake();

    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    $subscribers = collect(range(1, 501))
        ->map(fn (int $i): array => ['email' => "bulk{$i}@example.com"])
        ->all();

    $this->postJson("/api/v1/lists/{$list->uid}/subscribers/bulk", [
        'subscribers' => $subscribers,
    ], $ctx['headers'])
        ->assertStatus(202)
        ->assertJsonPath('data.queued', true)
        ->assertJsonPath('data.total', 501);

    Queue::assertPushed(ProcessSubscriberBulkChunk::class, 3); // 250 + 250 + 1
});

it('imports queued chunks through the same writer when the job runs (F-Endpoints-to-impleme-004)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    (new ProcessSubscriberBulkChunk($list->id, [
        ['email' => 'chunked@example.com'],
    ]))->handle(app(App\Services\Api\ApiSubscriberWriter::class));

    expect(Subscriber::withoutTenancy()->where('email', 'chunked@example.com')->exists())->toBeTrue();
});

it('rejects bulk payloads above the hard ceiling (F-Endpoints-to-impleme-004)', function (): void {
    config(['emp-api.bulk_max_items' => 2]);

    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    $this->postJson("/api/v1/lists/{$list->uid}/subscribers/bulk", [
        'subscribers' => [
            ['email' => 'a@example.com'],
            ['email' => 'b@example.com'],
            ['email' => 'c@example.com'],
        ],
    ], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'bulk_too_large');
});

it('finds subscribers by email (F-Endpoints-to-impleme-005)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    $subscriber = Subscriber::factory()->create(['list_id' => $list->id, 'email' => 'findme@example.com']);

    $this->getJson("/api/v1/lists/{$list->uid}/subscribers/search-by-email?email=findme@example.com", $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.uid', $subscriber->uid);

    $this->getJson("/api/v1/lists/{$list->uid}/subscribers/search-by-email?email=absent@example.com", $ctx['headers'])
        ->assertStatus(404);

    $this->getJson("/api/v1/lists/{$list->uid}/subscribers/search-by-email", $ctx['headers'])
        ->assertStatus(422);
});

it('unsubscribes through the model so cascades fire (F-Endpoints-to-impleme-006)', function (): void {
    $ctx = ApiTestHelpers::key();
    $list = wp19_list($ctx);

    $subscriber = Subscriber::factory()->create([
        'list_id' => $list->id,
        'status' => SubscriberStatus::Confirmed,
    ]);

    $this->putJson("/api/v1/lists/{$list->uid}/subscribers/{$subscriber->uid}/unsubscribe", [], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.status', 'unsubscribed');

    $subscriber->refresh();
    expect($subscriber->status)->toBe(SubscriberStatus::Unsubscribed)
        ->and($subscriber->unsubscribed_at)->not->toBeNull();

    // Idempotent second call.
    $this->putJson("/api/v1/lists/{$list->uid}/subscribers/{$subscriber->uid}/unsubscribe", [], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.status', 'unsubscribed');
});

it('unsubscribes an email from every list of the tenant only (F-Endpoints-to-impleme-007)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $listA = EmailList::factory()->create(['customer_id' => $mine['customer']->id]);
    $listB = EmailList::factory()->create(['customer_id' => $mine['customer']->id]);
    $foreignList = EmailList::factory()->create(['customer_id' => $other['customer']->id]);

    Subscriber::factory()->create(['list_id' => $listA->id, 'email' => 'multi@example.com', 'status' => SubscriberStatus::Confirmed]);
    Subscriber::factory()->create(['list_id' => $listB->id, 'email' => 'multi@example.com', 'status' => SubscriberStatus::Confirmed]);
    $foreign = Subscriber::factory()->create(['list_id' => $foreignList->id, 'email' => 'multi@example.com', 'status' => SubscriberStatus::Confirmed]);

    $this->postJson('/api/v1/lists/subscribers/unsubscribe-by-email-from-all-lists', [
        'email' => 'multi@example.com',
    ], $mine['headers'])
        ->assertOk()
        ->assertJsonPath('data.unsubscribed', 2);

    expect($foreign->refresh()->status)->toBe(SubscriberStatus::Confirmed);
});

it('fences subscriber access to the key\'s tenant (tenancy fence)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $foreignList = EmailList::factory()->create(['customer_id' => $other['customer']->id]);
    $foreign = Subscriber::factory()->create(['list_id' => $foreignList->id]);

    $this->getJson("/api/v1/lists/{$foreignList->uid}/subscribers", $mine['headers'])->assertStatus(404);
    $this->getJson("/api/v1/lists/{$foreignList->uid}/subscribers/{$foreign->uid}", $mine['headers'])->assertStatus(404);
    $this->deleteJson("/api/v1/lists/{$foreignList->uid}/subscribers/{$foreign->uid}", [], $mine['headers'])->assertStatus(404);

    expect(Subscriber::withoutTenancy()->whereKey($foreign->id)->exists())->toBeTrue();
});

/*
 * WP-42 handoff from the LISTS/FIELDS sub-agent: F-2.2.9-005 added per-field
 * unique values, enforced by the public form and the panel through
 * UniqueListFieldValue. ApiSubscriberWriter only ran FieldValueService::
 * validateValue(), which covers TYPE rules only — so the API was the one door
 * that bypassed the constraint. It now applies the unique check explicitly.
 */
it('enforces the per-field unique rule on the API write path (F-2.2.9-005)', function (): void {
    $ctx = ApiTestHelpers::key();

    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);

    ListField::factory()->create([
        'list_id' => $list->id,
        'tag' => 'MEMBERID',
        'label' => 'Member ID',
        'is_unique' => true,
    ]);

    $first = $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'first@example.test',
        'fields' => ['MEMBERID' => 'M-1000'],
    ], $ctx['headers'])->assertCreated();

    // A second subscriber cannot claim the same value.
    $collision = $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'second@example.test',
        'fields' => ['MEMBERID' => 'M-1000'],
    ], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');

    // The details key literally contains a dot, so read the decoded payload
    // rather than going through data_get's dot notation.
    expect($collision->json('error.details')['fields.MEMBERID'][0] ?? null)
        ->toBe(__('lists.fields.not_unique', ['label' => 'Member ID']));

    expect(Subscriber::withoutTenancy()->where('list_id', $list->id)->count())->toBe(1);

    // The bulk path funnels through the same writer, so it is fenced too.
    $this->postJson("/api/v1/lists/{$list->uid}/subscribers/bulk", [
        'subscribers' => [['email' => 'third@example.test', 'fields' => ['MEMBERID' => 'M-1000']]],
        'on_duplicate' => 'update',
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.summary.failed', 1);

    expect(Subscriber::withoutTenancy()->where('list_id', $list->id)->count())->toBe(1);

    // Re-sending the SAME subscriber's own value is not a collision with itself.
    $this->putJson("/api/v1/lists/{$list->uid}/subscribers/{$first->json('data.uid')}", [
        'fields' => ['MEMBERID' => 'M-1000'],
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.fields.MEMBERID', 'M-1000');

    // A different, free value is accepted.
    $this->postJson("/api/v1/lists/{$list->uid}/subscribers", [
        'email' => 'second@example.test',
        'fields' => ['MEMBERID' => 'M-2000'],
    ], $ctx['headers'])->assertCreated();
});
