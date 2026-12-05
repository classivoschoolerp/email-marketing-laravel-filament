<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\OptInType;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/lists (F-Endpoints-to-impleme-001) — mirrors the required
 * fields of the customer-panel list form.
 */
final class StoreListRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'opt_in' => ['nullable', Rule::enum(OptInType::class)],
            'opt_out' => ['nullable', Rule::enum(OptInType::class)],
            'from_name' => ['required', 'string', 'max:255'],
            'from_email' => ['required', 'email', 'max:255'],
            'reply_to' => ['nullable', 'email', 'max:255'],
            'default_subject' => ['nullable', 'string', 'max:500'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_address_1' => ['nullable', 'string', 'max:255'],
            'company_city' => ['nullable', 'string', 'max:255'],
            'company_country' => ['nullable', 'string', 'max:64'],
            'company_zip' => ['nullable', 'string', 'max:32'],
        ];
    }
}
