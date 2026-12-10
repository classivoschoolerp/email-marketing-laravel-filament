<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * POST /api/v1/sms/send — transactional SMS (spec §2.10 F-2.10-008).
 */
final class SendSmsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'max:32'],
            'body' => ['required', 'string', 'max:2000'],
            'sender_id' => ['nullable', 'string', 'max:32'],
            'gateway' => ['nullable', 'string', 'max:36'],
            'variables' => ['nullable', 'array'],
        ];
    }
}
