<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Support\Api\ApiQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base resource for API v1 output — subclasses declare attributes() and the
 * base applies ?fields= sparse fieldsets (F-Endpoints-to-impleme-024).
 */
abstract class ApiResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    abstract protected function resourceAttributes(Request $request): array;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $attributes = $this->resourceAttributes($request);
        $fields = ApiQuery::fields($request);

        if ($fields === null) {
            return $attributes;
        }

        return array_intersect_key($attributes, array_flip($fields));
    }
}
