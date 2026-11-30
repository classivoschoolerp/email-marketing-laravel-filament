<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Quota\QuotaService;

/**
 * Outgoing webhooks (§2.14.2) — a customer-panel module gated by the same
 * `api.enabled` group key as API keys (webhooks are the outbound half of the
 * developer surface) plus row ownership, defense in depth on top of the
 * tenancy scope. No admin UI exists, so admin-guard users are denied.
 */
class WebhookPolicy
{
    public const CUSTOMER_PERMISSION = 'api.enabled';

    public function __construct(private readonly QuotaService $quota) {}

    public function viewAny(User|Customer $user): bool
    {
        return $user instanceof Customer && $this->quota->allows($user, self::CUSTOMER_PERMISSION);
    }

    public function view(User|Customer $user, Webhook $webhook): bool
    {
        return $this->owns($user, $webhook);
    }

    public function create(User|Customer $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User|Customer $user, Webhook $webhook): bool
    {
        return $this->owns($user, $webhook);
    }

    public function delete(User|Customer $user, Webhook $webhook): bool
    {
        return $this->owns($user, $webhook);
    }

    /** Manual replay of a delivery (F-2.14.2-004). */
    public function replay(User|Customer $user, Webhook $webhook): bool
    {
        return $this->owns($user, $webhook);
    }

    private function owns(User|Customer $user, Webhook $webhook): bool
    {
        return $user instanceof Customer
            && $this->viewAny($user)
            && $webhook->customer_id === $user->id;
    }
}
