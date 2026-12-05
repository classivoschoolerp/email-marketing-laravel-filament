/*
 * GENERATED FILE — do not edit by hand.
 *
 * Fields resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Fields — Per-list custom fields. */
class Fields {
    constructor(client) {
        this.client = client;
    }

    /**
     * List custom fields.
     *
     * GET /lists/{uid}/fields (operationId: listFields)
     */
    async listFields(uid, query = {}) {
        return this.client.request('GET', `/lists/${encodeURIComponent(uid)}/fields`, query);
    }

    /**
     * Create a custom field.
     *
     * POST /lists/{uid}/fields (operationId: createField)
     */
    async createField(uid, body, query = {}) {
        return this.client.request('POST', `/lists/${encodeURIComponent(uid)}/fields`, query, body);
    }

    /**
     * Get a custom field.
     *
     * GET /lists/{uid}/fields/{fieldId} (operationId: getField)
     */
    async getField(uid, fieldId, query = {}) {
        return this.client.request('GET', `/lists/${encodeURIComponent(uid)}/fields/${encodeURIComponent(fieldId)}`, query);
    }

    /**
     * Update a custom field.
     *
     * PUT /lists/{uid}/fields/{fieldId} (operationId: updateField)
     */
    async updateField(uid, fieldId, body, query = {}) {
        return this.client.request('PUT', `/lists/${encodeURIComponent(uid)}/fields/${encodeURIComponent(fieldId)}`, query, body);
    }

    /**
     * Delete a custom field.
     *
     * DELETE /lists/{uid}/fields/{fieldId} (operationId: deleteField)
     */
    async deleteField(uid, fieldId, query = {}) {
        return this.client.request('DELETE', `/lists/${encodeURIComponent(uid)}/fields/${encodeURIComponent(fieldId)}`, query);
    }
}

module.exports = Fields;
