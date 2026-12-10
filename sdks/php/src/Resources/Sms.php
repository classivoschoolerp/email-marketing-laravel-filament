<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Sms resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * SMS — Transactional SMS.
 */
final class Sms
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Send a transactional SMS.
     *
     * POST /sms/send (operationId: sendTransactionalSms)
     *
     * @return array<string, mixed>
     */
    public function sendTransactionalSms(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/sms/send', $query, $body);
    }

    /**
     * Get the status of an SMS.
     *
     * GET /sms/{id} (operationId: getSms)
     *
     * @return array<string, mixed>
     */
    public function getSms(string $id, array $query = []): array
    {
        return $this->client->request('GET', '/sms/' . rawurlencode($id) . '', $query);
    }
}
