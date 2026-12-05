<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Campaign;
use Illuminate\Http\Request;

/**
 * API shape of a campaign (Part 5, F-Endpoints-to-impleme-010). Content is
 * included on single-resource responses only (withContent).
 */
final class CampaignResource extends ApiResource
{
    public function __construct(mixed $resource, private readonly bool $withContent = false)
    {
        parent::__construct($resource);
    }

    protected function resourceAttributes(Request $request): array
    {
        /** @var Campaign $campaign */
        $campaign = $this->resource;

        $attributes = [
            'uid' => $campaign->uid,
            'name' => $campaign->name,
            'type' => $campaign->type?->value,
            'status' => $campaign->status?->value,
            'subject' => $campaign->subject,
            'preheader' => $campaign->preheader,
            'from_name' => $campaign->from_name,
            'from_email' => $campaign->from_email,
            'reply_to' => $campaign->reply_to,
            'list_uid' => $campaign->list?->uid,
            'segment_uid' => $campaign->segment?->uid,
            'template_uid' => $campaign->template?->uid,
            'send_at' => $campaign->send_at?->toIso8601String(),
            'timezone' => $campaign->timezone,
            'delivery' => [
                'total' => (int) $campaign->delivery_total,
                'sent' => (int) $campaign->delivery_sent,
                'failed' => (int) $campaign->delivery_failed,
            ],
            'created_at' => $campaign->created_at?->toIso8601String(),
            'updated_at' => $campaign->updated_at?->toIso8601String(),
        ];

        if ($this->withContent) {
            $attributes['content_html'] = $campaign->content_html;
            $attributes['plain_text'] = $campaign->plain_text;
        }

        return $attributes;
    }
}
