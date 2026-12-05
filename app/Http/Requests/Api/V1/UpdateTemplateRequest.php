<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\TemplateBuilder;
use Illuminate\Validation\Rule;

/**
 * PUT /api/v1/templates/{uid} (F-Endpoints-to-impleme-014).
 */
final class UpdateTemplateRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'builder' => ['sometimes', Rule::enum(TemplateBuilder::class)],
            'content_html' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
