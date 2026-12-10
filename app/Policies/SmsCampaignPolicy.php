<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\SmsCampaign;
use App\Models\User;
use App\Services\Quota\QuotaService;
use App\Services\Sms\SmsSender;

/**
 * SMS campaigns (§2.10) — gated by the D-42 group key `sms.enabled` plus row
 * ownership. Sending is its own ability so a campaign that is no longer
 * editable cannot be re-sent from a stale page.
 */
class SmsCampaignPolicy
{
    public const CUSTOMER_PERMISSION = SmsSender::PERMISSION_KEY;

    public function __construct(private readonly QuotaService $quota) {}

    public function viewAny(User|Customer $user): bool
    {
        return $user instanceof Customer && $this->quota->allows($user, self::CUSTOMER_PERMISSION);
    }

    public function view(User|Customer $user, SmsCampaign $campaign): bool
    {
        return $this->owns($user, $campaign);
    }

    public function create(User|Customer $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User|Customer $user, SmsCampaign $campaign): bool
    {
        return $this->owns($user, $campaign) && $campaign->isEditable();
    }

    public function delete(User|Customer $user, SmsCampaign $campaign): bool
    {
        return $this->owns($user, $campaign);
    }

    public function send(User|Customer $user, SmsCampaign $campaign): bool
    {
        return $this->owns($user, $campaign) && $campaign->isEditable();
    }

    private function owns(User|Customer $user, SmsCampaign $campaign): bool
    {
        return $user instanceof Customer
            && $this->viewAny($user)
            && $campaign->customer_id === $user->id;
    }
}
