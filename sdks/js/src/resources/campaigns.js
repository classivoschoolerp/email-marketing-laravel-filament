/*
 * GENERATED FILE — do not edit by hand.
 *
 * Campaigns resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Campaigns — Campaigns, lifecycle and statistics. */
class Campaigns {
    constructor(client) {
        this.client = client;
    }

    /**
     * List campaigns.
     *
     * GET /campaigns (operationId: listCampaigns)
     */
    async listCampaigns(query = {}) {
        return this.client.request('GET', '/campaigns', query);
    }

    /** Every page of listCampaigns, merged into one array. */
    async listCampaignsAll(query = {}, maxPages = 0) {
        return this.client.paginate('/campaigns', query, maxPages);
    }

    /**
     * Create a draft campaign.
     *
     * POST /campaigns (operationId: createCampaign)
     */
    async createCampaign(body, query = {}) {
        return this.client.request('POST', '/campaigns', query, body);
    }

    /**
     * Get a campaign.
     *
     * GET /campaigns/{uid} (operationId: getCampaign)
     */
    async getCampaign(uid, query = {}) {
        return this.client.request('GET', `/campaigns/${encodeURIComponent(uid)}`, query);
    }

    /**
     * Update a campaign.
     *
     * PUT /campaigns/{uid} (operationId: updateCampaign)
     */
    async updateCampaign(uid, body, query = {}) {
        return this.client.request('PUT', `/campaigns/${encodeURIComponent(uid)}`, query, body);
    }

    /**
     * Delete a campaign.
     *
     * DELETE /campaigns/{uid} (operationId: deleteCampaign)
     */
    async deleteCampaign(uid, query = {}) {
        return this.client.request('DELETE', `/campaigns/${encodeURIComponent(uid)}`, query);
    }

    /**
     * Pause or resume a campaign.
     *
     * PUT /campaigns/{uid}/pause-unpause (operationId: pauseUnpauseCampaign)
     */
    async pauseUnpauseCampaign(uid, query = {}) {
        return this.client.request('PUT', `/campaigns/${encodeURIComponent(uid)}/pause-unpause`, query);
    }

    /**
     * Campaign statistics.
     *
     * GET /campaigns/{uid}/stats (operationId: campaignStats)
     */
    async campaignStats(uid, query = {}) {
        return this.client.request('GET', `/campaigns/${encodeURIComponent(uid)}/stats`, query);
    }

    /**
     * Campaign bounce log.
     *
     * GET /campaigns/{uid}/bounces (operationId: campaignBounces)
     */
    async campaignBounces(uid, query = {}) {
        return this.client.request('GET', `/campaigns/${encodeURIComponent(uid)}/bounces`, query);
    }

    /** Every page of campaignBounces, merged into one array. */
    async campaignBouncesAll(uid, query = {}, maxPages = 0) {
        return this.client.paginate(`/campaigns/${encodeURIComponent(uid)}/bounces`, query, maxPages);
    }

    /**
     * Campaign open log.
     *
     * GET /campaigns/{uid}/opens (operationId: campaignOpens)
     */
    async campaignOpens(uid, query = {}) {
        return this.client.request('GET', `/campaigns/${encodeURIComponent(uid)}/opens`, query);
    }

    /** Every page of campaignOpens, merged into one array. */
    async campaignOpensAll(uid, query = {}, maxPages = 0) {
        return this.client.paginate(`/campaigns/${encodeURIComponent(uid)}/opens`, query, maxPages);
    }

    /**
     * Campaign click log.
     *
     * GET /campaigns/{uid}/clicks (operationId: campaignClicks)
     */
    async campaignClicks(uid, query = {}) {
        return this.client.request('GET', `/campaigns/${encodeURIComponent(uid)}/clicks`, query);
    }

    /** Every page of campaignClicks, merged into one array. */
    async campaignClicksAll(uid, query = {}, maxPages = 0) {
        return this.client.paginate(`/campaigns/${encodeURIComponent(uid)}/clicks`, query, maxPages);
    }

    /**
     * Campaign unsubscribe log.
     *
     * GET /campaigns/{uid}/unsubscribes (operationId: campaignUnsubscribes)
     */
    async campaignUnsubscribes(uid, query = {}) {
        return this.client.request('GET', `/campaigns/${encodeURIComponent(uid)}/unsubscribes`, query);
    }

    /** Every page of campaignUnsubscribes, merged into one array. */
    async campaignUnsubscribesAll(uid, query = {}, maxPages = 0) {
        return this.client.paginate(`/campaigns/${encodeURIComponent(uid)}/unsubscribes`, query, maxPages);
    }

    /**
     * Campaign delivery log.
     *
     * GET /campaigns/{uid}/delivery-logs (operationId: campaignDeliveryLogs)
     */
    async campaignDeliveryLogs(uid, query = {}) {
        return this.client.request('GET', `/campaigns/${encodeURIComponent(uid)}/delivery-logs`, query);
    }

    /** Every page of campaignDeliveryLogs, merged into one array. */
    async campaignDeliveryLogsAll(uid, query = {}, maxPages = 0) {
        return this.client.paginate(`/campaigns/${encodeURIComponent(uid)}/delivery-logs`, query, maxPages);
    }
}

module.exports = Campaigns;
