<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\EmailList;
use Illuminate\Http\Request;

/**
 * API shape of an email list (Part 5). GET /lists/{uid} adds the per-status
 * counters block (F-Endpoints-to-impleme-002) — counts are computed live,
 * `lists` has no counter columns.
 */
final class ListResource extends ApiResource
{
    public function __construct(mixed $resource, private readonly bool $withCounters = false)
    {
        parent::__construct($resource);
    }

    protected function resourceAttributes(Request $request): array
    {
        /** @var EmailList $list */
        $list = $this->resource;

        $attributes = [
            'uid' => $list->uid,
            'name' => $list->name,
            'description' => $list->description,
            'opt_in' => $list->opt_in?->value,
            'opt_out' => $list->opt_out?->value,
            'from_name' => $list->from_name,
            'from_email' => $list->from_email,
            'reply_to' => $list->reply_to,
            'default_subject' => $list->default_subject,
            'status' => $list->status,
            'created_at' => $list->created_at?->toIso8601String(),
            'updated_at' => $list->updated_at?->toIso8601String(),
        ];

        if ($this->withCounters) {
            $byStatus = $list->statusCounts();

            $attributes['counters'] = [
                'subscribers' => array_sum($byStatus),
                'by_status' => $byStatus,
                'bounces' => $list->bounceTypeCounts(),
            ];
        }

        return $attributes;
    }
}
