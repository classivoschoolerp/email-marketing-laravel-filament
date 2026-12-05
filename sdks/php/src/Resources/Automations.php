<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Automations resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Automations — Automation enrollment.
 */
final class Automations
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Enroll a subscriber into an automation.
     *
     * POST /automations/{uid}/enroll (operationId: enrollInAutomation)
     *
     * @return array<string, mixed>
     */
    public function enrollInAutomation(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('POST', '/automations/' . rawurlencode($uid) . '/enroll', $query, $body);
    }
}
