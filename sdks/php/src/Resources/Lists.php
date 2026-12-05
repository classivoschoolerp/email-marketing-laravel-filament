<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Lists resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Lists — Email lists (audiences).
 */
final class Lists
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * List email lists.
     *
     * GET /lists (operationId: listLists)
     *
     * @return array<string, mixed>
     */
    public function listLists(array $query = []): array
    {
        return $this->client->request('GET', '/lists', $query);
    }

    /**
     * Every page of listLists, merged into one list.
     *
     * @return list<mixed>
     */
    public function listListsAll(array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/lists', $query, $maxPages);
    }

    /**
     * Create an email list.
     *
     * POST /lists (operationId: createList)
     *
     * @return array<string, mixed>
     */
    public function createList(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/lists', $query, $body);
    }

    /**
     * Get a list with counters.
     *
     * GET /lists/{uid} (operationId: getList)
     *
     * @return array<string, mixed>
     */
    public function getList(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/lists/' . rawurlencode($uid) . '', $query);
    }

    /**
     * Update a list.
     *
     * PUT /lists/{uid} (operationId: updateList)
     *
     * @return array<string, mixed>
     */
    public function updateList(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('PUT', '/lists/' . rawurlencode($uid) . '', $query, $body);
    }

    /**
     * Delete a list.
     *
     * DELETE /lists/{uid} (operationId: deleteList)
     *
     * @return array<string, mixed>
     */
    public function deleteList(string $uid, array $query = []): array
    {
        return $this->client->request('DELETE', '/lists/' . rawurlencode($uid) . '', $query);
    }
}
