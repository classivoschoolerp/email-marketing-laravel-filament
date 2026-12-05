/*
 * GENERATED FILE — do not edit by hand.
 *
 * Suppression resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Suppression — Blacklist and suppression lists. */
class Suppression {
    constructor(client) {
        this.client = client;
    }

    /**
     * List blacklist entries.
     *
     * GET /blacklist (operationId: listBlacklist)
     */
    async listBlacklist(query = {}) {
        return this.client.request('GET', '/blacklist', query);
    }

    /** Every page of listBlacklist, merged into one array. */
    async listBlacklistAll(query = {}, maxPages = 0) {
        return this.client.paginate('/blacklist', query, maxPages);
    }

    /**
     * Blacklist an email or domain.
     *
     * POST /blacklist (operationId: createBlacklistEntry)
     */
    async createBlacklistEntry(body, query = {}) {
        return this.client.request('POST', '/blacklist', query, body);
    }

    /**
     * Remove one of your own blacklist entries.
     *
     * DELETE /blacklist/{email} (operationId: deleteBlacklistEntry)
     */
    async deleteBlacklistEntry(email, query = {}) {
        return this.client.request('DELETE', `/blacklist/${encodeURIComponent(email)}`, query);
    }

    /**
     * List suppression lists.
     *
     * GET /suppression-lists (operationId: listSuppressionLists)
     */
    async listSuppressionLists(query = {}) {
        return this.client.request('GET', '/suppression-lists', query);
    }

    /** Every page of listSuppressionLists, merged into one array. */
    async listSuppressionListsAll(query = {}, maxPages = 0) {
        return this.client.paginate('/suppression-lists', query, maxPages);
    }

    /**
     * Create a suppression list.
     *
     * POST /suppression-lists (operationId: createSuppressionList)
     */
    async createSuppressionList(body, query = {}) {
        return this.client.request('POST', '/suppression-lists', query, body);
    }

    /**
     * Add emails to a suppression list.
     *
     * POST /suppression-lists/{uid}/emails (operationId: addSuppressionEmails)
     */
    async addSuppressionEmails(uid, body, query = {}) {
        return this.client.request('POST', `/suppression-lists/${encodeURIComponent(uid)}/emails`, query, body);
    }
}

module.exports = Suppression;
