/*
 * GENERATED FILE — do not edit by hand.
 *
 * Lists resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Lists — Email lists (audiences). */
class Lists {
    constructor(client) {
        this.client = client;
    }

    /**
     * List email lists.
     *
     * GET /lists (operationId: listLists)
     */
    async listLists(query = {}) {
        return this.client.request('GET', '/lists', query);
    }

    /** Every page of listLists, merged into one array. */
    async listListsAll(query = {}, maxPages = 0) {
        return this.client.paginate('/lists', query, maxPages);
    }

    /**
     * Create an email list.
     *
     * POST /lists (operationId: createList)
     */
    async createList(body, query = {}) {
        return this.client.request('POST', '/lists', query, body);
    }

    /**
     * Get a list with counters.
     *
     * GET /lists/{uid} (operationId: getList)
     */
    async getList(uid, query = {}) {
        return this.client.request('GET', `/lists/${encodeURIComponent(uid)}`, query);
    }

    /**
     * Update a list.
     *
     * PUT /lists/{uid} (operationId: updateList)
     */
    async updateList(uid, body, query = {}) {
        return this.client.request('PUT', `/lists/${encodeURIComponent(uid)}`, query, body);
    }

    /**
     * Delete a list.
     *
     * DELETE /lists/{uid} (operationId: deleteList)
     */
    async deleteList(uid, query = {}) {
        return this.client.request('DELETE', `/lists/${encodeURIComponent(uid)}`, query);
    }
}

module.exports = Lists;
