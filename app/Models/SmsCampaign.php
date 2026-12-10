<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\SmsCampaignFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * An SMS campaign (spec §2.10 F-2.10-001/004/006).
 *
 * @property int $id
 * @property int $customer_id
 * @property string $uid
 * @property string $status
 */
class SmsCampaign extends Model
{
    use BelongsToCustomer;

    /** @use HasFactory<SmsCampaignFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SCHEDULED,
        self::STATUS_SENDING,
        self::STATUS_SENT,
        self::STATUS_PAUSED,
        self::STATUS_CANCELLED,
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'send_started_at' => 'datetime',
            'send_finished_at' => 'datetime',
            'shorten_links' => 'boolean',
            'recipients_total' => 'integer',
            'sent_count' => 'integer',
            'delivered_count' => 'integer',
            'failed_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $campaign): void {
            $campaign->uid ??= (string) Str::uuid();
            $campaign->status ??= self::STATUS_DRAFT;
        });
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(EmailList::class, 'list_id');
    }

    public function segment(): BelongsTo
    {
        return $this->belongsTo(ListSegment::class, 'segment_id');
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(SmsGatewayConfig::class, 'sms_gateway_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(SmsLog::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_SCHEDULED, self::STATUS_PAUSED], true);
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_SENT => 'success',
            self::STATUS_SENDING, self::STATUS_SCHEDULED => 'info',
            self::STATUS_PAUSED => 'warning',
            self::STATUS_CANCELLED => 'danger',
            default => 'gray',
        };
    }

    public function statusLabel(): string
    {
        return __('sms.status.'.$this->status);
    }
}
