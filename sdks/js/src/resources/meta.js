/*
 * GENERATED FILE — do not edit by hand.
 *
 * Meta resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Meta — API metadata. */
class Meta {
    constructor(client) {
        this.client = client;
    }

    /**
     * This OpenAPI 3.1 document.
     *
     * GET /openapi.json (operationId: openApiDocument)
     */
    async openApiDocument(query = {}) {
        return this.client.request('GET', '/openapi.json', query);
    }
}

module.exports = Meta;
