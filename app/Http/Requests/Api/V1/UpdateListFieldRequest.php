<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\ListFieldType;
use App\Models\ListField;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * PUT /api/v1/lists/{uid}/fields/{id} (F-Endpoints-to-impleme-008).
 */
final class UpdateListFieldRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:255'],
            'tag' => ['sometimes', 'required', 'string', 'max:64', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            'type' => ['sometimes', Rule::enum(ListFieldType::class)],
            'required' => ['sometimes', 'boolean'],
            'visible_on_form' => ['sometimes', 'boolean'],
            'visible_on_profile' => ['sometimes', 'boolean'],
            'default_value' => ['sometimes', 'nullable', 'string', 'max:255'],
            'help_text' => ['sometimes', 'nullable', 'string', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'options' => ['sometimes', 'array'],
            'options.*.label' => ['required_with:options', 'string', 'max:255'],
            'options.*.value' => ['required_with:options', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->has('tag')) {
                $tag = strtoupper(trim((string) $this->input('tag', '')));

                if ($tag !== '' && ListField::isReservedTag($tag)) {
                    $validator->errors()->add('tag', __('lists.fields.tag_reserved', ['tag' => $tag]));
                }
            }
        });
    }
}
