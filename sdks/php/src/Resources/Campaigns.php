<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Campaigns resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk\Resources;

use Emp\Sdk\Client;

/**
 * Campaigns — Campaigns, lifecycle and statistics.
 */
final class Campaigns
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * List campaigns.
     *
     * GET /campaigns (operationId: listCampaigns)
     *
     * @return array<string, mixed>
     */
    public function listCampaigns(array $query = []): array
    {
        return $this->client->request('GET', '/campaigns', $query);
    }

    /**
     * Every page of listCampaigns, merged into one list.
     *
     * @return list<mixed>
     */
    public function listCampaignsAll(array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/campaigns', $query, $maxPages);
    }

    /**
     * Create a draft campaign.
     *
     * POST /campaigns (operationId: createCampaign)
     *
     * @return array<string, mixed>
     */
    public function createCampaign(array $body, array $query = []): array
    {
        return $this->client->request('POST', '/campaigns', $query, $body);
    }

    /**
     * Get a campaign.
     *
     * GET /campaigns/{uid} (operationId: getCampaign)
     *
     * @return array<string, mixed>
     */
    public function getCampaign(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/campaigns/' . rawurlencode($uid) . '', $query);
    }

    /**
     * Update a campaign.
     *
     * PUT /campaigns/{uid} (operationId: updateCampaign)
     *
     * @return array<string, mixed>
     */
    public function updateCampaign(string $uid, array $body, array $query = []): array
    {
        return $this->client->request('PUT', '/campaigns/' . rawurlencode($uid) . '', $query, $body);
    }

    /**
     * Delete a campaign.
     *
     * DELETE /campaigns/{uid} (operationId: deleteCampaign)
     *
     * @return array<string, mixed>
     */
    public function deleteCampaign(string $uid, array $query = []): array
    {
        return $this->client->request('DELETE', '/campaigns/' . rawurlencode($uid) . '', $query);
    }

    /**
     * Pause or resume a campaign.
     *
     * PUT /campaigns/{uid}/pause-unpause (operationId: pauseUnpauseCampaign)
     *
     * @return array<string, mixed>
     */
    public function pauseUnpauseCampaign(string $uid, array $query = []): array
    {
        return $this->client->request('PUT', '/campaigns/' . rawurlencode($uid) . '/pause-unpause', $query);
    }

    /**
     * Campaign statistics.
     *
     * GET /campaigns/{uid}/stats (operationId: campaignStats)
     *
     * @return array<string, mixed>
     */
    public function campaignStats(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/campaigns/' . rawurlencode($uid) . '/stats', $query);
    }

    /**
     * Campaign bounce log.
     *
     * GET /campaigns/{uid}/bounces (operationId: campaignBounces)
     *
     * @return array<string, mixed>
     */
    public function campaignBounces(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/campaigns/' . rawurlencode($uid) . '/bounces', $query);
    }

    /**
     * Every page of campaignBounces, merged into one list.
     *
     * @return list<mixed>
     */
    public function campaignBouncesAll(string $uid, array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/campaigns/' . rawurlencode($uid) . '/bounces', $query, $maxPages);
    }

    /**
     * Campaign open log.
     *
     * GET /campaigns/{uid}/opens (operationId: campaignOpens)
     *
     * @return array<string, mixed>
     */
    public function campaignOpens(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/campaigns/' . rawurlencode($uid) . '/opens', $query);
    }

    /**
     * Every page of campaignOpens, merged into one list.
     *
     * @return list<mixed>
     */
    public function campaignOpensAll(string $uid, array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/campaigns/' . rawurlencode($uid) . '/opens', $query, $maxPages);
    }

    /**
     * Campaign click log.
     *
     * GET /campaigns/{uid}/clicks (operationId: campaignClicks)
     *
     * @return array<string, mixed>
     */
    public function campaignClicks(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/campaigns/' . rawurlencode($uid) . '/clicks', $query);
    }

    /**
     * Every page of campaignClicks, merged into one list.
     *
     * @return list<mixed>
     */
    public function campaignClicksAll(string $uid, array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/campaigns/' . rawurlencode($uid) . '/clicks', $query, $maxPages);
    }

    /**
     * Campaign unsubscribe log.
     *
     * GET /campaigns/{uid}/unsubscribes (operationId: campaignUnsubscribes)
     *
     * @return array<string, mixed>
     */
    public function campaignUnsubscribes(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/campaigns/' . rawurlencode($uid) . '/unsubscribes', $query);
    }

    /**
     * Every page of campaignUnsubscribes, merged into one list.
     *
     * @return list<mixed>
     */
    public function campaignUnsubscribesAll(string $uid, array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/campaigns/' . rawurlencode($uid) . '/unsubscribes', $query, $maxPages);
    }

    /**
     * Campaign delivery log.
     *
     * GET /campaigns/{uid}/delivery-logs (operationId: campaignDeliveryLogs)
     *
     * @return array<string, mixed>
     */
    public function campaignDeliveryLogs(string $uid, array $query = []): array
    {
        return $this->client->request('GET', '/campaigns/' . rawurlencode($uid) . '/delivery-logs', $query);
    }

    /**
     * Every page of campaignDeliveryLogs, merged into one list.
     *
     * @return list<mixed>
     */
    public function campaignDeliveryLogsAll(string $uid, array $query = [], int $maxPages = 0): array
    {
        return $this->client->paginate('/campaigns/' . rawurlencode($uid) . '/delivery-logs', $query, $maxPages);
    }
}
