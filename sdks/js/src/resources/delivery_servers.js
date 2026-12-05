/*
 * GENERATED FILE — do not edit by hand.
 *
 * DeliveryServers resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Delivery servers — Sending (delivery) servers. Secrets are write-only. */
class DeliveryServers {
    constructor(client) {
        this.client = client;
    }

    /**
     * List delivery servers.
     *
     * GET /delivery-servers (operationId: listDeliveryServers)
     */
    async listDeliveryServers(query = {}) {
        return this.client.request('GET', '/delivery-servers', query);
    }

    /** Every page of listDeliveryServers, merged into one array. */
    async listDeliveryServersAll(query = {}, maxPages = 0) {
        return this.client.paginate('/delivery-servers', query, maxPages);
    }

    /**
     * Create a delivery server.
     *
     * POST /delivery-servers (operationId: createDeliveryServer)
     */
    async createDeliveryServer(body, query = {}) {
        return this.client.request('POST', '/delivery-servers', query, body);
    }

    /**
     * Get a delivery server.
     *
     * GET /delivery-servers/{uid} (operationId: getDeliveryServer)
     */
    async getDeliveryServer(uid, query = {}) {
        return this.client.request('GET', `/delivery-servers/${encodeURIComponent(uid)}`, query);
    }

    /**
     * Update a delivery server.
     *
     * PUT /delivery-servers/{uid} (operationId: updateDeliveryServer)
     */
    async updateDeliveryServer(uid, body, query = {}) {
        return this.client.request('PUT', `/delivery-servers/${encodeURIComponent(uid)}`, query, body);
    }

    /**
     * Delete a delivery server.
     *
     * DELETE /delivery-servers/{uid} (operationId: deleteDeliveryServer)
     */
    async deleteDeliveryServer(uid, query = {}) {
        return this.client.request('DELETE', `/delivery-servers/${encodeURIComponent(uid)}`, query);
    }
}

module.exports = DeliveryServers;
