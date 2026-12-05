<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\CampaignType;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/campaigns (F-Endpoints-to-impleme-010) — creates a DRAFT.
 * Mirrors the wizard's details/content requirements; quota + type permission
 * gates run through CampaignQuota in the controller (same services as the
 * wizard), scheduling stays a panel/machine concern.
 */
final class StoreCampaignRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', Rule::enum(CampaignType::class)],
            'list_uid' => ['required', 'string', 'max:36'],
            'segment_uid' => ['nullable', 'string', 'max:36'],
            'template_uid' => ['nullable', 'string', 'max:36'],
            'subject' => ['required', 'string', 'max:500'],
            'preheader' => ['nullable', 'string', 'max:500'],
            'from_name' => ['required', 'string', 'max:255'],
            'from_email' => ['required', 'email', 'max:255'],
            'reply_to' => ['nullable', 'email', 'max:255'],
            'content_html' => ['nullable', 'string'],
            'plain_text' => ['nullable', 'string'],
            'send_at' => ['nullable', 'date'],
            'timezone' => ['nullable', 'timezone'],
        ];
    }
}
