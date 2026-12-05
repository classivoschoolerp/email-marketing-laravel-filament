<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * PUT /api/v1/campaigns/{uid} (F-Endpoints-to-impleme-010) — partial update,
 * only while the campaign is editable (draft/scheduled/pending-approval/paused).
 */
final class UpdateCampaignRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'list_uid' => ['sometimes', 'required', 'string', 'max:36'],
            'segment_uid' => ['sometimes', 'nullable', 'string', 'max:36'],
            'subject' => ['sometimes', 'required', 'string', 'max:500'],
            'preheader' => ['sometimes', 'nullable', 'string', 'max:500'],
            'from_name' => ['sometimes', 'required', 'string', 'max:255'],
            'from_email' => ['sometimes', 'required', 'email', 'max:255'],
            'reply_to' => ['sometimes', 'nullable', 'email', 'max:255'],
            'content_html' => ['sometimes', 'nullable', 'string'],
            'plain_text' => ['sometimes', 'nullable', 'string'],
            'send_at' => ['sometimes', 'nullable', 'date'],
            'timezone' => ['sometimes', 'nullable', 'timezone'],
        ];
    }
}
