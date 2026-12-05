<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * POST /api/v1/lists/subscribers/unsubscribe-by-email-from-all-lists
 * (F-Endpoints-to-impleme-007).
 */
final class UnsubscribeByEmailRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
        ];
    }
}
