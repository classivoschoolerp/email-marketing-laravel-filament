<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\ListFieldType;
use App\Http\Requests\Api\V1\StoreListFieldRequest;
use App\Http\Requests\Api\V1\UpdateListFieldRequest;
use App\Http\Resources\Api\V1\ListFieldResource;
use App\Models\EmailList;
use App\Models\ListField;
use App\Support\Api\ApiEnvelope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/lists/{uid}/fields (F-Endpoints-to-impleme-008). Types validated
 * against ListFieldType; option rows replaced wholesale when `options` is
 * present, mirroring the panel field editor.
 */
final class ListFieldsController extends ApiController
{
    public function index(Request $request, string $uid): JsonResponse
    {
        $list = $this->findList($uid);

        $fields = $list->fields()->with('options')->get();

        return ApiEnvelope::data(ListFieldResource::collection($fields)->resolve($request));
    }

    public function store(StoreListFieldRequest $request, string $uid): JsonResponse
    {
        $list = $this->findList($uid);
        $data = $request->validated();
        $tag = strtoupper(trim((string) $data['tag']));

        if ($list->fields()->where('tag', $tag)->exists()) {
            return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, [
                'tag' => [__('validation.unique', ['attribute' => 'tag'])],
            ]);
        }

        $field = new ListField;
        $field->customer_id = $list->customer_id;
        $field->list_id = $list->id;
        $field->label = $data['label'];
        $field->tag = $tag;
        $field->type = ListFieldType::from((string) $data['type']);
        $field->required = (bool) ($data['required'] ?? false);
        $field->visible_on_form = (bool) ($data['visible_on_form'] ?? true);
        $field->visible_on_profile = (bool) ($data['visible_on_profile'] ?? true);
        $field->default_value = $data['default_value'] ?? null;
        $field->help_text = $data['help_text'] ?? null;
        $field->sort_order = (int) ($data['sort_order'] ?? 0);
        $field->save();

        $this->syncOptions($field, $data['options'] ?? null);

        return ApiEnvelope::data(
            (new ListFieldResource($field->refresh()->load('options')))->resolve($request),
            status: 201,
        );
    }

    public function show(Request $request, string $uid, int $fieldId): JsonResponse
    {
        $field = $this->findField($this->findList($uid), $fieldId);

        return ApiEnvelope::data((new ListFieldResource($field->load('options')))->resolve($request));
    }

    public function update(UpdateListFieldRequest $request, string $uid, int $fieldId): JsonResponse
    {
        $list = $this->findList($uid);
        $field = $this->findField($list, $fieldId);
        $data = $request->validated();

        if (array_key_exists('tag', $data)) {
            $tag = strtoupper(trim((string) $data['tag']));

            $taken = $list->fields()->where('tag', $tag)->whereKeyNot($field->id)->exists();

            if ($taken) {
                return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, [
                    'tag' => [__('validation.unique', ['attribute' => 'tag'])],
                ]);
            }

            $field->tag = $tag;
        }

        foreach (['label', 'default_value', 'help_text'] as $column) {
            if (array_key_exists($column, $data)) {
                $field->{$column} = $data[$column];
            }
        }

        if (array_key_exists('type', $data)) {
            $field->type = ListFieldType::from((string) $data['type']);
        }

        foreach (['required', 'visible_on_form', 'visible_on_profile'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $field->{$flag} = (bool) $data[$flag];
            }
        }

        if (array_key_exists('sort_order', $data)) {
            $field->sort_order = (int) $data['sort_order'];
        }

        $field->save();

        if (array_key_exists('options', $data)) {
            $this->syncOptions($field, $data['options']);
        }

        return ApiEnvelope::data((new ListFieldResource($field->refresh()->load('options')))->resolve($request));
    }

    public function destroy(string $uid, int $fieldId): JsonResponse
    {
        $field = $this->findField($this->findList($uid), $fieldId);
        $field->delete();

        return ApiEnvelope::data(['deleted' => true]);
    }

    private function findField(EmailList $list, int $fieldId): ListField
    {
        /** @var ListField|null $field */
        $field = $list->fields()->whereKey($fieldId)->first();

        return $field ?? $this->notFound();
    }

    /**
     * @param  list<array{label: string, value: string, sort_order?: int}>|null  $options
     */
    private function syncOptions(ListField $field, ?array $options): void
    {
        if ($options === null) {
            return;
        }

        $field->options()->delete();

        foreach (array_values($options) as $index => $option) {
            $field->options()->create([
                'customer_id' => $field->customer_id,
                'label' => (string) $option['label'],
                'value' => (string) $option['value'],
                'sort_order' => (int) ($option['sort_order'] ?? $index),
            ]);
        }
    }
}
