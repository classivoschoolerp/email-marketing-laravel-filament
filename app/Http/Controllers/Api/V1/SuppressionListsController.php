<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\AddSuppressionEmailsRequest;
use App\Http\Requests\Api\V1\StoreSuppressionListRequest;
use App\Http\Resources\Api\V1\SuppressionListResource;
use App\Models\SuppressionList;
use App\Services\Suppression\SuppressionListEmails;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\ApiQuery;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/suppression-lists (F-Endpoints-to-impleme-019): list + create, plus
 * adding emails through the same SuppressionListEmails service as the panel
 * (validation, dedupe, maintained counter).
 */
final class SuppressionListsController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = SuppressionList::query();
        ApiQuery::applyFilters($query, $request, ['name']);
        ApiQuery::applySort($query, $request, ['name', 'created_at'], '-created_at');

        $paginator = ApiQuery::paginate($query, $request);

        return ApiEnvelope::paginated(
            $paginator,
            SuppressionListResource::collection($paginator->items())->resolve($request),
        );
    }

    public function store(StoreSuppressionListRequest $request): JsonResponse
    {
        $data = $request->validated();

        $list = new SuppressionList;
        $list->customer_id = app(CurrentCustomer::class)->id();
        $list->name = $data['name'];
        $list->description = $data['description'] ?? null;
        $list->save();

        return ApiEnvelope::data(
            (new SuppressionListResource($list->refresh()))->resolve($request),
            status: 201,
        );
    }

    public function addEmails(AddSuppressionEmailsRequest $request, SuppressionListEmails $service, string $uid): JsonResponse
    {
        /** @var SuppressionList|null $list */
        $list = SuppressionList::query()->where('uid', $uid)->first();

        if ($list === null) {
            $this->notFound();
        }

        $input = $request->validated('emails');
        $emails = is_array($input)
            ? array_map(static fn ($email): string => (string) $email, $input)
            : $service->parse((string) $input);

        $added = $service->addMany($list, $emails);

        return ApiEnvelope::data([
            'uid' => $list->uid,
            'added' => $added,
            'emails_count' => (int) $list->refresh()->emails_count,
        ]);
    }
}
