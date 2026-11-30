<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Support\Roles\RoleChecker;

/**
 * §3.27 F-3.27-010 webhook delivery logs (WP-40).
 *
 * The customer-side view of these rows is gated through the WEBHOOK
 * (WebhookPolicy) because that is what the tenant owns; this policy exists
 * for the admin viewer only and grants `logs.view` holders a read-only,
 * cross-tenant window.
 *
 * `replay` is denied on the admin guard on purpose: replaying a tenant's
 * webhook re-delivers a payload to THEIR endpoint, which is a customer
 * action with customer consequences (WebhookDispatcher::replay is reachable
 * only from the §2.14.2 customer screen).
 */
class WebhookDeliveryPolicy
{
    public const ADMIN_PERMISSION = 'logs.view';

    public function __construct(private readonly RoleChecker $checker) {}

    public function viewAny(User|Customer $user): bool
    {
        return $user instanceof User
            && $this->checker->hasActivePermission($user, self::ADMIN_PERMISSION);
    }

    public function view(User|Customer $user, WebhookDelivery $delivery): bool
    {
        return $this->viewAny($user);
    }

    public function create(User|Customer $user): bool
    {
        return false;
    }

    public function update(User|Customer $user, WebhookDelivery $delivery): bool
    {
        return false;
    }

    public function delete(User|Customer $user, WebhookDelivery $delivery): bool
    {
        return false;
    }

    public function replay(User|Customer $user, WebhookDelivery $delivery): bool
    {
        return false;
    }
}
