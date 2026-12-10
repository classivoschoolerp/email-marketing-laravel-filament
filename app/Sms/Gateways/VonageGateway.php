<?php

declare(strict_types=1);

namespace App\Sms\Gateways;

use App\Models\SmsGatewayConfig;
use App\Sms\SmsMessage;
use App\Sms\SmsResult;

/**
 * Vonage (ex-Nexmo) SMS API (spec §2.10 F-2.10-002).
 *
 * POST https://rest.nexmo.com/sms/json with api_key/api_secret in the body.
 * Vonage answers HTTP 200 even for rejections — the per-message `status`
 * field is the real outcome ("0" = accepted), so success is decided on the
 * body, not the status line. Status "1" (throttled) and "5" (internal) are
 * the transient ones.
 *
 * Delivery receipts arrive with messageId + status; inbound messages with
 * msisdn + text.
 */
final class VonageGateway extends AbstractHttpGateway
{
    public const KEY = 'vonage';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Vonage (Nexmo)';
    }

    public function send(SmsMessage $message, SmsGatewayConfig $gateway): SmsResult
    {
        $base = rtrim((string) $gateway->setting('base_url', 'https://rest.nexmo.com'), '/');

        $payload = [
            'api_key' => (string) $gateway->api_key,
            'api_secret' => (string) $gateway->api_secret,
            'to' => ltrim($message->to, '+'),
            'from' => (string) ($message->senderId ?? $gateway->sender_id),
            'text' => $message->body,
            'type' => 'unicode',
        ];

        if ($message->reference !== null) {
            $payload['client-ref'] = $message->reference;
        }

        return $this->attempt(
            fn () => $this->client($gateway)->asForm()->post($base.'/sms/json', $payload),
            function ($response): SmsResult {
                if (! $response->successful()) {
                    return $this->failureFor($response);
                }

                $entry = (array) ($response->json('messages.0') ?? []);
                $status = (string) ($entry['status'] ?? '');

                if ($status === '0') {
                    return SmsResult::success((string) ($entry['message-id'] ?? ''));
                }

                $error = (string) ($entry['error-text'] ?? 'Vonage status '.$status);

                return in_array($status, ['1', '5'], true)
                    ? SmsResult::transientFailure($error)
                    : SmsResult::permanentFailure($error);
            },
        );
    }

    public function parseWebhook(array $payload): array
    {
        $events = [];

        $messageId = (string) ($payload['messageId'] ?? '');
        $status = (string) ($payload['status'] ?? '');

        if ($messageId !== '' && $status !== '') {
            $events[] = [
                'type' => 'delivery',
                'message_id' => $messageId,
                'status' => match (strtolower($status)) {
                    'delivered' => 'delivered',
                    'rejected', 'failed' => 'failed',
                    'expired', 'buffered' => 'undelivered',
                    default => 'sent',
                },
                'error' => isset($payload['err-code']) && (string) $payload['err-code'] !== '0'
                    ? 'Vonage err-code '.$payload['err-code']
                    : null,
            ];
        }

        $from = (string) ($payload['msisdn'] ?? '');
        $text = (string) ($payload['text'] ?? '');

        if ($from !== '' && $text !== '') {
            $events[] = ['type' => 'inbound', 'from' => $from, 'text' => $text];
        }

        return $events;
    }

    public function formSchema(): array
    {
        return [
            ['name' => 'api_key', 'type' => 'text', 'label' => 'sms.gateway.api_key', 'required' => true],
            ['name' => 'api_secret', 'type' => 'password', 'label' => 'sms.gateway.api_secret', 'required' => true],
            ['name' => 'sender_id', 'type' => 'text', 'label' => 'sms.gateway.sender_id', 'required' => true],
        ];
    }
}
