<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One logged API request (WP-19, spec §3.25.7 F-3.25.7-007 + §2.14.1 per-key
 * log). Insert-only; written by ApiRequestLogger middleware, pruned by
 * PruneApiRequestLogs. Deliberately NOT tenant-scoped: rows may belong to no
 * customer (failed auth) and are surfaced per-key in the customer panel via an
 * explicit relation query.
 *
 * @property int|null $api_key_id
 * @property int|null $customer_id
 * @property string $method
 * @property string $path
 * @property int $status
 * @property int $duration_ms
 * @property string|null $ip
 */
class ApiRequestLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    /**
     * WP-40 §3.27 F-3.27-009: the admin viewer shows which account a request
     * belonged to. Global scopes are dropped because this model is
     * deliberately tenant-free — the relation must resolve from the admin
     * panel, where no tenant is bound.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
