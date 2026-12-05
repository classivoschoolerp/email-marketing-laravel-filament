<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Geo resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Geo — Countries and zones.
 */
final class Geo
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * List countries.
     *
     * GET /countries (operationId: listCountries)
     *
     * @return array<string, mixed>
     */
    public function listCountries(array $query = []): array
    {
        return $this->client->request('GET', '/countries', $query);
    }

    /**
     * List zones for a country.
     *
     * GET /zones (operationId: listZones)
     *
     * @return array<string, mixed>
     */
    public function listZones(array $query = []): array
    {
        return $this->client->request('GET', '/zones', $query);
    }
}
