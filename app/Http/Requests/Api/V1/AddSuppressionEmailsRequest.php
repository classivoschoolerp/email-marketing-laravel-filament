<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * POST /api/v1/suppression-lists/{uid}/emails (F-Endpoints-to-impleme-019).
 * `emails` may be an array of addresses or a single string with whitespace/
 * comma/semicolon separators (SuppressionListEmails::parse handles both).
 */
final class AddSuppressionEmailsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'emails' => ['required'],
        ];
    }
}
