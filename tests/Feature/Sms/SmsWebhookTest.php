<?php

declare(strict_types=1);

/*
 * WP-32 §2.10 — the inbound gateway endpoints: STOP-keyword handling
 * (F-2.10-005) and delivery reports (F-2.10-006). Both are CSRF-exempt
 * machine endpoints addressed by the gateway uid, which is what resolves the
 * tenant — so cross-tenant denial is asserted on both.
 */

use App\Models\Customer;
use App\Models\SmsCampaign;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Models\SmsOptOut;
use App\Services\Sms\SmsOptOutService;
use App\Sms\Gateways\TwilioGateway;
use App\Support\Tenancy\CurrentCustomer;

beforeEach(function (): void {
    $this->customer = Customer::factory()->create();
    $this->gateway = SmsGatewayConfig::factory()->create([
        'customer_id' => $this->customer->id,
        'driver' => TwilioGateway::KEY,
    ]);
});

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('opts a number out on an inbound STOP and back in on START (F-2.10-005)', function (): void {
    $this->postJson(route('sms.webhook.inbound', ['gateway_uid' => $this->gateway->uid]), [
        'From' => '+1 555 0100 100',
        'Body' => 'STOP',
        'MessageSid' => 'SM-in-1',
    ])->assertOk()->assertJsonPath('handled.0', 'stop');

    expect(app(SmsOptOutService::class)->isOptedOut((int) $this->customer->id, '+15550100100'))->toBeTrue();

    $row = SmsOptOut::withoutTenancy()->where('customer_id', $this->customer->id)->sole();

    expect($row->phone)->toBe('+15550100100')
        ->and($row->keyword)->toBe('stop')
        ->and($row->source)->toBe(SmsOptOut::SOURCE_INBOUND);

    $this->postJson(route('sms.webhook.inbound', ['gateway_uid' => $this->gateway->uid]), [
        'From' => '+15550100100',
        'Body' => 'START',
    ])->assertOk()->assertJsonPath('handled.0', 'start');

    expect(app(SmsOptOutService::class)->isOptedOut((int) $this->customer->id, '+15550100100'))->toBeFalse();
});

it('ignores an inbound message that carries no keyword (F-2.10-005)', function (): void {
    $this->postJson(route('sms.webhook.inbound', ['gateway_uid' => $this->gateway->uid]), [
        'From' => '+15550100100',
        'Body' => 'thanks, love the newsletter',
    ])->assertOk()->assertJsonPath('handled', []);

    expect(SmsOptOut::withoutTenancy()->count())->toBe(0);
});

it('records delivery reports against the right message (F-2.10-006)', function (): void {
    $campaign = SmsCampaign::factory()->create(['customer_id' => $this->customer->id]);

    $log = SmsLog::factory()->create([
        'customer_id' => $this->customer->id,
        'sms_campaign_id' => $campaign->id,
        'sms_gateway_id' => $this->gateway->id,
        'gateway_message_id' => 'SM-out-1',
        'status' => SmsLog::STATUS_SENT,
    ]);

    $this->postJson(route('sms.webhook.delivery', ['gateway_uid' => $this->gateway->uid]), [
        'MessageSid' => 'SM-out-1',
        'MessageStatus' => 'delivered',
    ])->assertOk()->assertJsonPath('updated', 1);

    expect($log->refresh()->status)->toBe(SmsLog::STATUS_DELIVERED)
        ->and($log->delivered_at)->not->toBeNull()
        ->and($campaign->refresh()->delivered_count)->toBe(1);

    $this->postJson(route('sms.webhook.delivery', ['gateway_uid' => $this->gateway->uid]), [
        'MessageSid' => 'SM-out-1',
        'MessageStatus' => 'undelivered',
        'ErrorCode' => '30003',
    ])->assertOk();

    expect($log->refresh()->status)->toBe(SmsLog::STATUS_UNDELIVERED)
        ->and($log->error)->toContain('30003');
});

it('never lets one tenant\'s gateway touch another tenant\'s message (cross-tenant denial)', function (): void {
    $other = Customer::factory()->create();
    $otherGateway = SmsGatewayConfig::factory()->create([
        'customer_id' => $other->id,
        'driver' => TwilioGateway::KEY,
    ]);

    $log = SmsLog::factory()->create([
        'customer_id' => $this->customer->id,
        'gateway_message_id' => 'SM-mine',
        'status' => SmsLog::STATUS_SENT,
    ]);

    $this->postJson(route('sms.webhook.delivery', ['gateway_uid' => $otherGateway->uid]), [
        'MessageSid' => 'SM-mine',
        'MessageStatus' => 'delivered',
    ])->assertOk()->assertJsonPath('updated', 0);

    expect($log->refresh()->status)->toBe(SmsLog::STATUS_SENT);

    // And an inbound STOP on their gateway writes into THEIR register only.
    $this->postJson(route('sms.webhook.inbound', ['gateway_uid' => $otherGateway->uid]), [
        'From' => '+15550100100',
        'Body' => 'STOP',
    ])->assertOk();

    expect(app(SmsOptOutService::class)->isOptedOut((int) $other->id, '+15550100100'))->toBeTrue()
        ->and(app(SmsOptOutService::class)->isOptedOut((int) $this->customer->id, '+15550100100'))->toBeFalse();
});

it('404s an unknown gateway uid', function (): void {
    $this->postJson(route('sms.webhook.inbound', ['gateway_uid' => 'nope']), [])->assertNotFound();
    $this->postJson(route('sms.webhook.delivery', ['gateway_uid' => 'nope']), [])->assertNotFound();
});
