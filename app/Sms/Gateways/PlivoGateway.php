<?php

declare(strict_types=1);

namespace App\Sms\Gateways;

use App\Models\SmsGatewayConfig;
use App\Sms\SmsMessage;
use App\Sms\SmsResult;

/**
 * Plivo Messages API (spec §2.10 F-2.10-002).
 *
 * POST https://api.plivo.com/v1/Account/{AUTH_ID}/Message/ with HTTP basic
 * auth (auth id : auth token) and a JSON body {src, dst, text, url, method}.
 * A successful send answers 202 with a `message_uuid` array.
 *
 * Credentials map: api_key = Auth ID, api_secret = Auth Token.
 */
final class PlivoGateway extends AbstractHttpGateway
{
    public const KEY = 'plivo';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Plivo';
    }

    public function send(SmsMessage $message, SmsGatewayConfig $gateway): SmsResult
    {
        $authId = (string) $gateway->api_key;
        $base = rtrim((string) $gateway->setting('base_url', 'https://api.plivo.com'), '/');
        $url = $base.'/v1/Account/'.rawurlencode($authId).'/Message/';

        $payload = [
            'src' => (string) ($message->senderId ?? $gateway->sender_id),
            'dst' => ltrim($message->to, '+'),
            'text' => $message->body,
        ];

        if ($message->callbackUrl !== null) {
            $payload['url'] = $message->callbackUrl;
            $payload['method'] = 'POST';
        }

        return $this->attempt(
            fn () => $this->client($gateway)
                ->withBasicAuth($authId, (string) $gateway->api_secret)
                ->post($url, $payload),
            function ($response): SmsResult {
                if (! $response->successful()) {
                    return $this->failureFor($response, (string) ($response->json('error') ?? ''));
                }

                $uuid = $response->json('message_uuid.0') ?? $response->json('message_uuid');

                return SmsResult::success(is_string($uuid) ? $uuid : '');
            },
        );
    }

    public function parseWebhook(array $payload): array
    {
        $events = [];

        $uuid = (string) ($payload['MessageUUID'] ?? $payload['message_uuid'] ?? '');
        $status = (string) ($payload['Status'] ?? $payload['status'] ?? '');

        if ($uuid !== '' && $status !== '') {
            $events[] = [
                'type' => 'delivery',
                'message_id' => $uuid,
                'status' => match (strtolower($status)) {
                    'delivered' => 'delivered',
                    'failed' => 'failed',
                    'undelivered', 'rejected' => 'undelivered',
                    default => 'sent',
                },
                'error' => isset($payload['ErrorCode']) ? 'Plivo error '.$payload['ErrorCode'] : null,
            ];
        }

        $from = (string) ($payload['From'] ?? '');
        $text = (string) ($payload['Text'] ?? '');

        if ($from !== '' && $text !== '') {
            $events[] = ['type' => 'inbound', 'from' => $from, 'text' => $text];
        }

        return $events;
    }

    public function formSchema(): array
    {
        return [
            ['name' => 'api_key', 'type' => 'text', 'label' => 'sms.gateway.plivo_auth_id', 'required' => true],
            ['name' => 'api_secret', 'type' => 'password', 'label' => 'sms.gateway.plivo_auth_token', 'required' => true],
            ['name' => 'sender_id', 'type' => 'text', 'label' => 'sms.gateway.sender_id', 'required' => true],
        ];
    }
}
