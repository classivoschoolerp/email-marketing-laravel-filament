<?php

declare(strict_types=1);

/*
 * WP-32 §2.14.2 — outgoing webhook delivery: HMAC signature (F-2.14.2-001),
 * exponential-backoff retries (F-2.14.2-003), the request/response delivery
 * log and manual replay (F-2.14.2-004), and the per-webhook enable switch
 * (F-2.14.2-005).
 */

use App\Jobs\Webhooks\DeliverWebhookJob;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\PruneWebhookDeliveries;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookEvents;
use App\Services\Webhooks\WebhookSignature;
use App\Support\Queue\Queues;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('signs every delivery with an HMAC a receiver can verify (F-2.14.2-001)', function (): void {
    Http::fake(['*' => Http::response('ok', 200)]);

    $webhook = Webhook::factory()->create(['secret' => 'shhh-secret']);

    $ids = app(WebhookDispatcher::class)->dispatch(
        (int) $webhook->customer_id,
        WebhookEvents::SUBSCRIBER_CREATED,
        ['email' => 'jane@example.test'],
    );

    expect($ids)->toHaveCount(1);

    $delivery = WebhookDelivery::withoutTenancy()->findOrFail($ids[0]);
    $signer = app(WebhookSignature::class);

    $headers = (array) $delivery->request_headers;
    $timestamp = (int) $headers[WebhookSignature::TIMESTAMP_HEADER];

    expect($delivery->status)->toBe(WebhookDelivery::STATUS_SUCCESS)
        ->and($headers[WebhookSignature::EVENT_HEADER])->toBe(WebhookEvents::SUBSCRIBER_CREATED)
        ->and($headers[WebhookSignature::DELIVERY_HEADER])->toBe($delivery->uid)
        ->and($signer->verify((string) $delivery->request_body, 'shhh-secret', $timestamp, $headers[WebhookSignature::HEADER]))->toBeTrue()
        // A tampered body must not verify.
        ->and($signer->verify((string) $delivery->request_body.'x', 'shhh-secret', $timestamp, $headers[WebhookSignature::HEADER]))->toBeFalse()
        // Nor a different secret.
        ->and($signer->verify((string) $delivery->request_body, 'other', $timestamp, $headers[WebhookSignature::HEADER]))->toBeFalse();
});

it('only delivers to endpoints subscribed to the event (F-2.14.2-002)', function (): void {
    Http::fake(['*' => Http::response('ok', 200)]);

    $subscribed = Webhook::factory()->subscribedTo([WebhookEvents::CAMPAIGN_SENT])->create();
    $other = Webhook::factory()->create([
        'customer_id' => $subscribed->customer_id,
        'events' => [WebhookEvents::ORDER_PLACED],
    ]);

    app(WebhookDispatcher::class)->dispatch((int) $subscribed->customer_id, WebhookEvents::CAMPAIGN_SENT, []);

    expect(WebhookDelivery::withoutTenancy()->where('webhook_id', $subscribed->id)->count())->toBe(1)
        ->and(WebhookDelivery::withoutTenancy()->where('webhook_id', $other->id)->count())->toBe(0);
});

it('never delivers to a disabled webhook (F-2.14.2-005)', function (): void {
    Http::fake(['*' => Http::response('ok', 200)]);

    $webhook = Webhook::factory()->disabled()->create();

    $ids = app(WebhookDispatcher::class)->dispatch(
        (int) $webhook->customer_id,
        WebhookEvents::SUBSCRIBER_CREATED,
        [],
    );

    expect($ids)->toBe([]);
    Http::assertNothingSent();
});

