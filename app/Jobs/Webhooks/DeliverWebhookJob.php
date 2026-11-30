<?php

declare(strict_types=1);

namespace App\Jobs\Webhooks;

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\PruneWebhookDeliveries;
use App\Services\Webhooks\WebhookSignature;
use App\Support\Queue\Queues;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Delivers ONE webhook_deliveries row (spec §2.14.2 F-2.14.2-003), on
 * Queues::WEBHOOKS.
 *
 * One HTTP attempt per job run — deliberately NOT Http::retry(), which would
 * burn all attempts inside a single worker slot in a few hundred
 * milliseconds. Instead a failed attempt stamps `attempts` + `next_attempt_at`
 * on the row and RELEASES the job with the exponential delay, so the retry
 * schedule is visible in the delivery log and survives a worker restart.
 *
 * A disabled webhook (F-2.14.2-005) short-circuits: the row is marked failed
 * with an explicit reason rather than silently vanishing.
 */
class DeliverWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $retryUntilTimestamp;

    public function __construct(public readonly int $deliveryId)
    {
        $this->onQueue(Queues::WEBHOOKS);
        $this->retryUntilTimestamp = Carbon::now()->addDay()->getTimestamp();
    }

    /** Releases must not count against a tries limit — the row owns the count. */
    public function retryUntil(): CarbonInterface
    {
        return Carbon::createFromTimestamp($this->retryUntilTimestamp);
    }

    public function handle(WebhookSignature $signer): void
    {
        $delivery = WebhookDelivery::withoutTenancy()->find($this->deliveryId);

        if ($delivery === null || $delivery->status !== WebhookDelivery::STATUS_PENDING) {
            return;
        }

        $webhook = Webhook::withoutTenancy()->find($delivery->webhook_id);

        if ($webhook === null) {
            $this->fail($delivery, __('webhooks.errors.missing_endpoint'));

            return;
        }

        if (! $webhook->is_active) {
            $this->fail($delivery, __('webhooks.errors.disabled'));

            return;
        }

        $attempt = (int) $delivery->attempts + 1;
        $timestamp = Carbon::now()->getTimestamp();
        $body = (string) $delivery->request_body;
        $headers = $signer->headers($body, (string) $webhook->secret, (string) $delivery->event, (string) $delivery->uid, $timestamp);

        $startedAt = microtime(true);

        try {
            $response = Http::timeout((int) config('emp-webhooks.timeout_seconds', 10))
                ->withHeaders($headers)
                ->withBody($body, 'application/json')
                ->post((string) $webhook->url);

            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            $this->record($webhook, $delivery, $response, $attempt, $headers, $duration);
        } catch (Throwable $exception) {
            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            $this->retryOrFail(
                $webhook,
                $delivery,
                $attempt,
                $headers,
                $duration,
                mb_substr($exception->getMessage(), 0, 400),
                null,
                null,
            );
        }

        $this->maybePrune();
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function record(Webhook $webhook, WebhookDelivery $delivery, Response $response, int $attempt, array $headers, int $duration): void
    {
        $limit = (int) config('emp-webhooks.response_log_bytes', 2000);

        if ($response->successful()) {
            $delivery->forceFill([
                'status' => WebhookDelivery::STATUS_SUCCESS,
                'attempts' => $attempt,
                'request_headers' => $this->loggableHeaders($headers),
                'response_status' => $response->status(),
                'response_body' => mb_substr((string) $response->body(), 0, $limit),
                'response_headers' => $this->flattenHeaders($response->headers()),
                'duration_ms' => $duration,
                'delivered_at' => Carbon::now(),
                'next_attempt_at' => null,
                'error' => null,
            ])->save();

            $webhook->forceFill([
                'consecutive_failures' => 0,
                'last_delivery_at' => Carbon::now(),
            ])->save();

            return;
        }

        $this->retryOrFail(
            $webhook,
            $delivery,
            $attempt,
            $headers,
            $duration,
            __('webhooks.errors.http_status', ['status' => $response->status()]),
            $response->status(),
            mb_substr((string) $response->body(), 0, $limit),
            $this->flattenHeaders($response->headers()),
        );
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, string>|null  $responseHeaders
     */
    private function retryOrFail(
        Webhook $webhook,
        WebhookDelivery $delivery,
        int $attempt,
        array $headers,
        int $duration,
        string $error,
        ?int $status,
        ?string $responseBody,
        ?array $responseHeaders = null,
    ): void {
        $max = max(1, (int) config('emp-webhooks.max_attempts', 5));

        $webhook->forceFill([
            'consecutive_failures' => (int) $webhook->consecutive_failures + 1,
            'last_delivery_at' => Carbon::now(),
        ])->save();

        $attributes = [
            'attempts' => $attempt,
            'request_headers' => $this->loggableHeaders($headers),
            'response_status' => $status,
            'response_body' => $responseBody,
            'response_headers' => $responseHeaders,
            'duration_ms' => $duration,
            'error' => mb_substr($error, 0, 400),
        ];

        if ($attempt >= $max) {
            $delivery->forceFill($attributes + [
                'status' => WebhookDelivery::STATUS_FAILED,
                'next_attempt_at' => null,
            ])->save();

            return;
        }

        $delay = $this->backoffSeconds($attempt);

        $delivery->forceFill($attributes + [
            'status' => WebhookDelivery::STATUS_PENDING,
            'next_attempt_at' => Carbon::now()->addSeconds($delay),
        ])->save();

        $this->release($delay);
    }

    /** Exponential backoff: base * 2^(attempt-1), capped (F-2.14.2-003). */
    public function backoffSeconds(int $attempt): int
    {
        $base = max(1, (int) config('emp-webhooks.backoff_seconds', 30));
        $cap = max($base, (int) config('emp-webhooks.max_backoff_seconds', 3600));

        return (int) min($cap, $base * (2 ** max(0, $attempt - 1)));
    }

    private function fail(WebhookDelivery $delivery, string $error): void
    {
        $delivery->forceFill([
            'status' => WebhookDelivery::STATUS_FAILED,
            'error' => mb_substr($error, 0, 400),
            'next_attempt_at' => null,
        ])->save();
    }

    /**
     * The signature header is logged (it is derived, not the secret itself)
     * so a customer can reproduce the verification by hand.
     *
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function loggableHeaders(array $headers): array
    {
        return $headers;
    }

    /**
     * @param  array<string, list<string>>  $headers
     * @return array<string, string>
     */
    private function flattenHeaders(array $headers): array
    {
        $flat = [];

        foreach ($headers as $name => $values) {
            $flat[(string) $name] = implode(', ', array_map('strval', (array) $values));
        }

        return $flat;
    }

    private function maybePrune(): void
    {
        $lottery = (int) config('emp-webhooks.prune_lottery', 200);

        if ($lottery > 0 && random_int(1, $lottery) === 1) {
            try {
                app(PruneWebhookDeliveries::class)();
            } catch (Throwable) {
                // Housekeeping must never fail a delivery.
            }
        }
    }
}
