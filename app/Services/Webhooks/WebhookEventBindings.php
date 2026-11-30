<?php

declare(strict_types=1);

namespace App\Services\Webhooks;

use App\Enums\AutomationRunStatus;
use App\Enums\CampaignStatus;
use App\Enums\SubscriberStatus;
use App\Models\AutomationRun;
use App\Models\Campaign;
use App\Models\CampaignBounceLog;
use App\Models\CampaignComplaintLog;
use App\Models\CampaignTrackClick;
use App\Models\CampaignTrackOpen;
use App\Models\Order;
use App\Models\Subscriber;
use App\Models\Webhook;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Wires the §2.14.2 event catalogue to the producers that ALREADY EXIST in
 * the product (WP-32).
 *
 * Registration happens from routes/modules/webhooks.php at boot, the same
 * D-41/D-51 precedent used by DriverRegistry and GatewayRegistry — the
 * providers file is frozen mid-wave. Everything here is a model-event
 * listener, so no existing model file is edited and no send path changes
 * shape.
 *
 * Guard rails, in order:
 *  1. `Schema::hasTable('webhooks')` — the installer boots before migrations;
 *  2. WebhookDispatcher::hasAnyActive() — one memoised EXISTS query, so an
 *     install without webhooks pays nothing on the tracking hot path;
 *  3. WebhookDispatcher::dispatch() itself swallows every Throwable.
 *
 * NOT bound here, deliberately: `form.submitted`. The §2.7 forms module is
 * being built in parallel and owns its submit handler; the event name, its
 * payload contract and the single call it must make are documented in
 * docs/webhooks.md. Emitting a synthetic form.submitted from anywhere else
 * would be inventing data.
 */
final class WebhookEventBindings
{
    /**
     * The dispatcher these listeners are bound to. Keying on the INSTANCE
     * rather than a boolean matters: a test suite (and `artisan` in a queue
     * worker) rebuilds the application between runs, which installs a fresh
     * Eloquent event dispatcher — a boolean "already registered" flag would
     * survive that rebuild and leave the new dispatcher listener-less.
     */
    private static ?object $boundDispatcher = null;