it('stores the request and response bodies verbatim (F-2.14.2-004)', function (): void {
    Http::fake(['*' => Http::response('{"received":true}', 201, ['X-Trace' => 'abc'])]);

    $webhook = Webhook::factory()->create();

    $ids = app(WebhookDispatcher::class)->dispatch(
        (int) $webhook->customer_id,
        WebhookEvents::SUBSCRIBER_CREATED,
        ['email' => 'jane@example.test'],
    );

    $delivery = WebhookDelivery::withoutTenancy()->findOrFail($ids[0]);

    expect($delivery->request_body)->toContain('jane@example.test')
        ->and($delivery->payload()['event'])->toBe(WebhookEvents::SUBSCRIBER_CREATED)
        ->and($delivery->payload()['data']['email'])->toBe('jane@example.test')
        ->and($delivery->response_status)->toBe(201)
        ->and($delivery->response_body)->toBe('{"received":true}')
        ->and($delivery->response_headers)->toHaveKey('X-Trace')
        ->and($delivery->delivered_at)->not->toBeNull();
});

it('retries a failing endpoint with exponential backoff, then gives up (F-2.14.2-003)', function (): void {
    config([
        'emp-webhooks.max_attempts' => 3,
        'emp-webhooks.backoff_seconds' => 30,
        'emp-webhooks.prune_lottery' => 0,
    ]);

    Http::fake(['*' => Http::response('nope', 500)]);

    $webhook = Webhook::factory()->create();

    $ids = app(WebhookDispatcher::class)->dispatch((int) $webhook->customer_id, WebhookEvents::SUBSCRIBER_CREATED, []);
    $delivery = WebhookDelivery::withoutTenancy()->findOrFail($ids[0]);

    // Attempt 1 happened inline (sync queue): still pending, scheduled +30s.
    expect($delivery->attempts)->toBe(1)
        ->and($delivery->status)->toBe(WebhookDelivery::STATUS_PENDING)
        ->and($delivery->next_attempt_at)->not->toBeNull()
        ->and($delivery->response_status)->toBe(500);

    $firstDelay = (int) round($delivery->next_attempt_at->diffInSeconds(now(), absolute: true));
    expect($firstDelay)->toBeGreaterThanOrEqual(29)->toBeLessThanOrEqual(31);

    // Attempt 2 → 60s (doubling).
    (new DeliverWebhookJob((int) $delivery->id))->handle(app(WebhookSignature::class));
    $delivery->refresh();

    $secondDelay = (int) round($delivery->next_attempt_at->diffInSeconds(now(), absolute: true));

    expect($delivery->attempts)->toBe(2)
        ->and($delivery->status)->toBe(WebhookDelivery::STATUS_PENDING)
        ->and($secondDelay)->toBeGreaterThanOrEqual(59)->toBeLessThanOrEqual(61);

    // Attempt 3 exhausts max_attempts → failed, no further attempt scheduled.
    (new DeliverWebhookJob((int) $delivery->id))->handle(app(WebhookSignature::class));
    $delivery->refresh();

    expect($delivery->attempts)->toBe(3)
        ->and($delivery->status)->toBe(WebhookDelivery::STATUS_FAILED)
        ->and($delivery->next_attempt_at)->toBeNull()
        ->and($delivery->error)->toContain('500');

    expect($webhook->refresh()->consecutive_failures)->toBe(3);
});

it('computes the documented backoff ladder, capped (F-2.14.2-003)', function (): void {
    config(['emp-webhooks.backoff_seconds' => 30, 'emp-webhooks.max_backoff_seconds' => 200]);

    $job = new DeliverWebhookJob(1);

    expect($job->backoffSeconds(1))->toBe(30)
        ->and($job->backoffSeconds(2))->toBe(60)
        ->and($job->backoffSeconds(3))->toBe(120)
        ->and($job->backoffSeconds(4))->toBe(200) // capped
        ->and($job->backoffSeconds(9))->toBe(200);
});

it('resets the failure counter after a success (F-2.14.2-003)', function (): void {
    config(['emp-webhooks.max_attempts' => 1, 'emp-webhooks.prune_lottery' => 0]);

    // One stub set: the first delivery fails, the second succeeds. Calling
    // Http::fake() twice would ADD a stub behind the first, not replace it.
    Http::fake(['*' => Http::sequence()
        ->push('nope', 500)
        ->push('ok', 200)]);

    $webhook = Webhook::factory()->create();

    app(WebhookDispatcher::class)->dispatch((int) $webhook->customer_id, WebhookEvents::SUBSCRIBER_CREATED, []);
    expect($webhook->refresh()->consecutive_failures)->toBe(1);

    app(WebhookDispatcher::class)->dispatch((int) $webhook->customer_id, WebhookEvents::SUBSCRIBER_CREATED, []);

    expect($webhook->refresh()->consecutive_failures)->toBe(0);
});

