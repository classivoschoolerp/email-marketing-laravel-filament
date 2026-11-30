<?php

declare(strict_types=1);

namespace App\Services\Automations\Executors;

use App\Jobs\Automations\AutomationWebhookJob;
use App\Models\AutomationNode;
use App\Models\AutomationWebhookLog;
use App\Services\Automations\ExecutionContext;
use App\Services\Automations\NodeResult;

/**
 * F-2.4.2-030 — call an external webhook (POST JSON). Creates the log row
 * (F-2.4.3-006) and hands the HTTP call to AutomationWebhookJob on
 * Queues::WEBHOOKS with retries; the journey continues immediately
 * (fire-and-forget, documented).
 */
class WebhookExecutor implements NodeExecutor
{
    public function execute(AutomationNode $node, ExecutionContext $ctx): NodeResult
    {
        $url = trim((string) $node->config('url', ''));

        if ($url === '' || ! str_starts_with($url, 'http')) {
            return NodeResult::fail(__('automations.errors.webhook_url'));
        }

        if ($ctx->dryRun) {
            return NodeResult::continue(detail: ['would_call' => $url]);
        }

        $custom = json_decode((string) $node->config('payload', ''), true);

        $payload = [
            'event' => 'automation.node',
            'automation' => ['uid' => $ctx->automation->uid, 'name' => $ctx->automation->name],
            'node' => ['uid' => $node->uid, 'label' => $node->label],
            'subscriber' => [
                'uid' => $ctx->subscriber->uid,
                'email' => $ctx->subscriber->email,
                'status' => $ctx->subscriber->status->value,
                'list_id' => $ctx->subscriber->list_id,
            ],
            'run' => ['uid' => $ctx->run->uid],
        ];

        if (is_array($custom)) {
            $payload['data'] = $custom;
        }

        $log = AutomationWebhookLog::withoutTenancy()->create([
            'customer_id' => $ctx->automation->customer_id,
            'automation_id' => $ctx->automation->id,
            'run_id' => $ctx->run->id,
            'node_id' => $node->id,
            'url' => $url,
            'payload' => $payload,
            'status' => AutomationWebhookLog::STATUS_PENDING,
        ]);

        AutomationWebhookJob::dispatch((int) $log->id);

        return NodeResult::continue(detail: ['webhook_log_id' => $log->id]);
    }
}