    public static function register(): void
    {
        $dispatcher = Subscriber::getEventDispatcher();

        if ($dispatcher === null || self::$boundDispatcher === $dispatcher) {
            return;
        }

        self::$boundDispatcher = $dispatcher;

        Subscriber::created(static function (Subscriber $subscriber): void {
            self::fire($subscriber->customer_id, WebhookEvents::SUBSCRIBER_CREATED, self::subscriberPayload($subscriber));
        });

        Subscriber::updated(static function (Subscriber $subscriber): void {
            self::fire($subscriber->customer_id, WebhookEvents::SUBSCRIBER_UPDATED, self::subscriberPayload($subscriber));

            if (! $subscriber->wasChanged('status')) {
                return;
            }

            if ($subscriber->status === SubscriberStatus::Unsubscribed) {
                self::fire($subscriber->customer_id, WebhookEvents::SUBSCRIBER_UNSUBSCRIBED, self::subscriberPayload($subscriber));
            }
        });

        // Bounce/complaint attribution is owned by the WP-15 bounce+FBL
        // pipeline; its log rows are the honest producer for these two events
        // (a status flip alone cannot say hard-vs-soft or carry the DSN).
        CampaignBounceLog::created(static function (CampaignBounceLog $log): void {
            self::fire($log->customer_id, WebhookEvents::SUBSCRIBER_BOUNCED, [
                'email' => $log->email,
                'bounce_type' => $log->bounce_type?->value,
                'campaign_id' => $log->campaign_id,
                'subscriber_id' => $log->subscriber_id,
                'message' => $log->message ?? null,
                'occurred_at' => $log->created_at?->toIso8601String(),
            ]);
        });

        CampaignComplaintLog::created(static function (CampaignComplaintLog $log): void {
            self::fire($log->customer_id, WebhookEvents::SUBSCRIBER_COMPLAINED, [
                'email' => $log->email,
                'campaign_id' => $log->campaign_id,
                'subscriber_id' => $log->subscriber_id,
                'occurred_at' => $log->created_at?->toIso8601String(),
            ]);
        });

        Campaign::updated(static function (Campaign $campaign): void {
            if ($campaign->wasChanged('status') && $campaign->status === CampaignStatus::Sent) {
                self::fire($campaign->customer_id, WebhookEvents::CAMPAIGN_SENT, [
                    'uid' => $campaign->uid,
                    'name' => $campaign->name,
                    'subject' => $campaign->subject,
                    'delivery' => [
                        'total' => (int) $campaign->delivery_total,
                        'sent' => (int) $campaign->delivery_sent,
                        'failed' => (int) $campaign->delivery_failed,
                    ],
                    'finished_at' => $campaign->send_finished_at?->toIso8601String(),
                ]);
            }
        });

        CampaignTrackOpen::created(static function (CampaignTrackOpen $open): void {
            self::fireForCampaignUid((string) $open->campaign_uid, WebhookEvents::CAMPAIGN_OPENED, [
                'campaign_uid' => $open->campaign_uid,
                'subscriber_uid' => $open->subscriber_uid,
                'ip' => $open->ip,
                'user_agent' => $open->user_agent,
                'occurred_at' => $open->created_at?->toIso8601String(),
            ]);
        });

        CampaignTrackClick::created(static function (CampaignTrackClick $click): void {
            self::fireForCampaignUid((string) $click->campaign_uid, WebhookEvents::CAMPAIGN_CLICKED, [
                'campaign_uid' => $click->campaign_uid,
                'subscriber_uid' => $click->subscriber_uid,
                'url_id' => $click->url_id,
                'ip' => $click->ip,
                'user_agent' => $click->user_agent,
                'occurred_at' => $click->created_at?->toIso8601String(),
            ]);
        });

        AutomationRun::updated(static function (AutomationRun $run): void {
            if (! $run->wasChanged('status') || $run->status !== AutomationRunStatus::Completed) {
                return;
            }

            self::fire($run->customer_id, WebhookEvents::AUTOMATION_COMPLETED, [
                'run_uid' => $run->uid,
                'automation_id' => $run->automation_id,
                'subscriber_id' => $run->subscriber_id,
                'exit_reason' => $run->exit_reason,
                'completed_at' => $run->completed_at?->toIso8601String(),
            ]);
        });

        // Billing orders exist only when the billing module is installed.
        if (class_exists(Order::class)) {
            Order::created(static function (Order $order): void {
                self::fire($order->customer_id, WebhookEvents::ORDER_PLACED, [
                    'uid' => $order->uid,
                    'status' => is_object($order->status) ? $order->status->value : $order->status,
                    'total' => $order->total,
                    'currency_code' => $order->currency_code ?? null,
                    'placed_at' => $order->created_at?->toIso8601String(),
                ]);
            });
        }
    }

    /** Test seam — forces the next register() call to rebind. */
    public static function reset(): void
    {
        self::$boundDispatcher = null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function subscriberPayload(Subscriber $subscriber): array
    {
        return [
            'uid' => $subscriber->uid,
            'email' => $subscriber->email,
            'status' => $subscriber->status->value,
            'list_id' => $subscriber->list_id,
            'source' => $subscriber->source->value,
            'subscribed_at' => $subscriber->subscribed_at?->toIso8601String(),
            'unsubscribed_at' => $subscriber->unsubscribed_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function fireForCampaignUid(string $campaignUid, string $event, array $payload): void
    {
        if ($campaignUid === '' || ! self::enabled()) {
            return;
        }

        $customerId = Campaign::withoutTenancy()->where('uid', $campaignUid)->value('customer_id');

        if ($customerId !== null) {
            app(WebhookDispatcher::class)->dispatch((int) $customerId, $event, $payload);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function fire(?int $customerId, string $event, array $payload): void
    {
        if ($customerId === null || ! self::enabled()) {
            return;
        }

        app(WebhookDispatcher::class)->dispatch($customerId, $event, $payload);
    }

    private static function enabled(): bool
    {
        try {
            if (! Schema::hasTable((new Webhook)->getTable())) {
                return false;
            }

            return app(WebhookDispatcher::class)->hasAnyActive();
        } catch (Throwable) {
            return false;
        }
    }
}
