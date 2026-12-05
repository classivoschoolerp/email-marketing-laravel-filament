<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Models\ApiKey;

/**
 * Per-key scope/permission selection for API v1 (spec §2.14.1 F-2.14.1-004).
 *
 * A scope is a `resource:action` string stored on `api_keys.scopes` (json).
 * Enforcement lives in {@see \App\Http\Middleware\Api\ApiScope}, which maps the
 * matched ROUTE NAME onto the single scope that route requires — a table, not
 * per-route decoration, so a new route can never silently ship unguarded
 * (ApiScopesTest asserts every registered v1 route name has an entry).
 *
 * ── Default for a key with NO scopes selected ────────────────────────────────
 * An empty/null `scopes` value grants every scope in {@see self::ALL} — i.e.
 * every NON-PRIVILEGED scope. Keys created before this row existed therefore
 * keep working exactly as they did (backwards compatibility), while the
 * privileged scopes in {@see self::PRIVILEGED} are NEVER granted implicitly:
 * they must be listed explicitly on the key. That distinction is what lets
 * `admin` gate `/customers` (F-Endpoints-to-impleme-022) without turning every
 * legacy tenant key into a platform master key.
 *
 * ── Who may hold a privileged scope ──────────────────────────────────────────
 * `admin` additionally requires the `api.admin` D-42 matrix permission on the
 * key's customer, which defaults to DENIED (config emp.group_permissions
 * .defaults.api.admin = false) and can only be switched on by a platform admin
 * from the customer-group matrix or a per-customer override (D-43). The
 * customer panel only offers the scope while that permission is on, and the
 * middleware re-checks it on every request, so revoking the permission kills
 * existing admin keys immediately.
 */
final class ApiScopes
{
    public const LISTS_READ = 'lists:read';

    public const LISTS_WRITE = 'lists:write';

    public const SUBSCRIBERS_READ = 'subscribers:read';

    public const SUBSCRIBERS_WRITE = 'subscribers:write';

    public const CAMPAIGNS_READ = 'campaigns:read';

    public const CAMPAIGNS_WRITE = 'campaigns:write';

    public const TEMPLATES_READ = 'templates:read';

    public const TEMPLATES_WRITE = 'templates:write';

    public const SERVERS_READ = 'servers:read';

    public const SERVERS_WRITE = 'servers:write';

    public const SUPPRESSION_READ = 'suppression:read';

    public const SUPPRESSION_WRITE = 'suppression:write';

    public const TRANSACTIONAL_READ = 'transactional:read';

    public const TRANSACTIONAL_SEND = 'transactional:send';

    public const SMS_READ = 'sms:read';

    public const SMS_SEND = 'sms:send';

    public const AUTOMATIONS_WRITE = 'automations:write';

    public const EVENTS_WRITE = 'events:write';

    public const SSO_ISSUE = 'sso:issue';

    /** Privileged: platform-wide, never granted by the empty-scopes default. */
    public const ADMIN = 'admin';

    /**
     * Every non-privileged scope — also the effective set of a key that has no
     * scopes selected.
     *
     * @var list<string>
     */
    public const ALL = [
        self::LISTS_READ,
        self::LISTS_WRITE,
        self::SUBSCRIBERS_READ,
        self::SUBSCRIBERS_WRITE,
        self::CAMPAIGNS_READ,
        self::CAMPAIGNS_WRITE,
        self::TEMPLATES_READ,
        self::TEMPLATES_WRITE,
        self::SERVERS_READ,
        self::SERVERS_WRITE,
        self::SUPPRESSION_READ,
        self::SUPPRESSION_WRITE,
        self::TRANSACTIONAL_READ,
        self::TRANSACTIONAL_SEND,
        self::SMS_READ,
        self::SMS_SEND,
        self::AUTOMATIONS_WRITE,
        self::EVENTS_WRITE,
        self::SSO_ISSUE,
    ];

    /**
     * Scopes that must always be listed explicitly on the key AND backed by a
     * matrix permission.
     *
     * @var list<string>
     */
    public const PRIVILEGED = [
        self::ADMIN,
    ];

    /** D-42 matrix permission that authorises the `admin` scope. */
    public const ADMIN_PERMISSION = 'api.admin';

