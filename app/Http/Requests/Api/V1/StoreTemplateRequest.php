<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\TemplateBuilder;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/templates (F-Endpoints-to-impleme-014).
 */
final class StoreTemplateRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'builder' => ['nullable', Rule::enum(TemplateBuilder::class)],
            'content_html' => ['nullable', 'string'],
        ];
    }
}
