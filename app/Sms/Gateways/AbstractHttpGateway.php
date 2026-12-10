<?php

declare(strict_types=1);

namespace App\Sms\Gateways;

use App\Models\SmsGatewayConfig;
use App\Sms\SmsGateway;
use App\Sms\SmsResult;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Shared plumbing for HTTP-based SMS gateways (spec §2.10 F-2.10-002).
 *
 * Mirrors App\Sending\Drivers\AbstractApiDriver: one place decides the
 * timeout, converts transport exceptions into transient failures and
 * classifies HTTP status codes. Vendors only implement the request shape and
 * the response parsing.
 *
 * Classification rule, applied uniformly: 408/429 and every 5xx are
 * TRANSIENT (the gateway may accept the same message later); every other
 * 4xx is PERMANENT (bad credentials, invalid number, disabled account) —
 * retrying those just burns credits and rate limit.
 */
abstract class AbstractHttpGateway implements SmsGateway
{
    public function validateConfig(SmsGatewayConfig $gateway): array
    {
        $errors = [];

        foreach ($this->formSchema() as $field) {
            if (! ($field['required'] ?? false)) {
                continue;
            }

            $name = (string) $field['name'];
            $value = str_starts_with($name, 'config.')
                ? $gateway->setting(substr($name, 7))
                : $gateway->getAttribute($name);

            if ($value === null || (is_string($value) && trim($value) === '')) {
                $errors[$name] = __('sms.errors.field_required', ['field' => __((string) $field['label'])]);
            }
        }

        return $errors;
    }

    public function parseWebhook(array $payload): array
    {
        return [];
    }

    protected function client(SmsGatewayConfig $gateway): PendingRequest
    {
        return Http::timeout((int) config('emp-sms.timeout_seconds', 15))
            ->acceptJson();
    }

    /**
     * Wrap a request so transport failures never escape as exceptions.
     *
     * @param  callable(): Response  $request
     * @param  callable(Response): SmsResult  $onResponse
     */
    protected function attempt(callable $request, callable $onResponse): SmsResult
    {
        try {
            $response = $request();
        } catch (Throwable $exception) {
            return SmsResult::transientFailure(mb_substr($exception->getMessage(), 0, 400));
        }

        return $onResponse($response);
    }

    protected function failureFor(Response $response, ?string $message = null): SmsResult
    {
        $error = mb_substr($message ?? (string) $response->body(), 0, 400);
        $status = $response->status();

        return in_array($status, [408, 429], true) || $status >= 500
            ? SmsResult::transientFailure($error === '' ? 'HTTP '.$status : $error)
            : SmsResult::permanentFailure($error === '' ? 'HTTP '.$status : $error);
    }
}
