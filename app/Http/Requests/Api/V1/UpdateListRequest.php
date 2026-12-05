<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\OptInType;
use Illuminate\Validation\Rule;

/**
 * PUT /api/v1/lists/{uid} (F-Endpoints-to-impleme-001) — partial update.
 */
final class UpdateListRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'opt_in' => ['sometimes', Rule::enum(OptInType::class)],
            'opt_out' => ['sometimes', Rule::enum(OptInType::class)],
            'from_name' => ['sometimes', 'required', 'string', 'max:255'],
            'from_email' => ['sometimes', 'required', 'email', 'max:255'],
            'reply_to' => ['sometimes', 'nullable', 'email', 'max:255'],
            'default_subject' => ['sometimes', 'nullable', 'string', 'max:500'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'company_address_1' => ['sometimes', 'nullable', 'string', 'max:255'],
            'company_city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'company_country' => ['sometimes', 'nullable', 'string', 'max:64'],
            'company_zip' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
    }
}
