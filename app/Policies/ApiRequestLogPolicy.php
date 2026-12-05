<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ApiRequestLog;
use App\Models\Customer;
use App\Models\User;
use App\Support\Roles\RoleChecker;

/**
 * §3.27 F-3.27-009 API request logs (WP-40).
 *
 * Admin-only and read-only. The table is deliberately NOT tenant-scoped
 * (a failed-auth request belongs to no customer), so there is no safe
 * customer-guard view of it: a tenant's own per-key request log already
 * exists on the §2.14.1 API keys screen and is fenced by key ownership.
 */
class ApiRequestLogPolicy
{
    public const ADMIN_PERMISSION = 'logs.view';

    public function __construct(private readonly RoleChecker $checker) {}

    public function viewAny(User|Customer $user): bool
    {
        return $user instanceof User
            && $this->checker->hasActivePermission($user, self::ADMIN_PERMISSION);
    }

    public function view(User|Customer $user, ApiRequestLog $log): bool
    {
        return $this->viewAny($user);
    }

    public function create(User|Customer $user): bool
    {
        return false;
    }

    public function update(User|Customer $user, ApiRequestLog $log): bool
    {
        return false;
    }

    public function delete(User|Customer $user, ApiRequestLog $log): bool
    {
        return false;
    }
}
