<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Subscribers resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Subscribers — List subscribers and lifecycle actions.
 */
final class Subscribers
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Unsubscribe an email address from every list.
     *
     * POST /lists/subscribers/unsubscribe-by-email-from-all-lists (operationId: unsubscribeEverywhere)
     *
     * @return array<string, mixed>
     */
    public function unsubscribeEverywhere(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/lists/subscribers/unsubscribe-by-email-from-all-lists', $query, $body);
    }

    /**
     * List subscribers.
     *
     * GET /lists/{uid}/subscribers (operationId: listSubscribers)
     *
     * @return array<string, mixed>
     */
    public function listSubscribers(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/lists/' . rawurlencode($uid) . '/subscribers', $query);
    }

    /**
     * Every page of listSubscribers, merged into one list.
     *
     * @return list<mixed>
     */
    public function listSubscribersAll(string $uid, array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/lists/' . rawurlencode($uid) . '/subscribers', $query, $maxPages);
    }

    /**
     * Create a subscriber.
     *
     * POST /lists/{uid}/subscribers (operationId: createSubscriber)
     *
     * @return array<string, mixed>
     */
    public function createSubscriber(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('POST', '/lists/' . rawurlencode($uid) . '/subscribers', $query, $body);
    }

    /**
     * Bulk create/update subscribers.
     *
     * POST /lists/{uid}/subscribers/bulk (operationId: bulkSubscribers)
     *
     * @return array<string, mixed>
     */
    public function bulkSubscribers(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('POST', '/lists/' . rawurlencode($uid) . '/subscribers/bulk', $query, $body);
    }

    /**
     * Find a subscriber by email.
     *
     * GET /lists/{uid}/subscribers/search-by-email (operationId: searchSubscriberByEmail)
     *
     * @return array<string, mixed>
     */
    public function searchSubscriberByEmail(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/lists/' . rawurlencode($uid) . '/subscribers/search-by-email', $query);
    }

    /**
     * Get a subscriber.
     *
     * GET /lists/{uid}/subscribers/{subscriberUid} (operationId: getSubscriber)
     *
     * @return array<string, mixed>
     */
    public function getSubscriber(string $uid, string $subscriberUid, array $query = []): array
    {
        return $this->client->request('GET', '/lists/' . rawurlencode($uid) . '/subscribers/' . rawurlencode($subscriberUid) . '', $query);
    }

    /**
     * Update a subscriber.
     *
     * PUT /lists/{uid}/subscribers/{subscriberUid} (operationId: updateSubscriber)
     *
     * @return array<string, mixed>
     */
    public function updateSubscriber(string $uid, string $subscriberUid, array $body, array $query = []): array
    {
        return $this->client->request('PUT', '/lists/' . rawurlencode($uid) . '/subscribers/' . rawurlencode($subscriberUid) . '', $query, $body);
    }

    /**
     * Delete a subscriber.
     *
     * DELETE /lists/{uid}/subscribers/{subscriberUid} (operationId: deleteSubscriber)
     *
     * @return array<string, mixed>
     */
    public function deleteSubscriber(string $uid, string $subscriberUid, array $query = []): array
    {
        return $this->client->request('DELETE', '/lists/' . rawurlencode($uid) . '/subscribers/' . rawurlencode($subscriberUid) . '', $query);
    }

    /**
     * Unsubscribe a subscriber.
     *
     * PUT /lists/{uid}/subscribers/{subscriberUid}/unsubscribe (operationId: unsubscribeSubscriber)
     *
     * @return array<string, mixed>
     */
    public function unsubscribeSubscriber(string $uid, string $subscriberUid, array $query = []): array
    {
        return $this->client->request('PUT', '/lists/' . rawurlencode($uid) . '/subscribers/' . rawurlencode($subscriberUid) . '/unsubscribe', $query);
    }
}
