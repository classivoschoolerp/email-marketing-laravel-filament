/*
 * GENERATED FILE — do not edit by hand.
 *
 * Geo resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Geo — Countries and zones. */
class Geo {
    constructor(client) {
        this.client = client;
    }

    /**
     * List countries.
     *
     * GET /countries (operationId: listCountries)
     */
    async listCountries(query = {}) {
        return this.client.request('GET', '/countries', query);
    }

    /**
     * List zones for a country.
     *
     * GET /zones (operationId: listZones)
     */
    async listZones(query = {}) {
        return this.client.request('GET', '/zones', query);
    }
}

module.exports = Geo;
