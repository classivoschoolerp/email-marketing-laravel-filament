<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ApiKey;
use App\Models\Customer;
use App\Models\User;
use App\Services\Quota\QuotaService;

/**
 * API keys (§2.14.1) — customer-panel-only, gated by the D-42 group permission
 * `api.enabled` plus the numeric `max_api_keys` limit on create, plus row
 * ownership (defense in depth on top of the tenancy scope). Admin-guard users
 * are denied — no admin UI exists for keys.
 */
class ApiKeyPolicy
{
    public const CUSTOMER_PERMISSION = 'api.enabled';

    public const COUNT_KEY = 'max_api_keys';

    public function __construct(private readonly QuotaService $quota) {}

    public function viewAny(User|Customer $user): bool
    {
        return $user instanceof Customer && $this->quota->allows($user, self::CUSTOMER_PERMISSION);
    }

    public function view(User|Customer $user, ApiKey $key): bool
    {
        return $this->owns($user, $key);
    }

    public function create(User|Customer $user): bool
    {
        if (! $user instanceof Customer || ! $this->viewAny($user)) {
            return false;
        }

        return $this->quota->withinLimit(
            $user,
            self::COUNT_KEY,
            ApiKey::withoutTenancy()->where('customer_id', $user->id)->count(),
        );
    }

    public function update(User|Customer $user, ApiKey $key): bool
    {
        return $this->owns($user, $key);
    }

    public function delete(User|Customer $user, ApiKey $key): bool
    {
        return $this->owns($user, $key);
    }

    public function regenerate(User|Customer $user, ApiKey $key): bool
    {
        return $this->owns($user, $key);
    }

    private function owns(User|Customer $user, ApiKey $key): bool
    {
        return $user instanceof Customer
            && $this->viewAny($user)
            && $key->customer_id === $user->id;
    }
}
