<?php

declare(strict_types=1);

namespace App\Sms;

use App\Models\SmsGatewayConfig;
use InvalidArgumentException;

/**
 * SMS gateway registry (spec §2.10 F-2.10-002) — a deliberate mirror of
 * App\Sending\DriverRegistry (docs/ARCHITECTURE.md rule 2).
 *
 * Self-initialising from config('emp-sms.gateways') and bound as a singleton
 * from routes/modules/sms.php (the D-41/D-51 boot-time wiring precedent), so
 * runtime registrations survive. Plugins (§6.1) add vendors either by merging
 * a key => class entry into that config from their service provider, or by
 * resolving the registry and calling register() at boot.
 */
class SmsGatewayRegistry
{
    /** @var array<string, class-string<SmsGateway>> */
    private array $classes = [];

    /** @var array<string, SmsGateway> resolved instances */
    private array $instances = [];

    public function __construct()
    {
        foreach (config('emp-sms.gateways', []) as $key => $class) {
            $this->register($key, $class);
        }
    }

    /**
     * @param  class-string<SmsGateway>|SmsGateway  $gateway
     */
    public function register(string $key, string|SmsGateway $gateway): void
    {
        if ($gateway instanceof SmsGateway) {
            $this->instances[$key] = $gateway;
            $this->classes[$key] = $gateway::class;

            return;
        }

        if (! is_subclass_of($gateway, SmsGateway::class)) {
            throw new InvalidArgumentException(
                "SMS gateway [{$gateway}] must implement ".SmsGateway::class.'.'
            );
        }

        $this->classes[$key] = $gateway;
        unset($this->instances[$key]);
    }

    public function has(string $key): bool
    {
        return isset($this->classes[$key]);
    }

    public function driver(string $key): SmsGateway
    {
        if (! $this->has($key)) {
            throw new InvalidArgumentException("Unknown SMS gateway [{$key}].");
        }

        return $this->instances[$key] ??= app($this->classes[$key]);
    }

    public function forGateway(SmsGatewayConfig $gateway): SmsGateway
    {
        return $this->driver((string) $gateway->driver);
    }

    /** @return list<string> registered gateway keys */
    public function keys(): array
    {
        return array_keys($this->classes);
    }

    /** @return array<string, SmsGateway> keyed by driver key */
    public function all(): array
    {
        foreach ($this->classes as $key => $class) {
            $this->driver($key);
        }

        return $this->instances;
    }

    /** @return array<string, string> key => label, for select options */
    public function options(): array
    {
        return array_map(static fn (SmsGateway $g): string => $g->label(), $this->all());
    }
}
