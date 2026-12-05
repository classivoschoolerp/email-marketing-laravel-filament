<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * POST /api/v1/automations/{uid}/enroll (F-Endpoints-to-impleme-020).
 * Identify the subscriber either by `subscriber_uid` or by `email`
 * (optionally narrowed to one of the tenant's lists with `list_uid`).
 */
final class EnrollAutomationRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'subscriber_uid' => ['required_without:email', 'nullable', 'string', 'max:64'],
            'email' => ['required_without:subscriber_uid', 'nullable', 'email', 'max:255'],
            'list_uid' => ['nullable', 'string', 'max:64'],
            'payload' => ['nullable', 'array'],
        ];
    }
}
