<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\SegmentMatchType;
use App\Http\Requests\Api\V1\StoreSegmentRequest;
use App\Http\Requests\Api\V1\UpdateSegmentRequest;
use App\Http\Resources\Api\V1\SegmentResource;
use App\Models\EmailList;
use App\Models\ListSegment;
use App\Support\Api\ApiEnvelope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/lists/{uid}/segments (F-Endpoints-to-impleme-009). Condition
 * vocabulary is enforced by StoreSegmentRequest against the exact enums
 * SegmentQueryBuilder consumes; a referenced list_field_id must belong to the
 * same list.
 */
final class SegmentsController extends ApiController
{
    public function index(Request $request, string $uid): JsonResponse
    {
        $list = $this->findList($uid);

        $segments = $list->segments()->with('conditions')->orderByDesc('created_at')->get();

        return ApiEnvelope::data(SegmentResource::collection($segments)->resolve($request));
    }

    public function store(StoreSegmentRequest $request, string $uid): JsonResponse
    {
        $list = $this->findList($uid);
        $data = $request->validated();

        $error = $this->assertFieldsBelongToList($list, $data['conditions'] ?? []);

        if ($error !== null) {
            return $error;
        }

        $segment = new ListSegment;
        $segment->customer_id = $list->customer_id;
        $segment->list_id = $list->id;
        $segment->name = $data['name'];
        $segment->match_type = SegmentMatchType::from((string) $data['match_type']);
        $segment->save();

        $this->syncConditions($segment, $data['conditions'] ?? []);

        return ApiEnvelope::data(
            (new SegmentResource($segment->refresh()->load('conditions')))->resolve($request),
            status: 201,
        );
    }

    public function show(Request $request, string $uid, string $segmentUid): JsonResponse
    {
        $segment = $this->findSegment($this->findList($uid), $segmentUid);

        return ApiEnvelope::data((new SegmentResource($segment->load('conditions')))->resolve($request));
    }

    public function update(UpdateSegmentRequest $request, string $uid, string $segmentUid): JsonResponse
    {
        $list = $this->findList($uid);
        $segment = $this->findSegment($list, $segmentUid);
        $data = $request->validated();

        if (array_key_exists('conditions', $data)) {
            $error = $this->assertFieldsBelongToList($list, $data['conditions']);

            if ($error !== null) {
                return $error;
            }
        }

        if (array_key_exists('name', $data)) {
            $segment->name = $data['name'];
        }

        if (array_key_exists('match_type', $data)) {
            $segment->match_type = SegmentMatchType::from((string) $data['match_type']);
        }

        $segment->save();

        if (array_key_exists('conditions', $data)) {
            $segment->conditions()->delete();
            $this->syncConditions($segment, $data['conditions']);
        }

        return ApiEnvelope::data((new SegmentResource($segment->refresh()->load('conditions')))->resolve($request));
    }

    public function destroy(string $uid, string $segmentUid): JsonResponse
    {
        $segment = $this->findSegment($this->findList($uid), $segmentUid);
        $segment->conditions()->delete();
        $segment->delete();

        return ApiEnvelope::data(['deleted' => true]);
    }

    private function findSegment(EmailList $list, string $segmentUid): ListSegment
    {
        /** @var ListSegment|null $segment */
        $segment = $list->segments()->where('uid', $segmentUid)->first();

        return $segment ?? $this->notFound();
    }

    /**
     * @param  list<array<string, mixed>>  $conditions
     */
    private function assertFieldsBelongToList(EmailList $list, array $conditions): ?JsonResponse
    {
        $fieldIds = $list->fields()->pluck('id')->all();

        foreach ($conditions as $index => $condition) {
            $fieldId = $condition['list_field_id'] ?? null;

            if ($fieldId !== null && ! in_array((int) $fieldId, $fieldIds, true)) {
                return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, [
                    "conditions.{$index}.list_field_id" => [__('validation.exists', ['attribute' => 'list_field_id'])],
                ]);
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $conditions
     */
    private function syncConditions(ListSegment $segment, array $conditions): void
    {
        foreach (array_values($conditions) as $index => $condition) {
            $segment->conditions()->create([
                'customer_id' => $segment->customer_id,
                'type' => (string) $condition['type'],
                'list_field_id' => isset($condition['list_field_id']) ? (int) $condition['list_field_id'] : null,
                'field_key' => isset($condition['field_key']) ? (string) $condition['field_key'] : null,
                'operator' => (string) $condition['operator'],
                'value' => isset($condition['value']) ? (string) $condition['value'] : null,
                'value2' => isset($condition['value2']) ? (string) $condition['value2'] : null,
                'sort_order' => $index,
            ]);
        }
    }
}
