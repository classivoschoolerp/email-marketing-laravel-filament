<?php

declare(strict_types=1);

namespace App\Sms\Gateways;

use App\Models\SmsGatewayConfig;
use App\Sms\SmsMessage;
use App\Sms\SmsResult;

/**
 * Twilio Programmable Messaging (spec §2.10 F-2.10-002).
 *
 * POST https://api.twilio.com/2010-04-01/Accounts/{SID}/Messages.json with
 * HTTP basic auth (SID:auth token), form-encoded To/From/Body and an optional
 * StatusCallback. Credentials map: api_key = Account SID, api_secret = auth
 * token. A Messaging Service SID (config.messaging_service_sid) replaces
 * `From` when present, which is how Twilio does sender pools.
 *
 * Delivery reports arrive as form posts carrying MessageSid + MessageStatus.
 */
final class TwilioGateway extends AbstractHttpGateway
{
    public const KEY = 'twilio';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Twilio';
    }

    public function send(SmsMessage $message, SmsGatewayConfig $gateway): SmsResult
    {
        $sid = (string) $gateway->api_key;
        $base = rtrim((string) $gateway->setting('base_url', 'https://api.twilio.com'), '/');
        $url = $base.'/2010-04-01/Accounts/'.rawurlencode($sid).'/Messages.json';

        $payload = ['To' => $message->to, 'Body' => $message->body];

        $service = trim((string) $gateway->setting('messaging_service_sid', ''));

        if ($service !== '') {
            $payload['MessagingServiceSid'] = $service;
        } else {
            $payload['From'] = (string) ($message->senderId ?? $gateway->sender_id);
        }

        if ($message->callbackUrl !== null) {
            $payload['StatusCallback'] = $message->callbackUrl;
        }

        return $this->attempt(
            fn () => $this->client($gateway)
                ->withBasicAuth($sid, (string) $gateway->api_secret)
                ->asForm()
                ->post($url, $payload),
            function ($response): SmsResult {
                if ($response->successful()) {
                    return SmsResult::success((string) ($response->json('sid') ?? ''));
                }

                return $this->failureFor($response, (string) ($response->json('message') ?? ''));
            },
        );
    }

    public function parseWebhook(array $payload): array
    {
        $events = [];

        $sid = (string) ($payload['MessageSid'] ?? $payload['SmsSid'] ?? '');
        $status = (string) ($payload['MessageStatus'] ?? $payload['SmsStatus'] ?? '');

        if ($sid !== '' && $status !== '') {
            $events[] = [
                'type' => 'delivery',
                'message_id' => $sid,
                'status' => $this->mapStatus($status),
                'error' => isset($payload['ErrorCode']) ? 'Twilio error '.$payload['ErrorCode'] : null,
            ];
        }

        $from = (string) ($payload['From'] ?? '');
        $body = (string) ($payload['Body'] ?? '');

        if ($from !== '' && $body !== '') {
            $events[] = ['type' => 'inbound', 'from' => $from, 'text' => $body];
        }

        return $events;
    }

    public function formSchema(): array
    {
        return [
            ['name' => 'api_key', 'type' => 'text', 'label' => 'sms.gateway.twilio_sid', 'required' => true],
            ['name' => 'api_secret', 'type' => 'password', 'label' => 'sms.gateway.twilio_token', 'required' => true],
            ['name' => 'sender_id', 'type' => 'text', 'label' => 'sms.gateway.sender_id', 'required' => false],
            ['name' => 'config.messaging_service_sid', 'type' => 'text', 'label' => 'sms.gateway.twilio_service', 'required' => false, 'help' => 'sms.gateway.twilio_service_help'],
        ];
    }

    private function mapStatus(string $status): string
    {
        return match (strtolower($status)) {
            'delivered' => 'delivered',
            'undelivered' => 'undelivered',
            'failed' => 'failed',
            default => 'sent',
        };
    }
}
