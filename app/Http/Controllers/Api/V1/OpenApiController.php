<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Services\Api\OpenApiSpec;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/openapi.json (F-Endpoints-to-impleme-027). Served without API
 * credentials — the document describes the API and contains no tenant data;
 * the customer-panel docs page (§2.14.3) links to it directly.
 */
final class OpenApiController extends ApiController
{
    public function __invoke(OpenApiSpec $spec): JsonResponse
    {
        return response()->json($spec->build(), 200, [], JSON_UNESCAPED_SLASHES);
    }
}
