<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Database\Factories\SmsGatewayConfigFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A configured SMS gateway (spec §2.10 F-2.10-002), table `sms_gateways`.
 *
 * The class is named …Config so the DRIVER CONTRACT can own the natural name
 * App\Sms\SmsGateway, mirroring SendingDriver ↔ DeliveryServer in the email
 * stack. api_key / api_secret are encrypted at rest (D-48); everything
 * driver-specific lives in the `config` json.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $uid
 * @property string $driver
 * @property array<string, mixed>|null $config
 */
class SmsGatewayConfig extends Model
{
    use BelongsToCustomer;

    /** @use HasFactory<SmsGatewayConfigFactory> */
    use HasFactory;

    protected $table = 'sms_gateways';

    protected $guarded = ['id'];

    protected $hidden = ['api_key', 'api_secret'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'api_secret' => 'encrypted',
            'config' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $gateway): void {
            $gateway->uid ??= (string) Str::uuid();
        });

        // Exactly one default per customer.
        static::saved(function (self $gateway): void {
            if (! $gateway->is_default) {
                return;
            }

            static::withoutTenancy()
                ->where('customer_id', $gateway->customer_id)
                ->whereKeyNot($gateway->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);
        });
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->config ?? [], $key, $default);
    }
}
