<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\SubscriberStatus;
use Illuminate\Validation\Rule;

/**
 * PUT /api/v1/lists/{uid}/subscribers/{sub_uid} (F-Endpoints-to-impleme-003).
 * Status changes flow through the Subscriber model so lifecycle cascades fire.
 */
final class UpdateSubscriberRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['sometimes', 'required', 'email', 'max:255'],
            'status' => ['sometimes', Rule::enum(SubscriberStatus::class)],
            'ip' => ['sometimes', 'nullable', 'ip'],
            'fields' => ['sometimes', 'array'],
        ];
    }
}
