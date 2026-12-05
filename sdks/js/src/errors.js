/*
 * GENERATED FILE — do not edit by hand.
 *
 * Error type, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

/**
 * A non-2xx response, unpacked from the API's ErrorEnvelope schema:
 * {"error": {"code": "...", "message": "...", "details": {...}}}.
 */
class EmpApiError extends Error {
    constructor(status, code, message, details) {
        super(message);
        this.name = 'EmpApiError';
        this.status = status;
        this.code = code;
        this.details = details || {};
    }

    static fromEnvelope(status, decoded) {
        const error = (decoded && decoded.error) || {};

        return new EmpApiError(
            status,
            error.code || 'http_error',
            error.message || ('HTTP ' + status),
            error.details || {}
        );
    }
}

module.exports = { EmpApiError };
