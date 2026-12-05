<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\SubscriberStatus;
use App\Http\Requests\Api\V1\BulkSubscribersRequest;
use App\Http\Requests\Api\V1\StoreSubscriberRequest;
use App\Http\Requests\Api\V1\UnsubscribeByEmailRequest;
use App\Http\Requests\Api\V1\UpdateSubscriberRequest;
use App\Http\Resources\Api\V1\SubscriberResource;
use App\Jobs\Api\ProcessSubscriberBulkChunk;
use App\Models\EmailList;
use App\Models\Subscriber;
use App\Services\Api\ApiSubscriberWriter;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\ApiQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/lists/{uid}/subscribers (F-Endpoints-to-impleme-003..007).
 * Creation funnels through ApiSubscriberWriter (blacklist guard, RealTimeGate,
 * duplicate strategy, typed field validation); status changes go through the
 * Subscriber model so the WP-06/07 lifecycle cascades fire.
 */
final class SubscribersController extends ApiController
{
    public function index(Request $request, string $uid): JsonResponse
    {
        $list = $this->findList($uid);

        $query = $list->subscribers()->getQuery();
        ApiQuery::applyFilters($query, $request, ['status', 'source', 'email']);
        ApiQuery::applySort($query, $request, ['email', 'created_at', 'subscribed_at', 'status'], '-created_at');

        $paginator = ApiQuery::paginate($query, $request);

        return ApiEnvelope::paginated(
            $paginator,
            SubscriberResource::collection($paginator->items())->resolve($request),
        );
    }

    public function store(StoreSubscriberRequest $request, ApiSubscriberWriter $writer, string $uid): JsonResponse
    {
        $list = $this->findList($uid);

        $outcome = $writer->write(
            $list,
            $request->validated(),
            $request->validated('on_duplicate') === 'update' ? 'update' : 'error',
        );

        return $this->writeResponse($request, $outcome);
    }

    public function bulk(BulkSubscribersRequest $request, ApiSubscriberWriter $writer, string $uid): JsonResponse
    {
        $list = $this->findList($uid);

        /** @var list<array<string, mixed>> $subscribers */
        $subscribers = $request->validated('subscribers');
        $onDuplicate = $request->validated('on_duplicate') === 'skip' ? 'skip' : 'update';

        $threshold = (int) config('emp-api.bulk_sync_threshold', 500);

        if (count($subscribers) > $threshold) {
            $chunkSize = max(1, (int) config('emp-api.bulk_chunk_size', 250));

            foreach (array_chunk($subscribers, $chunkSize) as $chunk) {
                ProcessSubscriberBulkChunk::dispatch($list->id, $chunk, $onDuplicate);
            }

            return ApiEnvelope::data([
                'queued' => true,
                'total' => count($subscribers),
            ], status: 202);
        }

        $summary = [
            ApiSubscriberWriter::RESULT_CREATED => 0,
            ApiSubscriberWriter::RESULT_UPDATED => 0,
            ApiSubscriberWriter::RESULT_SKIPPED => 0,
            'failed' => 0,
        ];
        $items = [];

        foreach ($subscribers as $payload) {
            $outcome = $writer->write($list, $payload, $onDuplicate);
            $result = $outcome['result'];

            if (isset($summary[$result])) {
                $summary[$result]++;
            } else {
                $summary['failed']++;
            }

            $items[] = [
                'email' => strtolower(trim((string) ($payload['email'] ?? ''))),
                'result' => $result,
                'errors' => $outcome['errors'] === [] ? null : $outcome['errors'],
            ];
        }

        return ApiEnvelope::data([
            'queued' => false,
            'total' => count($subscribers),
            'summary' => $summary,
            'items' => $items,
        ]);
    }

    public function show(Request $request, string $uid, string $subscriberUid): JsonResponse
    {
        $subscriber = $this->findSubscriber($this->findList($uid), $subscriberUid);

        return ApiEnvelope::data((new SubscriberResource($subscriber))->resolve($request));
    }

