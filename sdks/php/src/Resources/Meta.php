<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Meta resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Meta — API metadata.
 */
final class Meta
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * This OpenAPI 3.1 document.
     *
     * GET /openapi.json (operationId: openApiDocument)
     *
     * @return array<string, mixed>
     */
    public function openApiDocument(array $query = []): array
    {
        return $this->client->request('GET', '/openapi.json', $query);
    }
}
