<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\SuppressionList;
use Illuminate\Http\Request;

/**
 * API shape of a suppression list (Part 5, F-Endpoints-to-impleme-019).
 */
final class SuppressionListResource extends ApiResource
{
    protected function resourceAttributes(Request $request): array
    {
        /** @var SuppressionList $list */
        $list = $this->resource;

        return [
            'uid' => $list->uid,
            'name' => $list->name,
            'description' => $list->description,
            'emails_count' => (int) $list->emails_count,
            'created_at' => $list->created_at?->toIso8601String(),
            'updated_at' => $list->updated_at?->toIso8601String(),
        ];
    }
}
