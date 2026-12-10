/*
 * GENERATED FILE — do not edit by hand.
 *
 * Sms resource, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/** SMS — Transactional SMS. */
class Sms {
    constructor(client) {
        this.client = client;
    }

    /**
     * Send a transactional SMS.
     *
     * POST /sms/send (operationId: sendTransactionalSms)
     */
    async sendTransactionalSms(body, query = {}) {
        return this.client.request('POST', '/sms/send', query, body);
    }

    /**
     * Get the status of an SMS.
     *
     * GET /sms/{id} (operationId: getSms)
     */
    async getSms(id, query = {}) {
        return this.client.request('GET', `/sms/${encodeURIComponent(id)}`, query);
    }
}

module.exports = Sms;