    public function update(UpdateSubscriberRequest $request, ApiSubscriberWriter $writer, string $uid, string $subscriberUid): JsonResponse
    {
        $list = $this->findList($uid);
        $subscriber = $this->findSubscriber($list, $subscriberUid);

        $payload = $request->validated();
        $payload['email'] = strtolower(trim((string) ($payload['email'] ?? $subscriber->email)));

        if ($payload['email'] !== $subscriber->email) {
            $duplicate = Subscriber::withoutTenancy()
                ->where('list_id', $list->id)
                ->where('email', $payload['email'])
                ->whereKeyNot($subscriber->id)
                ->exists();

            if ($duplicate) {
                return ApiEnvelope::error('duplicate_subscriber', __('api.errors.duplicate_subscriber'), 409);
            }

            $subscriber->email = $payload['email'];
        }

        if (array_key_exists('status', $payload) && $payload['status'] !== null) {
            $subscriber->status = SubscriberStatus::from((string) $payload['status']);
        }

        if (array_key_exists('ip', $payload)) {
            $subscriber->ip = $payload['ip'] === null ? null : (string) $payload['ip'];
        }

        $subscriber->save(); // Through the model — lifecycle cascades fire.

        if (isset($payload['fields']) && is_array($payload['fields'])) {
            $outcome = $writer->write($list, [
                'email' => $subscriber->email,
                'fields' => $payload['fields'],
            ], 'update');

            if ($outcome['result'] === ApiSubscriberWriter::RESULT_INVALID) {
                return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, $outcome['errors']);
            }
        }

        return ApiEnvelope::data((new SubscriberResource($subscriber->refresh()))->resolve($request));
    }

    public function destroy(string $uid, string $subscriberUid): JsonResponse
    {
        $subscriber = $this->findSubscriber($this->findList($uid), $subscriberUid);
        $subscriber->delete();

        return ApiEnvelope::data(['deleted' => true]);
    }

    public function searchByEmail(Request $request, string $uid): JsonResponse
    {
        $list = $this->findList($uid);
        $email = strtolower(trim((string) $request->query('email', '')));

        if ($email === '') {
            return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, [
                'email' => [__('validation.required', ['attribute' => 'email'])],
            ]);
        }

        $subscriber = $list->subscribers()->where('email', $email)->first();

        if ($subscriber === null) {
            $this->notFound();
        }

        return ApiEnvelope::data((new SubscriberResource($subscriber))->resolve($request));
    }

    public function unsubscribe(Request $request, string $uid, string $subscriberUid): JsonResponse
    {
        $subscriber = $this->findSubscriber($this->findList($uid), $subscriberUid);

        if ($subscriber->status !== SubscriberStatus::Unsubscribed) {
            $subscriber->status = SubscriberStatus::Unsubscribed; // Through the model.
            $subscriber->save();
        }

        return ApiEnvelope::data((new SubscriberResource($subscriber->refresh()))->resolve($request));
    }

    public function unsubscribeByEmailFromAllLists(UnsubscribeByEmailRequest $request): JsonResponse
    {
        $email = strtolower(trim($request->validated('email')));

        $subscribers = Subscriber::query() // Tenant-scoped — current customer only.
            ->where('email', $email)
            ->where('status', '!=', SubscriberStatus::Unsubscribed->value)
            ->get();

        foreach ($subscribers as $subscriber) {
            $subscriber->status = SubscriberStatus::Unsubscribed; // Through the model.
            $subscriber->save();
        }

        return ApiEnvelope::data([
            'email' => $email,
            'unsubscribed' => $subscribers->count(),
        ]);
    }

    /**
     * @param  array{result: string, subscriber: Subscriber|null, errors: array<string, list<string>>}  $outcome
     */
    private function writeResponse(Request $request, array $outcome): JsonResponse
    {
        return match ($outcome['result']) {
            ApiSubscriberWriter::RESULT_CREATED => ApiEnvelope::data(
                (new SubscriberResource($outcome['subscriber']))->resolve($request),
                status: 201,
            ),
            ApiSubscriberWriter::RESULT_UPDATED,
            ApiSubscriberWriter::RESULT_SKIPPED => ApiEnvelope::data(
                (new SubscriberResource($outcome['subscriber']))->resolve($request),
            ),
            ApiSubscriberWriter::RESULT_DUPLICATE => ApiEnvelope::error(
                'duplicate_subscriber',
                __('api.errors.duplicate_subscriber'),
                409,
            ),
            ApiSubscriberWriter::RESULT_BLACKLISTED => ApiEnvelope::error(
                'email_blacklisted',
                __('api.errors.email_blacklisted'),
                422,
                $outcome['errors'],
            ),
            ApiSubscriberWriter::RESULT_REJECTED => ApiEnvelope::error(
                'email_rejected',
                __('api.errors.email_rejected'),
                422,
                $outcome['errors'],
            ),
            default => ApiEnvelope::error(
                'validation_failed',
                __('api.errors.validation'),
                422,
                $outcome['errors'],
            ),
        };
    }

    private function findSubscriber(EmailList $list, string $subscriberUid): Subscriber
    {
        /** @var Subscriber|null $subscriber */
        $subscriber = $list->subscribers()->where('uid', $subscriberUid)->first();

        return $subscriber ?? $this->notFound();
    }
}
