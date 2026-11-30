<?php

declare(strict_types=1);

namespace App\Jobs\Automations;

use App\Models\AutomationRunLog;
use App\Models\AutomationWebhookLog;
use App\Support\Queue\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * F-2.4.2-030 — POSTs the webhook payload as JSON with HTTP-level retries
 * (Http::retry, attempts/backoff from emp-automations config) and records
 * the outcome on the automation_webhook_logs row (F-2.4.3-006). Runs on
 * Queues::WEBHOOKS — the journey itself has already moved on.
 */
class AutomationWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly int $logId)
    {
        $this->onQueue(Queues::WEBHOOKS);
    }

    public function handle(): void
    {
        $log = AutomationWebhookLog::withoutTenancy()->find($this->logId);

        if ($log === null || $log->status !== AutomationWebhookLog::STATUS_PENDING) {
            return;
        }

        $attempts = max(1, (int) config('emp-automations.webhook_attempts', 3));
        $timeout = max(1, (int) config('emp-automations.webhook_timeout_seconds', 10));
        $retryMs = max(0, (int) config('emp-automations.webhook_retry_ms', 500));
        $tried = 0;

        try {
            $response = Http::timeout($timeout)
                ->retry($attempts, $retryMs, function (): bool {
                    return true; // retry on any exception / error response
                }, throw: false)
                ->withHeaders(['User-Agent' => 'EMP-Automation-Webhook/1.0'])
                ->post($log->url, (array) $log->payload);

            $tried = $attempts; // Http::retry exhausts internally on failure
            $this->record($log, $response, $tried);
        } catch (Throwable $exception) {
            $this->recordFailure($log, $attempts, mb_substr($exception->getMessage(), 0, 400));
        }
    }

    private function record(AutomationWebhookLog $log, Response $response, int $attempts): void
    {
        if ($response->successful()) {
            $log->forceFill([
                'status' => AutomationWebhookLog::STATUS_SUCCESS,
                'status_code' => $response->status(),
                'response' => mb_substr((string) $response->body(), 0, 1000),
                'attempts' => $attempts,
            ])->save();

            return;
        }

        $log->forceFill(['status_code' => $response->status()])->save();
        $this->recordFailure($log, $attempts, __('automations.errors.webhook_http', ['status' => $response->status()]));
    }

    private function recordFailure(AutomationWebhookLog $log, int $attempts, string $error): void
    {
        $log->forceFill([
            'status' => AutomationWebhookLog::STATUS_FAILED,
            'attempts' => $attempts,
            'error' => mb_substr($error, 0, 400),
        ])->save();

        // Surface on the run's error trail too (F-2.4.3-006).
        if ($log->run_id !== null) {
            AutomationRunLog::query()->create([
                'automation_id' => $log->automation_id,
                'run_id' => $log->run_id,
                'node_id' => $log->node_id,
                'action' => AutomationRunLog::ACTION_ERROR,
                'detail' => ['error' => $error, 'webhook_log_id' => $log->id],
                'created_at' => Carbon::now(),
            ]);
        }
    }
}
