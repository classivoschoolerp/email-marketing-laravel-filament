<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\ListFieldType;
use App\Models\ListField;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/lists/{uid}/fields (F-Endpoints-to-impleme-008). Types are
 * validated against ListFieldType; option-backed types must ship options;
 * reserved merge tags are rejected (mirrors the panel field editor).
 */
final class StoreListFieldRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:255'],
            'tag' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            'type' => ['required', Rule::enum(ListFieldType::class)],
            'required' => ['nullable', 'boolean'],
            'visible_on_form' => ['nullable', 'boolean'],
            'visible_on_profile' => ['nullable', 'boolean'],
            'default_value' => ['nullable', 'string', 'max:255'],
            'help_text' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'options' => ['nullable', 'array'],
            'options.*.label' => ['required_with:options', 'string', 'max:255'],
            'options.*.value' => ['required_with:options', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $tag = strtoupper(trim((string) $this->input('tag', '')));

            if ($tag !== '' && ListField::isReservedTag($tag)) {
                $validator->errors()->add('tag', __('lists.fields.tag_reserved', ['tag' => $tag]));
            }

            $type = ListFieldType::tryFrom((string) $this->input('type', ''));

            if ($type !== null && $type->hasOptions() && ! is_array($this->input('options')) ) {
                $validator->errors()->add('options', __('api.errors.validation'));
            }
        });
    }
}
