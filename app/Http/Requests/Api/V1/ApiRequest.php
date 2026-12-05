<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Support\Api\ApiEnvelope;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base FormRequest for API v1 — failures render the Part 5 error envelope
 * instead of Laravel's default JSON shapes.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authentication + tenancy run in the v1 middleware chain.
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(ApiEnvelope::error(
            'validation_failed',
            __('api.errors.validation'),
            422,
            $validator->errors()->toArray(),
        ));
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(ApiEnvelope::error(
            'forbidden',
            __('api.errors.forbidden'),
            403,
        ));
    }
}
