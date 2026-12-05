<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\Validator;

/**
 * POST /api/v1/blacklist (F-Endpoints-to-impleme-018). Accepts a single email
 * address or, with is_domain=true, a bare domain (WP-16 domain rows).
 */
final class StoreBlacklistEntryRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
            'is_domain' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $value = strtolower(trim((string) $this->input('email', '')));
            $isDomain = (bool) $this->boolean('is_domain');

            if ($value === '') {
                return;
            }

            if ($isDomain) {
                if (! preg_match('/^@?[a-z0-9.-]+\.[a-z]{2,}$/', $value)) {
                    $validator->errors()->add('email', __('validation.email', ['attribute' => 'email']));
                }
            } elseif (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $validator->errors()->add('email', __('validation.email', ['attribute' => 'email']));
            }
        });
    }
}
