<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Templates resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Templates — Email templates.
 */
final class Templates
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * List templates.
     *
     * GET /templates (operationId: listTemplates)
     *
     * @return array<string, mixed>
     */
    public function listTemplates(array $query = []): array
    {
        return $this->client->request('GET', '/templates', $query);
    }

    /**
     * Every page of listTemplates, merged into one list.
     *
     * @return list<mixed>
     */
    public function listTemplatesAll(array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/templates', $query, $maxPages);
    }

    /**
     * Create a template.
     *
     * POST /templates (operationId: createTemplate)
     *
     * @return array<string, mixed>
     */
    public function createTemplate(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/templates', $query, $body);
    }

    /**
     * Get a template.
     *
     * GET /templates/{uid} (operationId: getTemplate)
     *
     * @return array<string, mixed>
     */
    public function getTemplate(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/templates/' . rawurlencode($uid) . '', $query);
    }

    /**
     * Update a template.
     *
     * PUT /templates/{uid} (operationId: updateTemplate)
     *
     * @return array<string, mixed>
     */
    public function updateTemplate(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('PUT', '/templates/' . rawurlencode($uid) . '', $query, $body);
    }

    /**
     * Delete a template.
     *
     * DELETE /templates/{uid} (operationId: deleteTemplate)
     *
     * @return array<string, mixed>
     */
    public function deleteTemplate(string $uid, array $query = []): array
    {
        return $this->client->request('DELETE', '/templates/' . rawurlencode($uid) . '', $query);
    }
}
