<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A shortened, click-tracked link (spec §2.10 F-2.10-007). The code is the
 * lookup key for the public /s/{code} redirect.
 *
 * @property int $id
 * @property string $code
 * @property string $target_url
 */
class ShortLink extends Model
{
    use BelongsToCustomer;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'clicks_count' => 'integer',
            'last_clicked_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(SmsCampaign::class, 'sms_campaign_id');
    }

    public function log(): BelongsTo
    {
        return $this->belongsTo(SmsLog::class, 'sms_log_id');
    }

    public function shortUrl(): string
    {
        return route('sms.short_link', ['code' => $this->code]);
    }
}
