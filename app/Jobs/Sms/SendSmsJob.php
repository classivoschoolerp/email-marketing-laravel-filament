<?php

declare(strict_types=1);

namespace App\Jobs\Sms;

use App\Models\SmsLog;
use App\Sending\RetryPolicy;
use App\Services\Sms\SmsSender;
use App\Support\Queue\Queues;
use Carbon\CarbonInterface;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Delivers ONE accepted SMS (spec §2.10) on Queues::TRANSACTIONAL — SMS is
 * latency-sensitive in exactly the same way transactional email is (one-time
 * codes, delivery alerts), and docs/ARCHITECTURE.md rule 5 forbids sending inline.
 *
 * Idempotency is the log row's status: only a `queued` row is delivered, and
 * the row exists before the job is dispatched, so a redelivery finds a
 * terminal row and returns. Transient gateway failures are released with the
 * §3.25.3 exponential backoff, reusing the same RetryPolicy as email so
 * operators tune one setting.
 */
class SendSmsJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $retryUntilTimestamp;

    public function __construct(public readonly int $logId)
    {
        $this->onQueue(Queues::TRANSACTIONAL);
        $this->retryUntilTimestamp = Carbon::now()->addDay()->getTimestamp();
    }

    public function retryUntil(): CarbonInterface
    {
        return Carbon::createFromTimestamp($this->retryUntilTimestamp);
    }

    public function handle(SmsSender $sender): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $log = SmsLog::withoutTenancy()->find($this->logId);

        if ($log === null || $log->status !== SmsLog::STATUS_QUEUED) {
            return;
        }

        $attempt = (int) $this->attempts();
        $outcome = $sender->deliver($log);

        if (! $outcome['sent'] && $outcome['transient']) {
            $policy = RetryPolicy::fromSettings();

            if ($attempt >= $policy->maxAttempts) {
                $sender->refund($log);
                $sender->markFailed($log, (string) $outcome['error']);

                return;
            }

            $this->release($policy->delayForAttempt($attempt));
        }
    }

    public function failed(?Throwable $exception): void
    {
        $log = SmsLog::withoutTenancy()->find($this->logId);

        if ($log !== null && $log->status === SmsLog::STATUS_QUEUED) {
            app(SmsSender::class)->refund($log);
            app(SmsSender::class)->markFailed($log, mb_substr((string) $exception?->getMessage(), 0, 500));
        }
    }
}
