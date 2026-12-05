<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\EnrollAutomationRequest;
use App\Services\Automations\Enroller;
use App\Support\Api\ApiEnvelope;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/automations/{uid}/enroll (F-Endpoints-to-impleme-020).
 *
 * Thin wrapper over the SAME {@see Enroller} the UI/webhook paths use, so the
 * F-2.4.2-043 re-entry rules apply unchanged: an active run always blocks, and
 * `once`/`cooldown` block per their configuration. The endpoint is therefore
 * duplicate-safe — calling it twice never produces two concurrent journeys; the
 * second call answers 200 with `enrolled: false`.
 *
 * The automation lookup is tenant-scoped (Automation uses BelongsToCustomer),
 * so another tenant's uid is an ordinary 404 envelope.
 */
final class AutomationsController extends ApiController
{
    public function enroll(EnrollAutomationRequest $request, Enroller $enroller, string $uid): JsonResponse
    {
        $automation = $this->findAutomation($uid);

        if (! $automation->isActive() || ! $automation->isPublished()) {
            return ApiEnvelope::error('automation_inactive', __('api.errors.automation_inactive'), 409);
        }

        $subscriber = $this->findSubscriberByIdentity(
            $request->validated('subscriber_uid'),
            $request->validated('email'),
            $request->validated('list_uid'),
        );

        $payload = (array) ($request->validated('payload') ?? []);

        $run = $enroller->enter($automation, $subscriber, $payload === [] ? [] : ['api' => $payload], 'api');

        if ($run === null) {
            // Re-entry rules refused (already enrolled / cooldown) — not an
            // error: the caller's intent "this subscriber is in the journey"
            // already holds.
            return ApiEnvelope::data([
                'enrolled' => false,
                'reason' => 'reentry_blocked',
                'automation_uid' => $automation->uid,
                'subscriber_uid' => $subscriber->uid,
                'run_uid' => null,
            ]);
        }

        return ApiEnvelope::data([
            'enrolled' => true,
            'reason' => null,
            'automation_uid' => $automation->uid,
            'subscriber_uid' => $subscriber->uid,
            'run_uid' => $run->uid,
        ], status: 201);
    }
}
