<?php

declare(strict_types=1);

namespace App\Services\Automations\Executors;

use App\Jobs\Automations\AutomationSmsJob;
use App\Models\AutomationNode;
use App\Services\Automations\ExecutionContext;
use App\Services\Automations\NodeResult;

/**
 * §2.10 F-2.10-012 — the multichannel journey node: send an SMS from inside
 * an automation ("email → wait → SMS if unopened").
 *
 * Shaped exactly like SendEmailExecutor: the heavy lifting (phone lookup,
 * opt-out check, credits, gateway call) happens in AutomationSmsJob on
 * Queues::AUTOMATION with an idempotency key, and the journey continues
 * immediately — the SMS is fire-and-forget relative to the flow, so a
 * gateway outage can never wedge a run.
 *
 * Dry runs (the simulator) must have no side effects, so they report what
 * WOULD be sent and queue nothing.
 */
class SmsExecutor implements NodeExecutor
{
    public function execute(AutomationNode $node, ExecutionContext $ctx): NodeResult
    {
        $body = trim((string) $node->config('body', ''));

        if ($body === '') {
            return NodeResult::fail(__('automations.errors.sms_body'));
        }

        if ($ctx->dryRun) {
            return NodeResult::continue(detail: [
                'would_send_sms' => true,
                'body' => $body,
            ]);
        }

        AutomationSmsJob::dispatch((int) $ctx->run->id, (int) $node->id);

        return NodeResult::continue(detail: ['queued' => true]);
    }
}
