<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * DeliveryServers resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Delivery servers — Sending (delivery) servers. Secrets are write-only.
 */
final class DeliveryServers
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * List delivery servers.
     *
     * GET /delivery-servers (operationId: listDeliveryServers)
     *
     * @return array<string, mixed>
     */
    public function listDeliveryServers(array $query = []): array
    {
        return $this->client->request('GET', '/delivery-servers', $query);
    }

    /**
     * Every page of listDeliveryServers, merged into one list.
     *
     * @return list<mixed>
     */
    public function listDeliveryServersAll(array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/delivery-servers', $query, $maxPages);
    }

    /**
     * Create a delivery server.
     *
     * POST /delivery-servers (operationId: createDeliveryServer)
     *
     * @return array<string, mixed>
     */
    public function createDeliveryServer(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/delivery-servers', $query, $body);
    }

    /**
     * Get a delivery server.
     *
     * GET /delivery-servers/{uid} (operationId: getDeliveryServer)
     *
     * @return array<string, mixed>
     */
    public function getDeliveryServer(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/delivery-servers/' . rawurlencode($uid) . '', $query);
    }

    /**
     * Update a delivery server.
     *
     * PUT /delivery-servers/{uid} (operationId: updateDeliveryServer)
     *
     * @return array<string, mixed>
     */
    public function updateDeliveryServer(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('PUT', '/delivery-servers/' . rawurlencode($uid) . '', $query, $body);
    }

    /**
     * Delete a delivery server.
     *
     * DELETE /delivery-servers/{uid} (operationId: deleteDeliveryServer)
     *
     * @return array<string, mixed>
     */
    public function deleteDeliveryServer(string $uid, array $query = []): array
    {
        return $this->client->request('DELETE', '/delivery-servers/' . rawurlencode($uid) . '', $query);
    }
}
