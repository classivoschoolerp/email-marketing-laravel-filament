<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreEventRequest;
use App\Jobs\Automations\ProcessAutomationEventJob;
use App\Services\Automations\AutomationEvents;
use App\Support\Api\ApiEnvelope;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/events (F-Endpoints-to-impleme-021) — custom event ingestion
 * feeding automation triggers.
 *
 * Reuses the existing inbound-event seam verbatim:
 * {@see AutomationEvents::normalizeInbound()} then
 * {@see ProcessAutomationEventJob}, which enrolls automations whose trigger the
 * event feeds and wakes runs parked on it.
 *
 * D-92 is the whole point of routing through normalizeInbound(): only
 * `form_submitted` and `survey_completed` survive as CANONICAL inbound names.
 * Every other caller-supplied name — including a forged `subscribed` or
 * `unsubscribed` — comes out namespaced as `custom:<name>`, which no lifecycle
 * trigger listens on. The response echoes the name that was actually raised so
 * an integration can see the namespacing rather than guess at it.
 */
final class EventsController extends ApiController
{
    public function store(StoreEventRequest $request): JsonResponse
    {
        $subscriber = $this->findSubscriberByIdentity(
            $request->validated('subscriber_uid'),
            $request->validated('email'),
            $request->validated('list_uid'),
        );

        $raised = AutomationEvents::normalizeInbound((string) $request->validated('event'));
        $properties = (array) ($request->validated('properties') ?? []);

        ProcessAutomationEventJob::dispatch(
            (int) $subscriber->customer_id,
            $raised,
            (int) $subscriber->id,
            ['payload' => $properties],
        );

        return ApiEnvelope::data([
            'event' => $raised,
            'canonical' => in_array($raised, AutomationEvents::INBOUND_ALLOWED, true),
            'subscriber_uid' => $subscriber->uid,
            'queued' => true,
        ], status: 202);
    }
}
