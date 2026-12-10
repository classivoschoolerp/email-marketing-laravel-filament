<?php

declare(strict_types=1);

/*
 * WP-32 §2.10 F-2.10-002 — the gateway registry and every shipped adapter.
 * Each vendor is exercised against Http::fake: the request shape is asserted
 * (that is the contract we implemented against) and the success / permanent /
 * transient classification is pinned.
 */

use App\Models\SmsGatewayConfig;
use App\Sms\Gateways\GenericHttpGateway;
use App\Sms\Gateways\Msg91Gateway;
use App\Sms\Gateways\PlivoGateway;
use App\Sms\Gateways\TextlocalGateway;
use App\Sms\Gateways\TwilioGateway;
use App\Sms\Gateways\VonageGateway;
use App\Sms\SmsGateway;
use App\Sms\SmsGatewayRegistry;
use App\Sms\SmsMessage;
use App\Sms\SmsResult;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

function wp32_gateway(string $driver, array $attributes = []): SmsGatewayConfig
{
    return SmsGatewayConfig::factory()->create(array_merge([
        'driver' => $driver,
        'api_key' => 'key-123',
        'api_secret' => 'secret-456',
        'sender_id' => 'ACME',
    ], $attributes));
}

function wp32_message(): SmsMessage
{
    return new SmsMessage(
        to: '+15550100',
        body: 'Your code is 4821',
        senderId: 'ACME',
        reference: 'ref-1',
        callbackUrl: 'https://app.test/sms/webhook/g/delivery',
    );
}

it('registers the six documented gateways and rejects a non-gateway class (F-2.10-002)', function (): void {
    $registry = app(SmsGatewayRegistry::class);

    expect($registry->keys())->toBe(['twilio', 'vonage', 'msg91', 'plivo', 'textlocal', 'generic_http'])
        ->and($registry->driver('twilio'))->toBeInstanceOf(TwilioGateway::class)
        ->and($registry->options())->toHaveKey('twilio')
        ->and(fn () => $registry->driver('nope'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $registry->register('bad', stdClass::class))->toThrow(InvalidArgumentException::class);
});

it('lets a plugin register a vendor at runtime without a core change (§6.1)', function (): void {
    $registry = app(SmsGatewayRegistry::class);

    $fake = new class implements SmsGateway
    {
        public function key(): string
        {
            return 'acme';
        }

        public function label(): string
        {
            return 'Acme SMS';
        }

        public function send(SmsMessage $message, SmsGatewayConfig $gateway): SmsResult
        {
            return SmsResult::success('acme-1');
        }

        public function validateConfig(SmsGatewayConfig $gateway): array
        {
            return [];
        }

        public function parseWebhook(array $payload): array
        {
            return [];
        }

        public function formSchema(): array
        {
            return [];
        }
    };

    $registry->register('acme', $fake);

    expect($registry->has('acme'))->toBeTrue()
        ->and($registry->driver('acme')->label())->toBe('Acme SMS');
});

/*
 * NOTE on the fakes below: calling Http::fake() twice ADDS a stub behind the
 * first one rather than replacing it, so every test that needs more than one
 * response uses a single Http::sequence().
 */

it('sends through Twilio and classifies its responses (F-2.10-002)', function (): void {
    Http::fake(['api.twilio.com/*' => Http::sequence()
        ->push(['sid' => 'SM123'], 201)
        ->push(['message' => 'bad number'], 400)]);

    $gateway = wp32_gateway(TwilioGateway::KEY);
    $result = app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);

    expect($result->ok)->toBeTrue()->and($result->messageId)->toBe('SM123');

    Http::assertSent(function ($request): bool {
        return str_contains($request->url(), '/2010-04-01/Accounts/key-123/Messages.json')
            && $request['To'] === '+15550100'
            && $request['From'] === 'ACME'
            && $request['Body'] === 'Your code is 4821'
            && $request['StatusCallback'] === 'https://app.test/sms/webhook/g/delivery';
    });

    expect(app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway))
        ->ok->toBeFalse()
        ->transient->toBeFalse();
});

it('retries Twilio throttling and 5xx as transient (F-2.10-002)', function (): void {
    Http::fake(['api.twilio.com/*' => Http::sequence()
        ->push('slow down', 429)
        ->push('boom', 503)]);

    $gateway = wp32_gateway(TwilioGateway::KEY);

    expect(app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway)->transient)->toBeTrue()
        ->and(app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway)->transient)->toBeTrue();
});

it('uses a Twilio messaging service when configured instead of a sender id', function (): void {
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM9'], 201)]);

    $gateway = wp32_gateway(TwilioGateway::KEY, ['config' => ['messaging_service_sid' => 'MG777']]);
    app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);

    Http::assertSent(fn ($request): bool => $request['MessagingServiceSid'] === 'MG777' && ! isset($request['From']));
});

it('reads Vonage per-message status rather than the HTTP status (F-2.10-002)', function (): void {
    // status 0 = accepted; 1 = throttled → transient; 4 = bad key → permanent.
    Http::fake(['rest.nexmo.com/*' => Http::sequence()
        ->push(['messages' => [['status' => '0', 'message-id' => 'VN1']]], 200)
        ->push(['messages' => [['status' => '1', 'error-text' => 'throttled']]], 200)
        ->push(['messages' => [['status' => '4', 'error-text' => 'bad key']]], 200)]);

    $gateway = wp32_gateway(VonageGateway::KEY);
    $result = app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);

    expect($result->ok)->toBeTrue()->and($result->messageId)->toBe('VN1');

    Http::assertSent(fn ($request): bool => $request['to'] === '15550100' && $request['api_key'] === 'key-123');

    expect(app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway)->transient)->toBeTrue();

    $bad = app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);
    expect($bad->ok)->toBeFalse()->and($bad->transient)->toBeFalse();
});

