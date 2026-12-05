/*
 * GENERATED FILE — do not edit by hand.
 *
 * Templates resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Templates — Email templates. */
class Templates {
    constructor(client) {
        this.client = client;
    }

    /**
     * List templates.
     *
     * GET /templates (operationId: listTemplates)
     */
    async listTemplates(query = {}) {
        return this.client.request('GET', '/templates', query);
    }

    /** Every page of listTemplates, merged into one array. */
    async listTemplatesAll(query = {}, maxPages = 0) {
        return this.client.paginate('/templates', query, maxPages);
    }

    /**
     * Create a template.
     *
     * POST /templates (operationId: createTemplate)
     */
    async createTemplate(body, query = {}) {
        return this.client.request('POST', '/templates', query, body);
    }

    /**
     * Get a template.
     *
     * GET /templates/{uid} (operationId: getTemplate)
     */
    async getTemplate(uid, query = {}) {
        return this.client.request('GET', `/templates/${encodeURIComponent(uid)}`, query);
    }

    /**
     * Update a template.
     *
     * PUT /templates/{uid} (operationId: updateTemplate)
     */
    async updateTemplate(uid, body, query = {}) {
        return this.client.request('PUT', `/templates/${encodeURIComponent(uid)}`, query, body);
    }

    /**
     * Delete a template.
     *
     * DELETE /templates/{uid} (operationId: deleteTemplate)
     */
    async deleteTemplate(uid, query = {}) {
        return this.client.request('DELETE', `/templates/${encodeURIComponent(uid)}`, query);
    }
}

module.exports = Templates;
