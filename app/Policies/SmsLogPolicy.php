<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\Quota\QuotaService;
use App\Services\Sms\SmsSender;

/** SMS delivery reports (§2.10 F-2.10-006) — read-only, `sms.enabled` + ownership. */
class SmsLogPolicy
{
    public const CUSTOMER_PERMISSION = SmsSender::PERMISSION_KEY;

    public function __construct(private readonly QuotaService $quota) {}

    public function viewAny(User|Customer $user): bool
    {
        return $user instanceof Customer && $this->quota->allows($user, self::CUSTOMER_PERMISSION);
    }

    public function view(User|Customer $user, SmsLog $log): bool
    {
        return $user instanceof Customer
            && $this->viewAny($user)
            && $log->customer_id === $user->id;
    }

    public function create(User|Customer $user): bool
    {
        return false;
    }

    public function update(User|Customer $user, SmsLog $log): bool
    {
        return false;
    }

    public function delete(User|Customer $user, SmsLog $log): bool
    {
        return false;
    }
}
