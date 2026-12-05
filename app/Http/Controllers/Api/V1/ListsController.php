<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\OptInType;
use App\Http\Requests\Api\V1\StoreListRequest;
use App\Http\Requests\Api\V1\UpdateListRequest;
use App\Http\Resources\Api\V1\ListResource;
use App\Models\EmailList;
use App\Services\Quota\QuotaService;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\ApiQuery;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/lists — CRUD + detail counters (F-Endpoints-to-impleme-001/002).
 * Writes go straight to the EmailList model (there is no list service — the
 * panel does the same); the max_lists quota is enforced like the panel policy.
 */
final class ListsController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = EmailList::query();
        ApiQuery::applyFilters($query, $request, ['status', 'name', 'opt_in', 'opt_out']);
        ApiQuery::applySort($query, $request, ['name', 'created_at', 'updated_at'], '-created_at');

        $paginator = ApiQuery::paginate($query, $request);

        return ApiEnvelope::paginated(
            $paginator,
            ListResource::collection($paginator->items())->resolve($request),
        );
    }

    public function store(StoreListRequest $request, QuotaService $quota): JsonResponse
    {
        $customer = app(CurrentCustomer::class)->get();

        $usage = EmailList::query()->count();

        if ($customer !== null && ! $quota->withinLimit($customer, 'max_lists', $usage)) {
            return ApiEnvelope::error('quota_exceeded', __('api.errors.quota_exceeded'), 403);
        }

        $data = $request->validated();
        $data['opt_in'] = OptInType::tryFrom((string) ($data['opt_in'] ?? '')) ?? OptInType::Single;
        $data['opt_out'] = OptInType::tryFrom((string) ($data['opt_out'] ?? '')) ?? OptInType::Single;

        $list = new EmailList($data);
        $list->customer_id = $customer?->id;
        $list->save();

        return ApiEnvelope::data((new ListResource($list, withCounters: true))->resolve($request), status: 201);
    }

    public function show(Request $request, string $uid): JsonResponse
    {
        $list = $this->findList($uid);

        return ApiEnvelope::data((new ListResource($list, withCounters: true))->resolve($request));
    }

    public function update(UpdateListRequest $request, string $uid): JsonResponse
    {
        $list = $this->findList($uid);

        $data = $request->validated();

        if (array_key_exists('opt_in', $data)) {
            $data['opt_in'] = OptInType::tryFrom((string) $data['opt_in']) ?? $list->opt_in;
        }

        if (array_key_exists('opt_out', $data)) {
            $data['opt_out'] = OptInType::tryFrom((string) $data['opt_out']) ?? $list->opt_out;
        }

        $list->fill($data);
        $list->save();

        return ApiEnvelope::data((new ListResource($list->refresh(), withCounters: true))->resolve($request));
    }

    public function destroy(string $uid): JsonResponse
    {
        $list = $this->findList($uid);
        $list->delete();

        return ApiEnvelope::data(['deleted' => true]);
    }
}
