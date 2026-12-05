/*
 * GENERATED FILE — do not edit by hand.
 *
 * Segments resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Segments — Condition-based list segments. */
class Segments {
    constructor(client) {
        this.client = client;
    }

    /**
     * List segments.
     *
     * GET /lists/{uid}/segments (operationId: listSegments)
     */
    async listSegments(uid, query = {}) {
        return this.client.request('GET', `/lists/${encodeURIComponent(uid)}/segments`, query);
    }

    /**
     * Create a segment.
     *
     * POST /lists/{uid}/segments (operationId: createSegment)
     */
    async createSegment(uid, body, query = {}) {
        return this.client.request('POST', `/lists/${encodeURIComponent(uid)}/segments`, query, body);
    }

    /**
     * Get a segment.
     *
     * GET /lists/{uid}/segments/{segmentUid} (operationId: getSegment)
     */
    async getSegment(uid, segmentUid, query = {}) {
        return this.client.request('GET', `/lists/${encodeURIComponent(uid)}/segments/${encodeURIComponent(segmentUid)}`, query);
    }

    /**
     * Update a segment.
     *
     * PUT /lists/{uid}/segments/{segmentUid} (operationId: updateSegment)
     */
    async updateSegment(uid, segmentUid, body, query = {}) {
        return this.client.request('PUT', `/lists/${encodeURIComponent(uid)}/segments/${encodeURIComponent(segmentUid)}`, query, body);
    }

    /**
     * Delete a segment.
     *
     * DELETE /lists/{uid}/segments/{segmentUid} (operationId: deleteSegment)
     */
    async deleteSegment(uid, segmentUid, query = {}) {
        return this.client.request('DELETE', `/lists/${encodeURIComponent(uid)}/segments/${encodeURIComponent(segmentUid)}`, query);
    }
}

module.exports = Segments;
