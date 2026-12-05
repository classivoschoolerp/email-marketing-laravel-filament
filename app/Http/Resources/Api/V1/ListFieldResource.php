<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\ListField;
use Illuminate\Http\Request;

/**
 * API shape of a list custom field (Part 5, F-Endpoints-to-impleme-008).
 */
final class ListFieldResource extends ApiResource
{
    protected function resourceAttributes(Request $request): array
    {
        /** @var ListField $field */
        $field = $this->resource;

        return [
            'id' => $field->id,
            'label' => $field->label,
            'tag' => $field->tag,
            'type' => $field->type?->value,
            'required' => (bool) $field->required,
            'visible_on_form' => (bool) $field->visible_on_form,
            'visible_on_profile' => (bool) $field->visible_on_profile,
            'default_value' => $field->default_value,
            'help_text' => $field->help_text,
            'sort_order' => (int) $field->sort_order,
            'validation' => $field->validation,
            'options' => $field->options->map(static fn ($option): array => [
                'label' => $option->label,
                'value' => $option->value,
                'sort_order' => (int) $option->sort_order,
            ])->values()->all(),
            'created_at' => $field->created_at?->toIso8601String(),
            'updated_at' => $field->updated_at?->toIso8601String(),
        ];
    }
}
