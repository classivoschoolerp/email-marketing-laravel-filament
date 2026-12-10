<?php

declare(strict_types=1);

namespace App\Sms;

use App\Models\SmsGatewayConfig;

/**
 * SMS gateway contract (spec §2.10 F-2.10-002, docs/ARCHITECTURE.md rule 2).
 *
 * Deliberately the same shape as App\Sending\SendingDriver so the two driver
 * ecosystems read identically: a stable `key()`, a `label()` for pickers, a
 * `send()` that returns an honest result and never throws for delivery
 * failures, a `validateConfig()`, and a declarative `formSchema()` the
 * Filament resource maps to components — the module itself stays UI-free
 * (docs/ARCHITECTURE.md rule 1). New vendors implement this and register with
 * SmsGatewayRegistry; no core change is ever required.
 *
 * The model is named SmsGatewayConfig rather than SmsGateway precisely so
 * this interface can own the natural name, mirroring
 * SendingDriver ↔ DeliveryServer.
 */
interface SmsGateway
{
    /** Stable driver key (config emp-sms.gateways). */
    public function key(): string;

    /** Human label for pickers. */
    public function label(): string;

    /** Deliver one message through the given gateway row. */
    public function send(SmsMessage $message, SmsGatewayConfig $gateway): SmsResult;

    /**
     * Validate the gateway row for this driver.
     *
     * @return array<string, string> attribute => error message; empty = valid
     */
    public function validateConfig(SmsGatewayConfig $gateway): array;

    /**
     * Parse an inbound webhook payload into normalised events.
     *
     * Two kinds, both optional per vendor:
     *   ['type' => 'inbound',  'from' => '+1…', 'text' => 'STOP']
     *   ['type' => 'delivery', 'message_id' => '…', 'status' => 'delivered|failed|undelivered', 'error' => ?string]
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function parseWebhook(array $payload): array;

    /**
     * Declarative per-driver config fields for the add/edit UI. Each spec:
     * ['name' => attribute or "config.x", 'type' => text|password|number|toggle|select,
     *  'label' => translation key under lang/en/sms.php, 'required' => bool,
     *  'options' => array<string,string>, 'default' => scalar|null, 'help' => ?key].
     *
     * @return list<array<string, mixed>>
     */
    public function formSchema(): array;
}
