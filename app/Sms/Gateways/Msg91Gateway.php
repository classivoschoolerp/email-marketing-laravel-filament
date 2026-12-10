<?php

declare(strict_types=1);

namespace App\Sms\Gateways;

use App\Models\SmsGatewayConfig;
use App\Sms\SmsMessage;
use App\Sms\SmsResult;

/**
 * MSG91 (spec §2.10 F-2.10-002).
 *
 * POST https://api.msg91.com/api/v2/sendsms with the `authkey` header and a
 * JSON body carrying sender, route and a `sms` array of {message, to}.
 * MSG91 answers `{"type":"success","message":"<request id>"}`; `type` is the
 * outcome, so a 200 with type=error is a failure.
 *
 * The DLT route (config.route, default "4" = transactional) and DLT template
 * id (config.dlt_te_id) are Indian-regulation fields MSG91 requires for
 * transactional traffic.
 */
final class Msg91Gateway extends AbstractHttpGateway
{
    public const KEY = 'msg91';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'MSG91';
    }

    public function send(SmsMessage $message, SmsGatewayConfig $gateway): SmsResult
    {
        $base = rtrim((string) $gateway->setting('base_url', 'https://api.msg91.com'), '/');

        $payload = [
            'sender' => (string) ($message->senderId ?? $gateway->sender_id),
            'route' => (string) $gateway->setting('route', '4'),
            'country' => (string) $gateway->setting('country', '0'),
            'sms' => [[
                'message' => $message->body,
                'to' => [ltrim($message->to, '+')],
            ]],
        ];

        $dlt = trim((string) $gateway->setting('dlt_te_id', ''));

        if ($dlt !== '') {
            $payload['DLT_TE_ID'] = $dlt;
        }

        return $this->attempt(
            fn () => $this->client($gateway)
                ->withHeaders(['authkey' => (string) $gateway->api_key])
                ->post($base.'/api/v2/sendsms', $payload),
            function ($response): SmsResult {
                if (! $response->successful()) {
                    return $this->failureFor($response);
                }

                $type = strtolower((string) ($response->json('type') ?? ''));

                return $type === 'success'
                    ? SmsResult::success((string) ($response->json('message') ?? ''))
                    : SmsResult::permanentFailure((string) ($response->json('message') ?? 'MSG91 error'));
            },
        );
    }

    public function parseWebhook(array $payload): array
    {
        $events = [];

        $requestId = (string) ($payload['requestId'] ?? $payload['request_id'] ?? '');
        $status = (string) ($payload['status'] ?? '');

        if ($requestId !== '' && $status !== '') {
            $events[] = [
                'type' => 'delivery',
                'message_id' => $requestId,
                'status' => match (strtolower($status)) {
                    'delivered', '1' => 'delivered',
                    'failed', '2' => 'failed',
                    'rejected', '16' => 'undelivered',
                    default => 'sent',
                },
                'error' => isset($payload['description']) ? (string) $payload['description'] : null,
            ];
        }

        $from = (string) ($payload['mobile'] ?? $payload['from'] ?? '');
        $text = (string) ($payload['message'] ?? $payload['text'] ?? '');

        if ($from !== '' && $text !== '') {
            $events[] = ['type' => 'inbound', 'from' => $from, 'text' => $text];
        }

        return $events;
    }

    public function formSchema(): array
    {
        return [
            ['name' => 'api_key', 'type' => 'password', 'label' => 'sms.gateway.msg91_authkey', 'required' => true],
            ['name' => 'sender_id', 'type' => 'text', 'label' => 'sms.gateway.sender_id', 'required' => true],
            ['name' => 'config.route', 'type' => 'text', 'label' => 'sms.gateway.msg91_route', 'required' => false, 'default' => '4'],
            ['name' => 'config.dlt_te_id', 'type' => 'text', 'label' => 'sms.gateway.msg91_dlt', 'required' => false],
        ];
    }
}
