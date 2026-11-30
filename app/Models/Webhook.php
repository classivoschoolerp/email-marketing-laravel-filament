<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookEvents;
use Database\Factories\WebhookFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A registered outgoing webhook endpoint (spec §2.14.2, WP-32).
 *
 * `secret` is encrypted at rest and is the HMAC-SHA-256 key for every
 * delivery signature. `events` is the subscription set — see
 * WebhookEvents::ALL for the canonical list; an unknown event name simply
 * never matches, so a stale subscription is inert rather than fatal.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $uid
 * @property string $name
 * @property string $url
 * @property string $secret
 * @property list<string>|null $events
 * @property bool $is_active
 */
class Webhook extends Model
{
    use BelongsToCustomer;

    /** @use HasFactory<WebhookFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'is_active' => 'boolean',
            'consecutive_failures' => 'integer',
            'last_delivery_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $webhook): void {
            $webhook->uid ??= (string) Str::uuid();
            $webhook->secret ??= WebhookEvents::newSecret();
        });

        // Keep the hot-path "any active webhook?" gate honest (see
        // WebhookDispatcher::hasAnyActive) on every create/enable/disable/delete.
        static::saved(static fn () => WebhookDispatcher::forgetAnyActiveCache());
        static::deleted(static fn () => WebhookDispatcher::forgetAnyActiveCache());
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    /** @return list<string> */
    public function subscribedEvents(): array
    {
        return array_values(array_filter(
            array_map(static fn ($event): string => trim((string) $event), (array) ($this->events ?? [])),
            static fn (string $event): bool => $event !== '',
        ));
    }

    public function subscribesTo(string $event): bool
    {
        return in_array($event, $this->subscribedEvents(), true);
    }
}
