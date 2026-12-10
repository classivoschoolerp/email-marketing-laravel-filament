<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\SmsGatewayConfig;
use App\Models\User;
use App\Services\Quota\QuotaService;
use App\Services\Sms\SmsSender;

/** SMS gateway configuration (§2.10 F-2.10-002) — `sms.enabled` + ownership. */
class SmsGatewayConfigPolicy
{
    public const CUSTOMER_PERMISSION = SmsSender::PERMISSION_KEY;

    public function __construct(private readonly QuotaService $quota) {}

    public function viewAny(User|Customer $user): bool
    {
        return $user instanceof Customer && $this->quota->allows($user, self::CUSTOMER_PERMISSION);
    }

    public function view(User|Customer $user, SmsGatewayConfig $gateway): bool
    {
        return $this->owns($user, $gateway);
    }

    public function create(User|Customer $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User|Customer $user, SmsGatewayConfig $gateway): bool
    {
        return $this->owns($user, $gateway);
    }

    public function delete(User|Customer $user, SmsGatewayConfig $gateway): bool
    {
        return $this->owns($user, $gateway);
    }

    private function owns(User|Customer $user, SmsGatewayConfig $gateway): bool
    {
        return $user instanceof Customer
            && $this->viewAny($user)
            && $gateway->customer_id === $user->id;
    }
}