it('sends through MSG91 and reads its type field (F-2.10-002)', function (): void {
    Http::fake(['api.msg91.com/*' => Http::sequence()
        ->push(['type' => 'success', 'message' => 'REQ-1'], 200)
        ->push(['type' => 'error', 'message' => 'no balance'], 200)]);

    $gateway = wp32_gateway(Msg91Gateway::KEY, ['config' => ['route' => '4', 'dlt_te_id' => 'DLT9']]);
    $result = app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);

    expect($result->ok)->toBeTrue()->and($result->messageId)->toBe('REQ-1');

    Http::assertSent(function ($request): bool {
        return $request->hasHeader('authkey', 'key-123')
            && $request['sms'][0]['to'] === ['15550100']
            && $request['DLT_TE_ID'] === 'DLT9';
    });

    expect(app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway)->ok)->toBeFalse();
});

it('sends through Plivo and reads the message uuid (F-2.10-002)', function (): void {
    Http::fake(['api.plivo.com/*' => Http::response(['message_uuid' => ['PL-1']], 202)]);

    $gateway = wp32_gateway(PlivoGateway::KEY);
    $result = app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);

    expect($result->ok)->toBeTrue()->and($result->messageId)->toBe('PL-1');

    Http::assertSent(function ($request): bool {
        return str_contains($request->url(), '/v1/Account/key-123/Message/')
            && $request['dst'] === '15550100'
            && $request['url'] === 'https://app.test/sms/webhook/g/delivery';
    });
});

it('sends through Textlocal and classifies its error codes (F-2.10-002)', function (): void {
    // code 4 (no credits) is permanent, code 5 (internal) is transient.
    Http::fake(['api.textlocal.in/*' => Http::sequence()
        ->push(['status' => 'success', 'messages' => [['id' => 'TL-1']]], 200)
        ->push(['status' => 'failure', 'errors' => [['code' => 4, 'message' => 'No credits']]], 200)
        ->push(['status' => 'failure', 'errors' => [['code' => 5, 'message' => 'Internal']]], 200)]);

    $gateway = wp32_gateway(TextlocalGateway::KEY);
    $result = app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);

    expect($result->ok)->toBeTrue()->and($result->messageId)->toBe('TL-1');

    Http::assertSent(fn ($request): bool => $request['apikey'] === 'key-123' && $request['numbers'] === '15550100');

    expect(app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway)->transient)->toBeFalse()
        ->and(app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway)->transient)->toBeTrue();
});

it('drives any vendor through the generic HTTP gateway (F-2.10-002)', function (): void {
    Http::fake(['sms.vendor.test/*' => Http::sequence()
        ->push(['ok' => 'yes', 'id' => 'GEN-1'], 200)
        ->push(['ok' => 'no'], 200)]);

    $gateway = wp32_gateway(GenericHttpGateway::KEY, [
        'config' => [
            'url' => 'https://sms.vendor.test/send',
            'method' => 'post',
            'encoding' => 'json',
            'body' => '{"msisdn":"{to}","sender":"{from}","message":"{text}","cb":"{callback}"}',
            'auth' => 'bearer',
            'success_path' => 'ok',
            'success_value' => 'yes',
            'message_id_path' => 'id',
        ],
    ]);

    $result = app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);

    expect($result->ok)->toBeTrue()->and($result->messageId)->toBe('GEN-1');

    Http::assertSent(function ($request): bool {
        return $request->hasHeader('Authorization', 'Bearer key-123')
            && $request['msisdn'] === '+15550100'
            && $request['sender'] === 'ACME'
            && $request['message'] === 'Your code is 4821'
            && $request['cb'] === 'https://app.test/sms/webhook/g/delivery';
    });

    // The success rule is what decides, not the HTTP status: a 200 whose
    // success path says "no" is still a failure.
    expect(app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway)->ok)->toBeFalse();
});

it('fails the generic gateway honestly when it is not configured (F-2.10-002)', function (): void {
    $gateway = wp32_gateway(GenericHttpGateway::KEY, ['config' => []]);
    $driver = app(SmsGatewayRegistry::class)->forGateway($gateway);

    $result = $driver->send(wp32_message(), $gateway);

    expect($result->ok)->toBeFalse()
        ->and($result->error)->toBe(__('sms.errors.generic_url_missing'))
        ->and($driver->validateConfig($gateway))->toHaveKey('config.url');
});

it('reports missing required credentials per driver (F-2.10-002)', function (): void {
    $gateway = wp32_gateway(TwilioGateway::KEY, ['api_key' => null, 'api_secret' => null]);

    expect(app(SmsGatewayRegistry::class)->forGateway($gateway)->validateConfig($gateway))
        ->toHaveKeys(['api_key', 'api_secret']);
});

it('turns a transport exception into a transient failure, never an exception (F-2.10-002)', function (): void {
    Http::fake(fn () => throw new ConnectionException('dns'));

    $gateway = wp32_gateway(TwilioGateway::KEY);
    $result = app(SmsGatewayRegistry::class)->forGateway($gateway)->send(wp32_message(), $gateway);

    expect($result->ok)->toBeFalse()->and($result->transient)->toBeTrue();
});
