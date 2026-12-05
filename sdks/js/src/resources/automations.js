/*
 * GENERATED FILE — do not edit by hand.
 *
 * Automations resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** Automations — Automation enrollment. */
class Automations {
    constructor(client) {
        this.client = client;
    }

    /**
     * Enroll a subscriber into an automation.
     *
     * POST /automations/{uid}/enroll (operationId: enrollInAutomation)
     */
    async enrollInAutomation(uid, body, query = {}) {
        return this.client.request('POST', `/automations/${encodeURIComponent(uid)}/enroll`, query, body);
    }
}

module.exports = Automations;
