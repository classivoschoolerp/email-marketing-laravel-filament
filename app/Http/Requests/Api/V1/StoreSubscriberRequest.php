<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\SubscriberStatus;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/lists/{uid}/subscribers (F-Endpoints-to-impleme-003).
 * `fields` is a TAG => value map, validated per ListFieldType by
 * FieldValueService inside the controller. `on_duplicate=update` switches the
 * duplicate behaviour from 409 to update-in-place.
 */
final class StoreSubscriberRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'status' => ['nullable', Rule::enum(SubscriberStatus::class)],
            'ip' => ['nullable', 'ip'],
            'fields' => ['nullable', 'array'],
            'on_duplicate' => ['nullable', Rule::in(['update', 'error'])],
        ];
    }
}
