<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Segments resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Segments — Condition-based list segments.
 */
final class Segments
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * List segments.
     *
     * GET /lists/{uid}/segments (operationId: listSegments)
     *
     * @return array<string, mixed>
     */
    public function listSegments(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/lists/' . rawurlencode($uid) . '/segments', $query);
    }

    /**
     * Create a segment.
     *
     * POST /lists/{uid}/segments (operationId: createSegment)
     *
     * @return array<string, mixed>
     */
    public function createSegment(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('POST', '/lists/' . rawurlencode($uid) . '/segments', $query, $body);
    }

    /**
     * Get a segment.
     *
     * GET /lists/{uid}/segments/{segmentUid} (operationId: getSegment)
     *
     * @return array<string, mixed>
     */
    public function getSegment(string $uid, string $segmentUid, array $query = []): array
    {
        return $this->client->request('GET', '/lists/' . rawurlencode($uid) . '/segments/' . rawurlencode($segmentUid) . '', $query);
    }

    /**
     * Update a segment.
     *
     * PUT /lists/{uid}/segments/{segmentUid} (operationId: updateSegment)
     *
     * @return array<string, mixed>
     */
    public function updateSegment(string $uid, string $segmentUid, array $body, array $query = []): array
    {
        return $this->client->request('PUT', '/lists/' . rawurlencode($uid) . '/segments/' . rawurlencode($segmentUid) . '', $query, $body);
    }

    /**
     * Delete a segment.
     *
     * DELETE /lists/{uid}/segments/{segmentUid} (operationId: deleteSegment)
     *
     * @return array<string, mixed>
     */
    public function deleteSegment(string $uid, string $segmentUid, array $query = []): array
    {
        return $this->client->request('DELETE', '/lists/' . rawurlencode($uid) . '/segments/' . rawurlencode($segmentUid) . '', $query);
    }
}
