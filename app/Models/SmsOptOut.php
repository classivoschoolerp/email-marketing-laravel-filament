<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Model;

/**
 * SMS consent state for one number (spec §2.10 F-2.10-005). The register is
 * consulted before EVERY send — campaign, automation and transactional — so
 * an opt-out cannot be bypassed by choosing a different send path.
 *
 * @property int $customer_id
 * @property string $phone
 * @property string $status
 */
class SmsOptOut extends Model
{
    use BelongsToCustomer;

    public const STATUS_OPTED_IN = 'opted_in';

    public const STATUS_OPTED_OUT = 'opted_out';

    public const SOURCE_INBOUND = 'inbound';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_API = 'api';

    public const SOURCE_IMPORT = 'import';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opted_in_at' => 'datetime',
            'opted_out_at' => 'datetime',
        ];
    }

    public function isOptedOut(): bool
    {
        return $this->status === self::STATUS_OPTED_OUT;
    }
}
