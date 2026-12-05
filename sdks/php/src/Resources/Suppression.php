<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Suppression resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Suppression — Blacklist and suppression lists.
 */
final class Suppression
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * List blacklist entries.
     *
     * GET /blacklist (operationId: listBlacklist)
     *
     * @return array<string, mixed>
     */
    public function listBlacklist(array $query = []): array
    {
        return $this->client->request('GET', '/blacklist', $query);
    }

    /**
     * Every page of listBlacklist, merged into one list.
     *
     * @return list<mixed>
     */
    public function listBlacklistAll(array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/blacklist', $query, $maxPages);
    }

    /**
     * Blacklist an email or domain.
     *
     * POST /blacklist (operationId: createBlacklistEntry)
     *
     * @return array<string, mixed>
     */
    public function createBlacklistEntry(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/blacklist', $query, $body);
    }

    /**
     * Remove one of your own blacklist entries.
     *
     * DELETE /blacklist/{email} (operationId: deleteBlacklistEntry)
     *
     * @return array<string, mixed>
     */
    public function deleteBlacklistEntry(string $email, array $query = []): array
    {
        return $this->client->request('DELETE', '/blacklist/' . rawurlencode($email) . '', $query);
    }

    /**
     * List suppression lists.
     *
     * GET /suppression-lists (operationId: listSuppressionLists)
     *
     * @return array<string, mixed>
     */
    public function listSuppressionLists(array $query = []): array
    {
        return $this->client->request('GET', '/suppression-lists', $query);
    }

    /**
     * Every page of listSuppressionLists, merged into one list.
     *
     * @return list<mixed>
     */
    public function listSuppressionListsAll(array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/suppression-lists', $query, $maxPages);
    }

    /**
     * Create a suppression list.
     *
     * POST /suppression-lists (operationId: createSuppressionList)
     *
     * @return array<string, mixed>
     */
    public function createSuppressionList(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/suppression-lists', $query, $body);
    }

    /**
     * Add emails to a suppression list.
     *
     * POST /suppression-lists/{uid}/emails (operationId: addSuppressionEmails)
     *
     * @return array<string, mixed>
     */
    public function addSuppressionEmails(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('POST', '/suppression-lists/' . rawurlencode($uid) . '/emails', $query, $body);
    }
}
