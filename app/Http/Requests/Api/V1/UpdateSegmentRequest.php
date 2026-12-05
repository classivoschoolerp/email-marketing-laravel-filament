<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\SegmentMatchType;
use Illuminate\Validation\Rule;

/**
 * PUT /api/v1/lists/{uid}/segments/{seg_uid} (F-Endpoints-to-impleme-009).
 * When `conditions` is present the full set replaces the existing conditions;
 * condition validation is inherited from StoreSegmentRequest::withValidator.
 */
final class UpdateSegmentRequest extends StoreSegmentRequest
{
    public function rules(): array
    {
        $rules = parent::rules();

        $rules['name'] = ['sometimes', 'required', 'string', 'max:255'];
        $rules['match_type'] = ['sometimes', Rule::enum(SegmentMatchType::class)];
        $rules['conditions'] = ['sometimes', 'array'];

        return $rules;
    }
}
