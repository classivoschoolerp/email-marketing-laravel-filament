<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * ApiException, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk;

/**
 * A non-2xx response, unpacked from the API's ErrorEnvelope schema:
 * {"error": {"code": "...", "message": "...", "details": {...}}}.
 *
 * `details` carries per-field validation messages on a 422.
 */
final class ApiException extends \RuntimeException
{
    /** @var array<string, mixed> */
    public array $details;

    public int $status;

    public string $errorCode;

    /**
     * @param array<string, mixed> $details
     */
    public function __construct(int $status, string $errorCode, string $message, array $details = [])
    {
        parent::__construct($message, $status);

        $this->status = $status;
        $this->errorCode = $errorCode;
        $this->details = $details;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    public static function fromEnvelope(int $status, array $decoded): self
    {
        $error = (array) ($decoded['error'] ?? []);

        return new self(
            $status,
            (string) ($error['code'] ?? 'http_error'),
            (string) ($error['message'] ?? ('HTTP ' . $status)),
            (array) ($error['details'] ?? []),
        );
    }
}
