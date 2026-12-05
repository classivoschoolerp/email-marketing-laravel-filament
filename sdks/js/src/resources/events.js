/*
 * GENERATED FILE — do not edit by hand.
 *
 * Events resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Events — Custom event ingestion for automation triggers. */
class Events {
    constructor(client) {
        this.client = client;
    }

    /**
     * Raise a custom event for a subscriber.
     *
     * POST /events (operationId: ingestEvent)
     */
    async ingestEvent(body, query = {}) {
        return this.client.request('POST', '/events', query, body);
    }
}

module.exports = Events;