it('replays a delivery byte-for-byte with a fresh row (F-2.14.2-004)', function (): void {
    Http::fake(['*' => Http::response('ok', 200)]);

    $webhook = Webhook::factory()->create();
    $ids = app(WebhookDispatcher::class)->dispatch((int) $webhook->customer_id, WebhookEvents::SUBSCRIBER_CREATED, ['email' => 'a@b.test']);
    $original = WebhookDelivery::withoutTenancy()->findOrFail($ids[0]);

    $replay = app(WebhookDispatcher::class)->replay($original);

    expect($replay)->not->toBeNull()
        ->and($replay->id)->not->toBe($original->id)
        ->and($replay->request_body)->toBe($original->request_body)
        ->and($replay->replay_of_id)->toBe($original->id)
        ->and($replay->refresh()->status)->toBe(WebhookDelivery::STATUS_SUCCESS)
        ->and(WebhookDelivery::withoutTenancy()->count())->toBe(2);
});

it('queues deliveries on the webhooks queue, never inline (docs/ARCHITECTURE.md rule 5)', function (): void {
    Queue::fake();

    $webhook = Webhook::factory()->create();
    app(WebhookDispatcher::class)->dispatch((int) $webhook->customer_id, WebhookEvents::SUBSCRIBER_CREATED, []);

    Queue::assertPushed(DeliverWebhookJob::class, function (DeliverWebhookJob $job): bool {
        return $job->queue === Queues::WEBHOOKS;
    });
});

it('fences deliveries to the owning tenant (cross-tenant denial)', function (): void {
    Http::fake(['*' => Http::response('ok', 200)]);

    $mine = Webhook::factory()->create();
    $theirs = Webhook::factory()->create();

    app(WebhookDispatcher::class)->dispatch((int) $mine->customer_id, WebhookEvents::SUBSCRIBER_CREATED, []);
    app(WebhookDispatcher::class)->dispatch((int) $theirs->customer_id, WebhookEvents::SUBSCRIBER_CREATED, []);

    $customer = $mine->customer()->withoutGlobalScopes()->firstOrFail();
    app(CurrentCustomer::class)->set($customer);

    expect(Webhook::query()->count())->toBe(1)
        ->and(WebhookDelivery::query()->count())->toBe(1)
        ->and(WebhookDelivery::query()->first()->webhook_id)->toBe($mine->id);
});

it('prunes finished deliveries past the retention window but keeps pending ones', function (): void {
    config(['emp-webhooks.retention_days' => 10]);

    $webhook = Webhook::factory()->create();

    $old = WebhookDelivery::withoutTenancy()->create([
        'customer_id' => $webhook->customer_id,
        'webhook_id' => $webhook->id,
        'event' => WebhookEvents::SUBSCRIBER_CREATED,
        'url' => $webhook->url,
        'request_body' => '{}',
        'status' => WebhookDelivery::STATUS_SUCCESS,
    ]);
    $old->forceFill(['created_at' => now()->subDays(30)])->save();

    $pending = WebhookDelivery::withoutTenancy()->create([
        'customer_id' => $webhook->customer_id,
        'webhook_id' => $webhook->id,
        'event' => WebhookEvents::SUBSCRIBER_CREATED,
        'url' => $webhook->url,
        'request_body' => '{}',
        'status' => WebhookDelivery::STATUS_PENDING,
    ]);
    $pending->forceFill(['created_at' => now()->subDays(30)])->save();

    expect(app(PruneWebhookDeliveries::class)())->toBe(1)
        ->and(WebhookDelivery::withoutTenancy()->pluck('id')->all())->toBe([(int) $pending->id]);
});
