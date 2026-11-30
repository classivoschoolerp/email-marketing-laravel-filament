<?php

declare(strict_types=1);

namespace App\Services\Webhooks;

/**
 * The canonical outgoing-webhook event catalogue (spec §2.14.2 F-2.14.2-002).
 *
 * Every name the spec lists is declared here and offered as a subscription
 * checkbox. HONESTY NOTE (docs/ARCHITECTURE.md "never simplify silently"): the catalogue
 * is the published contract, but only the events whose PRODUCER exists in the
 * product actually fire today. `PRODUCED` is the subset that fires; the
 * remainder are declared, documented and selectable so that the module which
 * owns the producer only has to call WebhookDispatcher::dispatch() — they are
 * never faked with synthetic data.
 *
 *   form.submitted — §2.7 forms module (built in parallel with this WP). The
 *   emitting call site is one line inside that module's submit handler; the
 *   payload contract is documented in docs/webhooks.md.
 */
final class WebhookEvents
{
    public const SUBSCRIBER_CREATED = 'subscriber.created';

    public const SUBSCRIBER_UPDATED = 'subscriber.updated';

    public const SUBSCRIBER_UNSUBSCRIBED = 'subscriber.unsubscribed';

    public const SUBSCRIBER_BOUNCED = 'subscriber.bounced';

    public const SUBSCRIBER_COMPLAINED = 'subscriber.complained';

    public const CAMPAIGN_SENT = 'campaign.sent';

    public const CAMPAIGN_OPENED = 'campaign.opened';

    public const CAMPAIGN_CLICKED = 'campaign.clicked';

    public const FORM_SUBMITTED = 'form.submitted';

    public const AUTOMATION_COMPLETED = 'automation.completed';

    public const ORDER_PLACED = 'order.placed';

    /* Transactional email events (§2.11 F-2.11-007) ride the same delivery
     * machinery — one signed POST per subscribed endpoint, same retry policy,
     * same delivery log. */

    public const TRANSACTIONAL_DELIVERED = 'transactional.delivered';

    public const TRANSACTIONAL_OPENED = 'transactional.opened';

    public const TRANSACTIONAL_CLICKED = 'transactional.clicked';

    public const TRANSACTIONAL_BOUNCED = 'transactional.bounced';

    public const TRANSACTIONAL_COMPLAINED = 'transactional.complained';

    public const TRANSACTIONAL_UNSUBSCRIBED = 'transactional.unsubscribed';

    public const TRANSACTIONAL_DEFERRED = 'transactional.deferred';

    /**
     * Every subscribable event name, grouped for the checkbox UI.
     *
     * @var array<string, list<string>>
     */
    public const GROUPS = [
        'subscriber' => [
            self::SUBSCRIBER_CREATED,
            self::SUBSCRIBER_UPDATED,
            self::SUBSCRIBER_UNSUBSCRIBED,
            self::SUBSCRIBER_BOUNCED,
            self::SUBSCRIBER_COMPLAINED,
        ],
        'campaign' => [
            self::CAMPAIGN_SENT,
            self::CAMPAIGN_OPENED,
            self::CAMPAIGN_CLICKED,
        ],
        'transactional' => [
            self::TRANSACTIONAL_DELIVERED,
            self::TRANSACTIONAL_OPENED,
            self::TRANSACTIONAL_CLICKED,
            self::TRANSACTIONAL_BOUNCED,
            self::TRANSACTIONAL_COMPLAINED,
            self::TRANSACTIONAL_UNSUBSCRIBED,
            self::TRANSACTIONAL_DEFERRED,
        ],
        'other' => [
            self::FORM_SUBMITTED,
            self::AUTOMATION_COMPLETED,
            self::ORDER_PLACED,
        ],
    ];

    /**
     * Events whose producer exists TODAY and therefore actually fire.
     * Everything in ALL minus this list is declared-but-not-yet-produced.
     *
     * @var list<string>
     */
    public const PRODUCED = [
        self::SUBSCRIBER_CREATED,
        self::SUBSCRIBER_UPDATED,
        self::SUBSCRIBER_UNSUBSCRIBED,
        self::SUBSCRIBER_BOUNCED,
        self::SUBSCRIBER_COMPLAINED,
        self::CAMPAIGN_SENT,
        self::CAMPAIGN_OPENED,
        self::CAMPAIGN_CLICKED,
        self::AUTOMATION_COMPLETED,
        self::ORDER_PLACED,
        self::TRANSACTIONAL_DELIVERED,
        self::TRANSACTIONAL_OPENED,
        self::TRANSACTIONAL_CLICKED,
        self::TRANSACTIONAL_BOUNCED,
        self::TRANSACTIONAL_COMPLAINED,
        self::TRANSACTIONAL_UNSUBSCRIBED,
        self::TRANSACTIONAL_DEFERRED,
    ];

    /** @return list<string> every subscribable event name */
    public static function all(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /** Events declared in the catalogue whose producer does not exist yet. */
    public static function pending(): array
    {
        return array_values(array_diff(self::all(), self::PRODUCED));
    }

    public static function isKnown(string $event): bool
    {
        return in_array($event, self::all(), true);
    }

    public static function label(string $event): string
    {
        return __('webhooks.events.'.str_replace('.', '_', $event));
    }

    /** The catalogue group an event belongs to ('subscriber', 'campaign', …). */
    public static function group(string $event): string
    {
        foreach (self::GROUPS as $group => $events) {
            if (in_array($event, $events, true)) {
                return $group;
            }
        }

        return 'other';
    }

    public static function groupLabel(string $event): string
    {
        return __('webhooks.event_group.'.self::group($event));
    }

    /** 64 lowercase hex chars — the HMAC key handed to the customer once. */
    public static function newSecret(): string
    {
        return bin2hex(random_bytes(32));
    }
}
