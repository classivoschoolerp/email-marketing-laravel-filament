<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\ListSegment;
use Illuminate\Http\Request;

/**
 * API shape of a list segment (Part 5, F-Endpoints-to-impleme-009).
 */
final class SegmentResource extends ApiResource
{
    protected function resourceAttributes(Request $request): array
    {
        /** @var ListSegment $segment */
        $segment = $this->resource;

        return [
            'uid' => $segment->uid,
            'name' => $segment->name,
            'match_type' => $segment->match_type?->value,
            'conditions' => $segment->conditions->map(static fn ($condition): array => [
                'type' => $condition->type?->value,
                'field_key' => $condition->field_key,
                'list_field_id' => $condition->list_field_id,
                'operator' => $condition->operator?->value,
                'value' => $condition->value,
                'value2' => $condition->value2,
                'sort_order' => (int) $condition->sort_order,
            ])->values()->all(),
            'created_at' => $segment->created_at?->toIso8601String(),
            'updated_at' => $segment->updated_at?->toIso8601String(),
        ];
    }
}
