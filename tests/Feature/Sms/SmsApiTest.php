<?php

declare(strict_types=1);

/*
 * WP-32 §2.10 F-2.10-008 — the transactional SMS API:
 *   POST /api/v1/sms/send   queue one message
 *   GET  /api/v1/sms/{id}   status + delivery receipt
 */

use App\Models\Customer;
use App\Models\CustomerLimit;
use App\Models\CustomerPermission;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Services\Sms\SmsCredits;
use App\Services\Sms\SmsOptOutService;
use App\Services\Sms\SmsSender;
use App\Sms\Gateways\TwilioGateway;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Support\Facades\Http;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

/** @return array{customer: Customer, headers: array<string, string>, gateway: SmsGatewayConfig} */
function wp32_sms_api(): array
{
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM-api'], 201)]);

    $ctx = ApiTestHelpers::key();

    $gateway = SmsGatewayConfig::factory()->create([
        'customer_id' => $ctx['customer']->id,
        'driver' => TwilioGateway::KEY,
    ]);

    return ['customer' => $ctx['customer'], 'headers' => $ctx['headers'], 'gateway' => $gateway];
}

it('queues a transactional SMS and reports its billing shape (F-2.10-008)', function (): void {
    $ctx = wp32_sms_api();

    $response = $this->postJson('/api/v1/sms/send', [
        'to' => '+1 555 0100 100',
        'body' => 'Your code is {CODE}',
        'variables' => ['code' => '482913'],
    ], $ctx['headers'])->assertStatus(202);

    $id = $response->json('data.id');

    expect($id)->not->toBeEmpty()
        ->and($response->json('data.to'))->toBe('+15550100100')
        ->and($response->json('data.segments'))->toBe(1)
        ->and($response->json('data.encoding'))->toBe('gsm7')
        ->and($response->json('data.credits'))->toBe(1);

    $this->getJson("/api/v1/sms/{$id}", $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.body', 'Your code is 482913')
        ->assertJsonPath('data.status', 'sent')
        ->assertJsonPath('data.gateway_message_id', 'SM-api');
});

it('bills unicode bodies as UCS-2 segments (F-2.10-001/008)', function (): void {
    $ctx = wp32_sms_api();

    $this->postJson('/api/v1/sms/send', [
        'to' => '+15550100100',
        'body' => str_repeat('č', 71),
    ], $ctx['headers'])
        ->assertStatus(202)
        ->assertJsonPath('data.encoding', 'ucs2')
        ->assertJsonPath('data.segments', 2)
        ->assertJsonPath('data.credits', 2);
});

it('validates the payload (F-2.10-008)', function (): void {
    $ctx = wp32_sms_api();

    $this->postJson('/api/v1/sms/send', ['to' => '+15550100100'], $ctx['headers'])->assertStatus(422);
    $this->postJson('/api/v1/sms/send', ['body' => 'hi'], $ctx['headers'])->assertStatus(422);

    $this->postJson('/api/v1/sms/send', ['to' => '12', 'body' => 'hi'], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'invalid_number');
});

it('surfaces the opt-out, credit and permission gates as envelope errors (F-2.10-003/005)', function (): void {
    $ctx = wp32_sms_api();

    app(SmsOptOutService::class)->optOut($ctx['customer'], '+15550100100');

    $this->postJson('/api/v1/sms/send', ['to' => '+15550100100', 'body' => 'hi'], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'opted_out');

    CustomerLimit::query()->create([
        'customer_id' => $ctx['customer']->id,
        'key' => SmsCredits::LIMIT_KEY,
        'value' => 0,
    ]);

    $this->postJson('/api/v1/sms/send', ['to' => '+15550100200', 'body' => 'hi'], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'no_credits');

    CustomerPermission::query()->create([
        'customer_id' => $ctx['customer']->id,
        'key' => SmsSender::PERMISSION_KEY,
        'allowed' => false,
    ]);

    $this->postJson('/api/v1/sms/send', ['to' => '+15550100300', 'body' => 'hi'], $ctx['headers'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'sms_disabled');
});

it('never accepts or exposes another tenant\'s gateway or message (cross-tenant denial)', function (): void {
    $mine = wp32_sms_api();
    $theirs = wp32_sms_api();

    // Their gateway uid is invisible from my key.
    $this->postJson('/api/v1/sms/send', [
        'to' => '+15550100100',
        'body' => 'hi',
        'gateway' => $theirs['gateway']->uid,
    ], $mine['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'no_gateway');

    $foreign = SmsLog::withoutTenancy()->create([
        'customer_id' => $theirs['customer']->id,
        'to_number' => '+15559999999',
        'body' => 'secret',
        'status' => SmsLog::STATUS_SENT,
    ]);

    $this->getJson("/api/v1/sms/{$foreign->uid}", $mine['headers'])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('requires credentials like every other v1 endpoint', function (): void {
    $this->postJson('/api/v1/sms/send', ['to' => '+15550100100', 'body' => 'hi'])->assertStatus(401);
    $this->getJson('/api/v1/sms/anything')->assertStatus(401);
});
