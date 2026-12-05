<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\CampaignType;
use App\Http\Requests\Api\V1\StoreCampaignRequest;
use App\Http\Requests\Api\V1\UpdateCampaignRequest;
use App\Http\Resources\Api\V1\CampaignResource;
use App\Models\Campaign;
use App\Models\CampaignBounceLog;
use App\Models\CampaignComplaintLog;
use App\Models\CampaignDeliveryLog;
use App\Models\CampaignTrackClick;
use App\Models\CampaignTrackOpen;
use App\Models\CampaignTrackUnsubscribe;
use App\Models\EmailTemplate;
use App\Services\Campaigns\CampaignQuota;
use App\Services\Campaigns\CampaignStatusMachine;
use App\Enums\CampaignStatus;
use App\Support\Api\ApiEnvelope;
use App\Support\Api\ApiQuery;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/campaigns (F-Endpoints-to-impleme-010..013). Creation makes a DRAFT
 * through the same CampaignQuota gates as the wizard; pause/unpause goes
 * through CampaignStatusMachine (D-57); stats/log endpoints count straight
 * from the delivery/track/bounce tables so WP-19 stays decoupled from the
 * WP-17 report services.
 */
final class CampaignsController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Campaign::query();
        ApiQuery::applyFilters($query, $request, ['status', 'type', 'name']);
        ApiQuery::applySort($query, $request, ['name', 'created_at', 'send_at', 'status'], '-created_at');

        $paginator = ApiQuery::paginate($query, $request);

        return ApiEnvelope::paginated(
            $paginator,
            CampaignResource::collection($paginator->items())->resolve($request),
        );
    }

    public function store(StoreCampaignRequest $request, CampaignQuota $quota): JsonResponse
    {
        $customer = app(CurrentCustomer::class)->get();
        $data = $request->validated();
        $type = CampaignType::tryFrom((string) ($data['type'] ?? '')) ?? CampaignType::Regular;

        if ($customer !== null) {
            $this->guarded(fn () => $quota->assertCanCreate($customer));
            $this->guarded(fn () => $quota->assertTypeAllowed($customer, $type));
        }

        $list = $this->findList((string) $data['list_uid']);
        $segment = isset($data['segment_uid'])
            ? $list->segments()->where('uid', (string) $data['segment_uid'])->first()
            : null;

        if (isset($data['segment_uid']) && $segment === null) {
            return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, [
                'segment_uid' => [__('validation.exists', ['attribute' => 'segment_uid'])],
            ]);
        }

        $template = null;

        if (isset($data['template_uid'])) {
            $template = EmailTemplate::query()->where('uid', (string) $data['template_uid'])->first();

            if ($template === null) {
                return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, [
                    'template_uid' => [__('validation.exists', ['attribute' => 'template_uid'])],
                ]);
            }
        }

        $campaign = new Campaign;
        $campaign->customer_id = $list->customer_id;
        $campaign->name = $data['name'];
        $campaign->type = $type;
        $campaign->status = CampaignStatus::Draft;
        $campaign->email_list_id = $list->id;
        $campaign->list_segment_id = $segment?->id;
        $campaign->template_id = $template?->id;
        $campaign->subject = $data['subject'];
        $campaign->preheader = $data['preheader'] ?? null;
        $campaign->from_name = $data['from_name'];
        $campaign->from_email = $data['from_email'];
        $campaign->reply_to = $data['reply_to'] ?? null;
        $campaign->content_html = $data['content_html'] ?? $template?->content_html;
        $campaign->plain_text = $data['plain_text'] ?? null;
        $campaign->send_at = $data['send_at'] ?? null;
        $campaign->timezone = $data['timezone'] ?? 'UTC';
        $campaign->save();

        return ApiEnvelope::data(
            (new CampaignResource($campaign->refresh(), withContent: true))->resolve($request),
            status: 201,
        );
    }

    public function show(Request $request, string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        return ApiEnvelope::data((new CampaignResource($campaign, withContent: true))->resolve($request));
    }

    public function update(UpdateCampaignRequest $request, string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        if (! $campaign->isEditable()) {
            return ApiEnvelope::error('campaign_not_editable', __('api.errors.campaign_not_editable'), 422);
        }

        $data = $request->validated();

        if (array_key_exists('list_uid', $data)) {
            $list = $this->findList((string) $data['list_uid']);
            $campaign->email_list_id = $list->id;
        }

        if (array_key_exists('segment_uid', $data)) {
            if ($data['segment_uid'] === null) {
                $campaign->list_segment_id = null;
            } else {
                $segment = $campaign->list?->segments()->where('uid', (string) $data['segment_uid'])->first();

                if ($segment === null) {
                    return ApiEnvelope::error('validation_failed', __('api.errors.validation'), 422, [
                        'segment_uid' => [__('validation.exists', ['attribute' => 'segment_uid'])],
                    ]);
                }

                $campaign->list_segment_id = $segment->id;
            }
        }

        foreach (['name', 'subject', 'preheader', 'from_name', 'from_email', 'reply_to', 'content_html', 'plain_text', 'send_at', 'timezone'] as $column) {
            if (array_key_exists($column, $data)) {
                $campaign->{$column} = $data[$column];
            }
        }

        $campaign->save();

        return ApiEnvelope::data((new CampaignResource($campaign->refresh(), withContent: true))->resolve($request));
    }

    public function destroy(string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        if ($campaign->status === CampaignStatus::Sending) {
            return ApiEnvelope::error('campaign_not_editable', __('api.errors.campaign_not_editable'), 422);
        }

        $campaign->delete();

        return ApiEnvelope::data(['deleted' => true]);
    }

    public function pauseUnpause(Request $request, CampaignStatusMachine $machine, string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        if ($machine->canPause($campaign)) {
            $this->guarded(fn () => $machine->transition($campaign, CampaignStatus::Paused));
        } elseif ($machine->canResume($campaign)) {
            $this->guarded(fn () => $machine->resume($campaign));
        } else {
            return ApiEnvelope::error(
                'invalid_transition',
                __('api.errors.invalid_transition', [
                    'from' => $campaign->status->value,
                    'to' => CampaignStatus::Paused->value,
                ]),
                422,
            );
        }

        return ApiEnvelope::data([
            'uid' => $campaign->uid,
            'status' => $campaign->refresh()->status->value,
        ]);
    }

    public function stats(string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        $deliveryByStatus = CampaignDeliveryLog::query()
            ->where('campaign_id', $campaign->id)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $opens = CampaignTrackOpen::query()->where('campaign_uid', $campaign->uid);
        $clicks = CampaignTrackClick::query()->where('campaign_uid', $campaign->uid);

        $bouncesByType = CampaignBounceLog::query()
            ->where('campaign_id', $campaign->id)
            ->selectRaw('bounce_type, COUNT(*) as aggregate')
            ->groupBy('bounce_type')
            ->pluck('aggregate', 'bounce_type');

        return ApiEnvelope::data([
            'uid' => $campaign->uid,
            'status' => $campaign->status->value,
            'recipients' => (int) $campaign->delivery_total,
            'delivery' => [
                'sent' => (int) ($deliveryByStatus[CampaignDeliveryLog::STATUS_SENT] ?? 0),
                'failed' => (int) ($deliveryByStatus[CampaignDeliveryLog::STATUS_FAILED] ?? 0)
                    + (int) ($deliveryByStatus[CampaignDeliveryLog::STATUS_RETRYING] ?? 0),
                'skipped' => (int) ($deliveryByStatus[CampaignDeliveryLog::STATUS_SKIPPED] ?? 0),
            ],
            'opens' => [
                'total' => (clone $opens)->count(),
                'unique' => (clone $opens)->distinct()->count('subscriber_uid'),
            ],
            'clicks' => [
                'total' => (clone $clicks)->count(),
                'unique' => (clone $clicks)->distinct()->count('subscriber_uid'),
            ],
            'unsubscribes' => CampaignTrackUnsubscribe::query()
                ->where('campaign_uid', $campaign->uid)
                ->distinct()
                ->count('subscriber_uid'),
            'bounces' => [
                'total' => (int) $bouncesByType->sum(),
                'hard' => (int) ($bouncesByType['hard'] ?? 0),
                'soft' => (int) ($bouncesByType['soft'] ?? 0),
                'internal' => (int) ($bouncesByType['internal'] ?? 0),
            ],
            'complaints' => CampaignComplaintLog::query()->where('campaign_id', $campaign->id)->count(),
        ]);
    }

    public function bounces(Request $request, string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        $paginator = ApiQuery::paginate(
            CampaignBounceLog::query()->where('campaign_id', $campaign->id)->orderByDesc('created_at'),
            $request,
        );

        return ApiEnvelope::paginated($paginator, collect($paginator->items())->map(static fn (CampaignBounceLog $log): array => [
            'email' => $log->email,
            'bounce_type' => $log->bounce_type?->value,
            'message' => $log->message,
            'created_at' => $log->created_at?->toIso8601String(),
        ])->all());
    }

    public function opens(Request $request, string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        $paginator = ApiQuery::paginate(
            CampaignTrackOpen::query()->where('campaign_uid', $campaign->uid)->orderByDesc('created_at'),
            $request,
        );

        return ApiEnvelope::paginated($paginator, collect($paginator->items())->map(static fn (CampaignTrackOpen $row): array => [
            'subscriber_uid' => $row->subscriber_uid,
            'ip' => $row->ip,
            'user_agent' => $row->user_agent,
            'device' => $row->device,
            'country' => $row->country,
            'created_at' => $row->created_at?->toIso8601String(),
        ])->all());
    }

    public function clicks(Request $request, string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        $paginator = ApiQuery::paginate(
            CampaignTrackClick::query()->with('url')->where('campaign_uid', $campaign->uid)->orderByDesc('created_at'),
            $request,
        );

        return ApiEnvelope::paginated($paginator, collect($paginator->items())->map(static fn (CampaignTrackClick $row): array => [
            'subscriber_uid' => $row->subscriber_uid,
            'url' => $row->url?->url,
            'ip' => $row->ip,
            'user_agent' => $row->user_agent,
            'created_at' => $row->created_at?->toIso8601String(),
        ])->all());
    }

    public function unsubscribes(Request $request, string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        $paginator = ApiQuery::paginate(
            CampaignTrackUnsubscribe::query()->where('campaign_uid', $campaign->uid)->orderByDesc('created_at'),
            $request,
        );

        return ApiEnvelope::paginated($paginator, collect($paginator->items())->map(static fn (CampaignTrackUnsubscribe $row): array => [
            'subscriber_uid' => $row->subscriber_uid,
            'ip' => $row->ip,
            'created_at' => $row->created_at?->toIso8601String(),
        ])->all());
    }

    public function deliveryLogs(Request $request, string $uid): JsonResponse
    {
        $campaign = $this->findCampaign($uid);

        $paginator = ApiQuery::paginate(
            CampaignDeliveryLog::query()
                ->with('subscriber')
                ->where('campaign_id', $campaign->id)
                ->orderByDesc('created_at'),
            $request,
        );

        return ApiEnvelope::paginated($paginator, collect($paginator->items())->map(static fn (CampaignDeliveryLog $log): array => [
            'subscriber_uid' => $log->subscriber?->uid,
            'email' => $log->subscriber?->email,
            'status' => $log->status,
            'message_id' => $log->message_id,
            'response' => $log->response,
            'retries' => (int) $log->retries,
            'created_at' => $log->created_at?->toIso8601String(),
        ])->all());
    }
}
