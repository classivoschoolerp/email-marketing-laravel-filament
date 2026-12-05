/*
 * GENERATED FILE — do not edit by hand.
 *
 * Subscribers resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Subscribers — List subscribers and lifecycle actions. */
class Subscribers {
    constructor(client) {
        this.client = client;
    }

    /**
     * Unsubscribe an email address from every list.
     *
     * POST /lists/subscribers/unsubscribe-by-email-from-all-lists (operationId: unsubscribeEverywhere)
     */
    async unsubscribeEverywhere(body, query = {}) {
        return this.client.request('POST', '/lists/subscribers/unsubscribe-by-email-from-all-lists', query, body);
    }

    /**
     * List subscribers.
     *
     * GET /lists/{uid}/subscribers (operationId: listSubscribers)
     */
    async listSubscribers(uid, query = {}) {
        return this.client.request('GET', `/lists/${encodeURIComponent(uid)}/subscribers`, query);
    }

    /** Every page of listSubscribers, merged into one array. */
    async listSubscribersAll(uid, query = {}, maxPages = 0) {
        return this.client.paginate(`/lists/${encodeURIComponent(uid)}/subscribers`, query, maxPages);
    }

    /**
     * Create a subscriber.
     *
     * POST /lists/{uid}/subscribers (operationId: createSubscriber)
     */
    async createSubscriber(uid, body, query = {}) {
        return this.client.request('POST', `/lists/${encodeURIComponent(uid)}/subscribers`, query, body);
    }

    /**
     * Bulk create/update subscribers.
     *
     * POST /lists/{uid}/subscribers/bulk (operationId: bulkSubscribers)
     */
    async bulkSubscribers(uid, body, query = {}) {
        return this.client.request('POST', `/lists/${encodeURIComponent(uid)}/subscribers/bulk`, query, body);
    }

    /**
     * Find a subscriber by email.
     *
     * GET /lists/{uid}/subscribers/search-by-email (operationId: searchSubscriberByEmail)
     */
    async searchSubscriberByEmail(uid, query = {}) {
        return this.client.request('GET', `/lists/${encodeURIComponent(uid)}/subscribers/search-by-email`, query);
    }

    /**
     * Get a subscriber.
     *
     * GET /lists/{uid}/subscribers/{subscriberUid} (operationId: getSubscriber)
     */
    async getSubscriber(uid, subscriberUid, query = {}) {
        return this.client.request('GET', `/lists/${encodeURIComponent(uid)}/subscribers/${encodeURIComponent(subscriberUid)}`, query);
    }

    /**
     * Update a subscriber.
     *
     * PUT /lists/{uid}/subscribers/{subscriberUid} (operationId: updateSubscriber)
     */
    async updateSubscriber(uid, subscriberUid, body, query = {}) {
        return this.client.request('PUT', `/lists/${encodeURIComponent(uid)}/subscribers/${encodeURIComponent(subscriberUid)}`, query, body);
    }

    /**
     * Delete a subscriber.
     *
     * DELETE /lists/{uid}/subscribers/{subscriberUid} (operationId: deleteSubscriber)
     */
    async deleteSubscriber(uid, subscriberUid, query = {}) {
        return this.client.request('DELETE', `/lists/${encodeURIComponent(uid)}/subscribers/${encodeURIComponent(subscriberUid)}`, query);
    }

    /**
     * Unsubscribe a subscriber.
     *
     * PUT /lists/{uid}/subscribers/{subscriberUid}/unsubscribe (operationId: unsubscribeSubscriber)
     */
    async unsubscribeSubscriber(uid, subscriberUid, query = {}) {
        return this.client.request('PUT', `/lists/${encodeURIComponent(uid)}/subscribers/${encodeURIComponent(subscriberUid)}/unsubscribe`, query);
    }
}

module.exports = Subscribers;
