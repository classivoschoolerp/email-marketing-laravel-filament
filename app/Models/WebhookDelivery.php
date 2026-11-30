<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One outgoing webhook delivery attempt-series (spec §2.14.2 F-2.14.2-004).
 *
 * `request_body` is the byte-exact signed payload: replay re-sends THAT
 * string, so the signature the receiver validates is identical to the
 * original. Response status/headers/body are captured for the log viewer.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $webhook_id
 * @property string $uid
 * @property string $event
 * @property string $status
 */
class WebhookDelivery extends Model
{
    use BelongsToCustomer;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'request_headers' => 'array',
            'response_headers' => 'array',
            'response_status' => 'integer',
            'attempts' => 'integer',
            'duration_ms' => 'integer',
            'next_attempt_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $delivery): void {
            $delivery->uid ??= (string) Str::uuid();
        });
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $decoded = json_decode((string) $this->request_body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
