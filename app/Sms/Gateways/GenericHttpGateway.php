<?php

declare(strict_types=1);

namespace App\Sms\Gateways;

use App\Models\SmsGatewayConfig;
use App\Sms\SmsMessage;
use App\Sms\SmsResult;

/**
 * Generic HTTP gateway (spec §2.10 F-2.10-002 "generic HTTP") — the escape
 * hatch for any vendor without a dedicated adapter, configured entirely from
 * the panel.
 *
 * The operator supplies a URL and a request template. Placeholders are
 * substituted in the URL, the body and every header value:
 *
 *   {to} {from} {text} {reference} {callback}
 *
 * `{text}` is URL-encoded in the URL/query and raw in JSON/form bodies, so
 * the same template works for both styles. Method (GET/POST), encoding
 * (json/form/query), auth (none/basic/bearer/header) and the success rule
 * (HTTP status alone, or a JSON path that must equal a value) are all
 * configuration, so no code change is needed for a new vendor.
 *
 * The message id is read from `config.message_id_path` when the vendor
 * returns one; when it does not, the send still succeeds and delivery
 * reports simply cannot be correlated — stated, not hidden.
 */
final class GenericHttpGateway extends AbstractHttpGateway
{
    public const KEY = 'generic_http';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('sms.gateway.generic_http');
    }

    public function send(SmsMessage $message, SmsGatewayConfig $gateway): SmsResult
    {
        $url = trim((string) $gateway->setting('url', ''));

        if ($url === '') {
            return SmsResult::permanentFailure(__('sms.errors.generic_url_missing'));
        }

        $tokens = $this->tokens($message, $gateway);
        $method = strtolower((string) $gateway->setting('method', 'post'));
        $encoding = strtolower((string) $gateway->setting('encoding', 'json'));

        $client = $this->client($gateway)
            ->withHeaders($this->substituteAll((array) $gateway->setting('headers', []), $tokens, encode: false));

        $client = match (strtolower((string) $gateway->setting('auth', 'none'))) {
            'basic' => $client->withBasicAuth((string) $gateway->api_key, (string) $gateway->api_secret),
            'bearer' => $client->withToken((string) $gateway->api_key),
            'header' => $client->withHeaders([
                (string) $gateway->setting('auth_header', 'X-API-Key') => (string) $gateway->api_key,
            ]),
            default => $client,
        };

        if ($encoding === 'form') {
            $client = $client->asForm();
        }

        $body = $this->substituteAll($this->bodyTemplate($gateway), $tokens, encode: false);
        $target = $this->substitute($url, $tokens, encode: true);

        return $this->attempt(
            fn () => $method === 'get'
                ? $client->get($target, $body)
                : $client->send(strtoupper($method), $target, [$encoding === 'form' ? 'form_params' : 'json' => $body]),
            fn ($response): SmsResult => $this->interpret($response, $gateway),
        );
    }

    public function parseWebhook(array $payload): array
    {
        $events = [];

        $from = (string) ($payload['from'] ?? $payload['sender'] ?? $payload['msisdn'] ?? '');
        $text = (string) ($payload['text'] ?? $payload['message'] ?? $payload['body'] ?? '');

        if ($from !== '' && $text !== '') {
            $events[] = ['type' => 'inbound', 'from' => $from, 'text' => $text];
        }

        $id = (string) ($payload['message_id'] ?? $payload['id'] ?? $payload['reference'] ?? '');
        $status = (string) ($payload['status'] ?? '');

        if ($id !== '' && $status !== '') {
            $events[] = [
                'type' => 'delivery',
                'message_id' => $id,
                'status' => match (strtolower($status)) {
                    'delivered', 'success', 'ok' => 'delivered',
                    'failed', 'error' => 'failed',
                    'undelivered', 'expired', 'rejected' => 'undelivered',
                    default => 'sent',
                },
                'error' => isset($payload['error']) ? (string) $payload['error'] : null,
            ];
        }

        return $events;
    }

    public function validateConfig(SmsGatewayConfig $gateway): array
    {
        $errors = parent::validateConfig($gateway);

        $body = $gateway->setting('body');

        if (is_string($body) && trim($body) !== '' && json_decode($body, true) === null) {
            $errors['config.body'] = __('sms.errors.generic_body_invalid');
        }

        return $errors;
    }

    public function formSchema(): array
    {
        return [
            ['name' => 'config.url', 'type' => 'text', 'label' => 'sms.gateway.generic_url', 'required' => true, 'help' => 'sms.gateway.generic_tokens'],
            ['name' => 'config.method', 'type' => 'select', 'label' => 'sms.gateway.generic_method', 'required' => false, 'default' => 'post', 'options' => ['post' => 'POST', 'get' => 'GET', 'put' => 'PUT']],
            ['name' => 'config.encoding', 'type' => 'select', 'label' => 'sms.gateway.generic_encoding', 'required' => false, 'default' => 'json', 'options' => ['json' => 'JSON', 'form' => 'Form']],
            ['name' => 'config.body', 'type' => 'textarea', 'label' => 'sms.gateway.generic_body', 'required' => false, 'help' => 'sms.gateway.generic_tokens'],
            ['name' => 'config.auth', 'type' => 'select', 'label' => 'sms.gateway.generic_auth', 'required' => false, 'default' => 'none', 'options' => ['none' => 'None', 'basic' => 'Basic', 'bearer' => 'Bearer', 'header' => 'Header']],
            ['name' => 'config.auth_header', 'type' => 'text', 'label' => 'sms.gateway.generic_auth_header', 'required' => false, 'default' => 'X-API-Key'],
            ['name' => 'api_key', 'type' => 'password', 'label' => 'sms.gateway.api_key', 'required' => false],
            ['name' => 'api_secret', 'type' => 'password', 'label' => 'sms.gateway.api_secret', 'required' => false],
            ['name' => 'sender_id', 'type' => 'text', 'label' => 'sms.gateway.sender_id', 'required' => false],
            ['name' => 'config.success_path', 'type' => 'text', 'label' => 'sms.gateway.generic_success_path', 'required' => false, 'help' => 'sms.gateway.generic_success_help'],
            ['name' => 'config.success_value', 'type' => 'text', 'label' => 'sms.gateway.generic_success_value', 'required' => false],
            ['name' => 'config.message_id_path', 'type' => 'text', 'label' => 'sms.gateway.generic_message_id_path', 'required' => false],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function tokens(SmsMessage $message, SmsGatewayConfig $gateway): array
    {
        return [
            '{to}' => $message->to,
            '{from}' => (string) ($message->senderId ?? $gateway->sender_id),
            '{text}' => $message->body,
            '{reference}' => (string) $message->reference,
            '{callback}' => (string) $message->callbackUrl,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyTemplate(SmsGatewayConfig $gateway): array
    {
        $body = $gateway->setting('body');

        if (is_array($body)) {
            return $body;
        }

        if (is_string($body) && trim($body) !== '') {
            $decoded = json_decode($body, true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return ['to' => '{to}', 'from' => '{from}', 'text' => '{text}'];
    }

    /**
     * @param  array<string, string>  $tokens
     */
    private function interpret(mixed $response, SmsGatewayConfig $gateway): SmsResult
    {
        $idPath = trim((string) $gateway->setting('message_id_path', ''));
        $messageId = $idPath === '' ? '' : (string) ($response->json($idPath) ?? '');

        $successPath = trim((string) $gateway->setting('success_path', ''));

        if ($successPath !== '') {
            if (! $response->successful()) {
                return $this->failureFor($response);
            }

            $actual = (string) ($response->json($successPath) ?? '');
            $expected = (string) $gateway->setting('success_value', 'true');

            return strcasecmp($actual, $expected) === 0
                ? SmsResult::success($messageId)
                : SmsResult::permanentFailure(mb_substr((string) $response->body(), 0, 400));
        }

        return $response->successful()
            ? SmsResult::success($messageId)
            : $this->failureFor($response);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $tokens
     * @return array<string, mixed>
     */
    private function substituteAll(array $values, array $tokens, bool $encode): array
    {
        $out = [];

        foreach ($values as $key => $value) {
            $out[(string) $key] = is_array($value)
                ? $this->substituteAll($value, $tokens, $encode)
                : $this->substitute((string) $value, $tokens, $encode);
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $tokens
     */
    private function substitute(string $value, array $tokens, bool $encode): string
    {
        if ($encode) {
            $tokens = array_map(static fn (string $token): string => rawurlencode($token), $tokens);
        }

        return strtr($value, $tokens);
    }
}
