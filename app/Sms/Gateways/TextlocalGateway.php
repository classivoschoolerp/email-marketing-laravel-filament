<?php

declare(strict_types=1);

namespace App\Sms\Gateways;

use App\Models\SmsGatewayConfig;
use App\Sms\SmsMessage;
use App\Sms\SmsResult;

/**
 * Textlocal (spec §2.10 F-2.10-002).
 *
 * POST https://api.textlocal.in/send/ form-encoded with apikey, numbers,
 * sender, message and an optional receipt_url. Textlocal answers HTTP 200
 * with {"status":"success"|"failure","messages":[{"id":…}],"errors":[…]}, so
 * — like Vonage — the body decides the outcome, not the status line.
 *
 * The API host is configurable (config.base_url) because Textlocal runs
 * regional endpoints (.in / .uk).
 */
final class TextlocalGateway extends AbstractHttpGateway
{
    public const KEY = 'textlocal';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Textlocal';
    }

    public function send(SmsMessage $message, SmsGatewayConfig $gateway): SmsResult
    {
        $base = rtrim((string) $gateway->setting('base_url', 'https://api.textlocal.in'), '/');

        $payload = [
            'apikey' => (string) $gateway->api_key,
            'numbers' => ltrim($message->to, '+'),
            'sender' => (string) ($message->senderId ?? $gateway->sender_id),
            'message' => $message->body,
        ];

        if ($message->callbackUrl !== null) {
            $payload['receipt_url'] = $message->callbackUrl;
        }

        if ($message->reference !== null) {
            $payload['custom'] = $message->reference;
        }

        return $this->attempt(
            fn () => $this->client($gateway)->asForm()->post($base.'/send/', $payload),
            function ($response): SmsResult {
                if (! $response->successful()) {
                    return $this->failureFor($response);
                }

                if (strtolower((string) $response->json('status')) === 'success') {
                    return SmsResult::success((string) ($response->json('messages.0.id') ?? ''));
                }

                $error = (string) ($response->json('errors.0.message') ?? 'Textlocal error');
                $code = (int) ($response->json('errors.0.code') ?? 0);

                // 4 = no credits, 5 = internal — the second is worth retrying.
                return $code === 5
                    ? SmsResult::transientFailure($error)
                    : SmsResult::permanentFailure($error);
            },
        );
    }

    public function parseWebhook(array $payload): array
    {
        $events = [];

        $id = (string) ($payload['messageId'] ?? $payload['message_id'] ?? '');
        $status = (string) ($payload['status'] ?? '');

        if ($id !== '' && $status !== '') {
            $events[] = [
                'type' => 'delivery',
                'message_id' => $id,
                'status' => match (strtolower($status)) {
                    'd', 'delivered' => 'delivered',
                    'u', 'undelivered' => 'undelivered',
                    'f', 'failed' => 'failed',
                    default => 'sent',
                },
                'error' => null,
            ];
        }

        $from = (string) ($payload['sender'] ?? $payload['from'] ?? '');
        $text = (string) ($payload['content'] ?? $payload['message'] ?? '');

        if ($from !== '' && $text !== '') {
            $events[] = ['type' => 'inbound', 'from' => $from, 'text' => $text];
        }

        return $events;
    }

    public function formSchema(): array
    {
        return [
            ['name' => 'api_key', 'type' => 'password', 'label' => 'sms.gateway.api_key', 'required' => true],
            ['name' => 'sender_id', 'type' => 'text', 'label' => 'sms.gateway.sender_id', 'required' => true],
            ['name' => 'config.base_url', 'type' => 'text', 'label' => 'sms.gateway.base_url', 'required' => false, 'default' => 'https://api.textlocal.in'],
        ];
    }
}
