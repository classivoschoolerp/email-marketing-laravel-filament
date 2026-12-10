<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\SmsLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One SMS, campaign-driven or transactional (spec §2.10 F-2.10-006/008).
 *
 * @property int $id
 * @property int $customer_id
 * @property string $uid
 * @property string $status
 */
class SmsLog extends Model
{
    use BelongsToCustomer;

    /** @use HasFactory<SmsLogFactory> */
    use HasFactory;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_FAILED = 'failed';

    public const STATUS_UNDELIVERED = 'undelivered';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_SENT,
        self::STATUS_DELIVERED,
        self::STATUS_FAILED,
        self::STATUS_UNDELIVERED,
    ];

    public const SOURCE_CAMPAIGN = 'campaign';

    public const SOURCE_TRANSACTIONAL = 'transactional';

    public const SOURCE_AUTOMATION = 'automation';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'segments' => 'integer',
            'credits' => 'integer',
            'clicks_count' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $log): void {
            $log->uid ??= (string) Str::uuid();
            $log->status ??= self::STATUS_QUEUED;
        });
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(SmsCampaign::class, 'sms_campaign_id');
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function shortLinks(): HasMany
    {
        return $this->hasMany(ShortLink::class, 'sms_log_id');
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_DELIVERED => 'success',
            self::STATUS_SENT => 'info',
            self::STATUS_QUEUED => 'warning',
            default => 'danger',
        };
    }

    public function statusLabel(): string
    {
        return __('sms.log_status.'.$this->status);
    }
}
