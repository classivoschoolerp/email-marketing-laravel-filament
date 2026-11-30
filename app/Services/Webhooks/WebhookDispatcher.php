<?php

declare(strict_types=1);

namespace App\Services\Webhooks;

use App\Jobs\Webhooks\DeliverWebhookJob;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Fan-out entry point for outgoing webhooks (spec §2.14.2, WP-32).
 *
 * dispatch() is the ONE call every producer makes. It resolves the tenant's
 * ACTIVE endpoints subscribed to the event (F-2.14.2-005), serialises the
 * payload once, and creates a pending webhook_deliveries row per endpoint
 * before queueing DeliverWebhookJob on Queues::WEBHOOKS (docs/ARCHITECTURE.md rule 5 —
 * an HTTP call must never sit in a request or a send path).
 *
 * The whole method is failure-swallowing by design: webhooks are an
 * observability side channel, and a missing table (pre-migration), an
 * unserialisable payload or a queue hiccup must never break the business
 * action that produced the event.
 */
class WebhookDispatcher
{
    public const ANY_ACTIVE_CACHE_KEY = 'webhooks:any-active';

    /**
     * Cheap install-wide gate for hot producers (the open/click tracking
     * endpoints run this before doing ANY work). One indexed EXISTS query,
     * memoised for a minute and busted by the Webhook model on every write,
     * so an install with no webhooks pays nothing on the tracking path.
     */
    public function hasAnyActive(): bool
    {
        try {
            return (bool) Cache::remember(
                self::ANY_ACTIVE_CACHE_KEY,
                60,
                static fn (): bool => Webhook::withoutTenancy()->where('is_active', true)->exists(),
            );
        } catch (Throwable) {
            return false;
        }
    }

    public static function forgetAnyActiveCache(): void
    {
        try {
            Cache::forget(self::ANY_ACTIVE_CACHE_KEY);
        } catch (Throwable) {
            // Cache unavailable — the 60s TTL is the fallback.
        }
    }

    /**
     * @param  array<string, mixed>  $data  event-specific payload body
     * @return list<int> ids of the delivery rows created
     */
    public function dispatch(int $customerId, string $event, array $data): array
    {
        try {
            return $this->fanOut($customerId, $event, $data);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Re-send an existing delivery byte-for-byte (F-2.14.2-004 manual replay).
     * A NEW row is created — the original stays as the historical record.
     */
    public function replay(WebhookDelivery $delivery): ?WebhookDelivery
    {
        $webhook = Webhook::withoutTenancy()->find($delivery->webhook_id);

        if ($webhook === null) {
            return null;
        }

        $replay = WebhookDelivery::withoutTenancy()->create([
            'customer_id' => $delivery->customer_id,
            'webhook_id' => $webhook->id,
            'event' => $delivery->event,
            'url' => $webhook->url,
            'request_body' => (string) $delivery->request_body,
            'status' => WebhookDelivery::STATUS_PENDING,
            'attempts' => 0,
            'replay_of_id' => $delivery->id,
        ]);

        DeliverWebhookJob::dispatch((int) $replay->id);

        return $replay;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function fanOut(int $customerId, string $event, array $data): array
    {
        $webhooks = Webhook::withoutTenancy()
            ->where('customer_id', $customerId)
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->filter(fn (Webhook $webhook): bool => $webhook->subscribesTo($event));

        if ($webhooks->isEmpty()) {
            return [];
        }

        $body = json_encode([
            'event' => $event,
            'created_at' => Carbon::now()->toIso8601String(),
            'data' => $data,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $ids = [];

        foreach ($webhooks as $webhook) {
            $delivery = WebhookDelivery::withoutTenancy()->create([
                'customer_id' => $customerId,
                'webhook_id' => $webhook->id,
                'event' => $event,
                'url' => $webhook->url,
                'request_body' => $body,
                'status' => WebhookDelivery::STATUS_PENDING,
                'attempts' => 0,
            ]);

            $ids[] = (int) $delivery->id;

            DeliverWebhookJob::dispatch((int) $delivery->id);
        }

        return $ids;
    }
}
