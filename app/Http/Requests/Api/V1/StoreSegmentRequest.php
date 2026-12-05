<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\SegmentConditionType;
use App\Enums\SegmentMatchType;
use App\Enums\SegmentOperator;
use App\Models\ListSegmentCondition;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/lists/{uid}/segments (F-Endpoints-to-impleme-009). Conditions
 * are validated against the SegmentQueryBuilder vocabulary: each condition
 * type only accepts its own operator family, `between` needs both values,
 * field conditions need either a standard field_key or a list_field_id.
 */
class StoreSegmentRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'match_type' => ['required', Rule::enum(SegmentMatchType::class)],
            'conditions' => ['nullable', 'array'],
            'conditions.*.type' => ['required', Rule::enum(SegmentConditionType::class)],
            'conditions.*.operator' => ['required', Rule::enum(SegmentOperator::class)],
            'conditions.*.field_key' => ['nullable', Rule::in(ListSegmentCondition::fieldKeys())],
            'conditions.*.list_field_id' => ['nullable', 'integer'],
            'conditions.*.value' => ['nullable', 'string', 'max:500'],
            'conditions.*.value2' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $conditions = $this->input('conditions');

            if (! is_array($conditions)) {
                return;
            }

            foreach ($conditions as $index => $condition) {
                if (! is_array($condition)) {
                    continue;
                }

                $type = SegmentConditionType::tryFrom((string) ($condition['type'] ?? ''));
                $operator = SegmentOperator::tryFrom((string) ($condition['operator'] ?? ''));

                if ($type === null || $operator === null) {
                    continue; // Enum rules already reported these.
                }

                // One source of truth for the operator families, so a new
                // condition type (WP-42: engagement / geo / automation) never
                // needs a second list kept in sync here.
                $family = $type->operators();

                if (! in_array($operator, $family, true)) {
                    $validator->errors()->add("conditions.{$index}.operator", __('api.errors.validation'));
                }

                if ($operator->needsValue() && trim((string) ($condition['value'] ?? '')) === '') {
                    $validator->errors()->add("conditions.{$index}.value", __('validation.required', ['attribute' => "conditions.{$index}.value"]));
                }

                if ($operator->needsSecondValue() && trim((string) ($condition['value2'] ?? '')) === '') {
                    $validator->errors()->add("conditions.{$index}.value2", __('validation.required', ['attribute' => "conditions.{$index}.value2"]));
                }

                if ($type === SegmentConditionType::Field
                    && empty($condition['list_field_id'])
                    && ($condition['field_key'] ?? ListSegmentCondition::KEY_EMAIL) !== ListSegmentCondition::KEY_EMAIL) {
                    $validator->errors()->add("conditions.{$index}.field_key", __('api.errors.validation'));
                }
            }
        });
    }
}
