<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Fields resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Fields — Per-list custom fields.
 */
final class Fields
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * List custom fields.
     *
     * GET /lists/{uid}/fields (operationId: listFields)
     *
     * @return array<string, mixed>
     */
    public function listFields(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/lists/' . rawurlencode($uid) . '/fields', $query);
    }

    /**
     * Create a custom field.
     *
     * POST /lists/{uid}/fields (operationId: createField)
     *
     * @return array<string, mixed>
     */
    public function createField(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('POST', '/lists/' . rawurlencode($uid) . '/fields', $query, $body);
    }

    /**
     * Get a custom field.
     *
     * GET /lists/{uid}/fields/{fieldId} (operationId: getField)
     *
     * @return array<string, mixed>
     */
    public function getField(string $uid, string $fieldId, array $query = []): array
    {
        return $this->client->request('GET', '/lists/' . rawurlencode($uid) . '/fields/' . rawurlencode($fieldId) . '', $query);
    }

    /**
     * Update a custom field.
     *
     * PUT /lists/{uid}/fields/{fieldId} (operationId: updateField)
     *
     * @return array<string, mixed>
     */
    public function updateField(string $uid, string $fieldId, array $body, array $query = []): array
    {
        return $this->client->request('PUT', '/lists/' . rawurlencode($uid) . '/fields/' . rawurlencode($fieldId) . '', $query, $body);
    }

    /**
     * Delete a custom field.
     *
     * DELETE /lists/{uid}/fields/{fieldId} (operationId: deleteField)
     *
     * @return array<string, mixed>
     */
    public function deleteField(string $uid, string $fieldId, array $query = []): array
    {
        return $this->client->request('DELETE', '/lists/' . rawurlencode($uid) . '/fields/' . rawurlencode($fieldId) . '', $query);
    }
}