    /**
     * Route name (WITHOUT the `api.v1.` prefix) => required scope, or null for
     * routes that need authentication but no particular scope.
     *
     * @var array<string, string|null>
     */
    public const ROUTES = [
        // Lists + list configuration (F-Endpoints-to-impleme-001/002/008/009)
        'lists.index' => self::LISTS_READ,
        'lists.show' => self::LISTS_READ,
        'lists.store' => self::LISTS_WRITE,
        'lists.update' => self::LISTS_WRITE,
        'lists.destroy' => self::LISTS_WRITE,
        'lists.fields.index' => self::LISTS_READ,
        'lists.fields.show' => self::LISTS_READ,
        'lists.fields.store' => self::LISTS_WRITE,
        'lists.fields.update' => self::LISTS_WRITE,
        'lists.fields.destroy' => self::LISTS_WRITE,
        'lists.segments.index' => self::LISTS_READ,
        'lists.segments.show' => self::LISTS_READ,
        'lists.segments.store' => self::LISTS_WRITE,
        'lists.segments.update' => self::LISTS_WRITE,
        'lists.segments.destroy' => self::LISTS_WRITE,

        // Subscribers (F-Endpoints-to-impleme-003..007)
        'lists.subscribers.index' => self::SUBSCRIBERS_READ,
        'lists.subscribers.show' => self::SUBSCRIBERS_READ,
        'lists.subscribers.search' => self::SUBSCRIBERS_READ,
        'lists.subscribers.store' => self::SUBSCRIBERS_WRITE,
        'lists.subscribers.bulk' => self::SUBSCRIBERS_WRITE,
        'lists.subscribers.update' => self::SUBSCRIBERS_WRITE,
        'lists.subscribers.destroy' => self::SUBSCRIBERS_WRITE,
        'lists.subscribers.unsubscribe' => self::SUBSCRIBERS_WRITE,
        'lists.subscribers.unsubscribe-everywhere' => self::SUBSCRIBERS_WRITE,

        // Campaigns (F-Endpoints-to-impleme-010..013)
        'campaigns.index' => self::CAMPAIGNS_READ,
        'campaigns.show' => self::CAMPAIGNS_READ,
        'campaigns.stats' => self::CAMPAIGNS_READ,
        'campaigns.bounces' => self::CAMPAIGNS_READ,
        'campaigns.opens' => self::CAMPAIGNS_READ,
        'campaigns.clicks' => self::CAMPAIGNS_READ,
        'campaigns.unsubscribes' => self::CAMPAIGNS_READ,
        'campaigns.delivery-logs' => self::CAMPAIGNS_READ,
        'campaigns.store' => self::CAMPAIGNS_WRITE,
        'campaigns.update' => self::CAMPAIGNS_WRITE,
        'campaigns.destroy' => self::CAMPAIGNS_WRITE,
        'campaigns.pause-unpause' => self::CAMPAIGNS_WRITE,

        // Templates (F-Endpoints-to-impleme-014)
        'templates.index' => self::TEMPLATES_READ,
        'templates.show' => self::TEMPLATES_READ,
        'templates.store' => self::TEMPLATES_WRITE,
        'templates.update' => self::TEMPLATES_WRITE,
        'templates.destroy' => self::TEMPLATES_WRITE,

        // Delivery servers (F-Endpoints-to-impleme-015)
        'delivery-servers.index' => self::SERVERS_READ,
        'delivery-servers.show' => self::SERVERS_READ,
        'delivery-servers.store' => self::SERVERS_WRITE,
        'delivery-servers.update' => self::SERVERS_WRITE,
        'delivery-servers.destroy' => self::SERVERS_WRITE,

        // Suppression (F-Endpoints-to-impleme-018/019)
        'blacklist.index' => self::SUPPRESSION_READ,
        'blacklist.store' => self::SUPPRESSION_WRITE,
        'blacklist.destroy' => self::SUPPRESSION_WRITE,
        'suppression-lists.index' => self::SUPPRESSION_READ,
        'suppression-lists.store' => self::SUPPRESSION_WRITE,
        'suppression-lists.emails' => self::SUPPRESSION_WRITE,

        // Transactional + SMS (F-Endpoints-to-impleme-016/017, §2.10)
        'transactional-emails.send' => self::TRANSACTIONAL_SEND,
        'transactional-emails.send-template' => self::TRANSACTIONAL_SEND,
        'transactional-emails.batch' => self::TRANSACTIONAL_SEND,
        'transactional-emails.show' => self::TRANSACTIONAL_READ,
        'sms.send' => self::SMS_SEND,
        'sms.show' => self::SMS_READ,

        // Automations + custom events (F-Endpoints-to-impleme-020/021)
        'automations.enroll' => self::AUTOMATIONS_WRITE,
        'events.store' => self::EVENTS_WRITE,

        // Customers — admin-scoped key only (F-Endpoints-to-impleme-022)
        'customers.index' => self::ADMIN,
        'customers.show' => self::ADMIN,
        'customers.store' => self::ADMIN,
        'customers.update' => self::ADMIN,
        'customers.destroy' => self::ADMIN,

        // One-time login tokens (§6.7 F-6.7-001)
        'sso.login-tokens.store' => self::SSO_ISSUE,

        // Reference data any authenticated key may read.
        'countries' => null,
        'zones' => null,
    ];

    /**
     * The scope a route requires, or null when it requires none.
     * Unknown route names require no scope — the OpenAPI/scope drift tests are
     * what keep the table complete, not a runtime deny-all that would break
     * every module route the moment someone adds one.
     */
    public static function requiredFor(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        $short = str_starts_with($routeName, 'api.v1.')
            ? substr($routeName, strlen('api.v1.'))
            : $routeName;

        return self::ROUTES[$short] ?? null;
    }

    /**
     * The scopes actually stored on a key, normalised. An empty result means
     * "no selection" and is expanded by {@see self::effective()}.
     *
     * @return list<string>
     */
    public static function selected(ApiKey $key): array
    {
        $raw = $key->scopes ?? [];

        if (! is_array($raw)) {
            return [];
        }

        $known = array_merge(self::ALL, self::PRIVILEGED);

        return array_values(array_unique(array_filter(
            array_map(static fn ($scope): string => trim((string) $scope), $raw),
            static fn (string $scope): bool => in_array($scope, $known, true),
        )));
    }

    /**
     * The scopes a key effectively holds: its selection, or — when nothing is
     * selected — every non-privileged scope (backwards compatibility).
     *
     * @return list<string>
     */
    public static function effective(ApiKey $key): array
    {
        $selected = self::selected($key);

        return $selected === [] ? self::ALL : $selected;
    }

    public static function keyAllows(ApiKey $key, string $scope): bool
    {
        return in_array($scope, self::effective($key), true);
    }

    public static function isPrivileged(string $scope): bool
    {
        return in_array($scope, self::PRIVILEGED, true);
    }

    /**
     * Scope => translated label, for the customer-panel selector.
     *
     * @param  list<string>  $scopes
     * @return array<string, string>
     */
    public static function labels(array $scopes): array
    {
        $options = [];

        foreach ($scopes as $scope) {
            $options[$scope] = __('api.keys.scope_labels.'.$scope);
        }

        return $options;
    }
}
