<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * POST /api/v1/suppression-lists (F-Endpoints-to-impleme-019).
 */
final class StoreSuppressionListRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
