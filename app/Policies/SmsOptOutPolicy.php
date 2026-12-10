<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\SmsOptOut;
use App\Models\User;
use App\Services\Quota\QuotaService;
use App\Services\Sms\SmsSender;

/** SMS consent register (§2.10 F-2.10-005) — `sms.enabled` + ownership. */
class SmsOptOutPolicy
{
    public const CUSTOMER_PERMISSION = SmsSender::PERMISSION_KEY;

    public function __construct(private readonly QuotaService $quota) {}

    public function viewAny(User|Customer $user): bool
    {
        return $user instanceof Customer && $this->quota->allows($user, self::CUSTOMER_PERMISSION);
    }

    public function view(User|Customer $user, SmsOptOut $optOut): bool
    {
        return $this->owns($user, $optOut);
    }

    public function create(User|Customer $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User|Customer $user, SmsOptOut $optOut): bool
    {
        return $this->owns($user, $optOut);
    }

    public function delete(User|Customer $user, SmsOptOut $optOut): bool
    {
        return $this->owns($user, $optOut);
    }

    private function owns(User|Customer $user, SmsOptOut $optOut): bool
    {
        return $user instanceof Customer
            && $this->viewAny($user)
            && $optOut->customer_id === $user->id;
    }
}
