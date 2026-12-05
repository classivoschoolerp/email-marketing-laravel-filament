<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Events resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Events — Custom event ingestion for automation triggers.
 */
final class Events
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Raise a custom event for a subscriber.
     *
     * POST /events (operationId: ingestEvent)
     *
     * @return array<string, mixed>
     */
    public function ingestEvent(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/events', $query, $body);
    }
}
