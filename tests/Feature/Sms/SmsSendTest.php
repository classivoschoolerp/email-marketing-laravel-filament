<?php

declare(strict_types=1);

/*
 * WP-32 §2.10 — the SMS send path: character/segment counting with unicode
 * detection (F-2.10-001), credit balance (F-2.10-003), the STOP/opt-out
 * register (F-2.10-005), the link shortener with click tracking
 * (F-2.10-007) and delivery-report status transitions (F-2.10-006).
 */

use App\Jobs\Sms\SendSmsJob;
use App\Models\Customer;
use App\Models\CustomerLimit;
use App\Models\CustomerPermission;
use App\Models\ShortLink;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Models\SmsOptOut;
use App\Services\Sms\SmsCredits;
use App\Services\Sms\SmsOptOutService;
use App\Services\Sms\SmsRejection;
use App\Services\Sms\SmsSender;
use App\Sms\PhoneNumber;
use App\Sms\SegmentCounter;
use App\Support\Queue\Queues;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM-1'], 201)]);

    $this->customer = Customer::factory()->create();
    $this->gateway = SmsGatewayConfig::factory()->create(['customer_id' => $this->customer->id]);
});

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('counts GSM-7 characters and segments exactly (F-2.10-001)', function (): void {
    $counter = app(SegmentCounter::class);

    expect($counter->count('')['segments'])->toBe(0)
        ->and($counter->count(str_repeat('a', 160)))->toMatchArray([
            'encoding' => 'gsm7', 'characters' => 160, 'units' => 160, 'segments' => 1, 'remaining' => 0,
        ])
        ->and($counter->count(str_repeat('a', 161))['segments'])->toBe(2)
        ->and($counter->count(str_repeat('a', 306))['segments'])->toBe(2)
        ->and($counter->count(str_repeat('a', 307))['segments'])->toBe(3)
        // Extension-table characters cost two septets each.
        ->and($counter->count('€')['units'])->toBe(2)
        ->and($counter->count(str_repeat('{', 80))['segments'])->toBe(1)
        ->and($counter->count(str_repeat('{', 81))['segments'])->toBe(2);
});

it('detects unicode and switches the whole message to UCS-2 (F-2.10-001)', function (): void {
    $counter = app(SegmentCounter::class);

    // é IS in the GSM 03.38 basic alphabet — č is not, and one such character
    // forces the WHOLE message to UCS-2.
    expect($counter->isUnicode('Plain ascii'))->toBeFalse()
        ->and($counter->isUnicode('Grüße 😀'))->toBeTrue()
        ->and($counter->isUnicode('café'))->toBeFalse()
        ->and($counter->isUnicode('čaj'))->toBeTrue()
        ->and($counter->count(str_repeat('č', 70)))->toMatchArray([
            'encoding' => 'ucs2', 'segments' => 1, 'units' => 70,
        ])
        ->and($counter->count(str_repeat('č', 71))['segments'])->toBe(2)
        // An astral-plane emoji costs two UTF-16 units.
        ->and($counter->count('😀')['units'])->toBe(2)
        ->and($counter->count('こんにちは')['encoding'])->toBe('ucs2');
});

it('normalises phone numbers to one canonical form (F-2.10-005)', function (): void {
    expect(PhoneNumber::normalize('+1 (555) 010-0100'))->toBe('+15550100100')
        ->and(PhoneNumber::normalize('0015550100100'))->toBe('+15550100100')
        ->and(PhoneNumber::normalize('15550100100'))->toBe('+15550100100')
        ->and(PhoneNumber::normalize('123'))->toBeNull()
        ->and(PhoneNumber::normalize('not a number'))->toBeNull()
        ->and(PhoneNumber::normalize(''))->toBeNull();
});

it('accepts a message, bills the segments and queues it (F-2.10-003/008)', function (): void {
    Queue::fake();

    CustomerLimit::query()->create([
        'customer_id' => $this->customer->id,
        'key' => SmsCredits::LIMIT_KEY,
        'value' => 10,
    ]);

    $log = app(SmsSender::class)->accept(
        customer: $this->customer,
        to: '+1 555 0100 100',
        body: str_repeat('a', 200), // 2 segments
    );

    expect($log->to_number)->toBe('+15550100100')
        ->and($log->segments)->toBe(2)
        ->and($log->encoding)->toBe('gsm7')
        ->and($log->credits)->toBe(2)
        ->and($log->status)->toBe(SmsLog::STATUS_QUEUED)
        ->and(app(SmsCredits::class)->remaining($this->customer))->toBe(8);

    Queue::assertPushed(SendSmsJob::class, fn (SendSmsJob $job): bool => $job->queue === Queues::TRANSACTIONAL);
});

it('refuses a send when the credit balance is short and never charges it (F-2.10-003)', function (): void {
    CustomerLimit::query()->create([
        'customer_id' => $this->customer->id,
        'key' => SmsCredits::LIMIT_KEY,
        'value' => 1,
    ]);

    expect(fn () => app(SmsSender::class)->accept(
        customer: $this->customer,
        to: '+15550100100',
        body: str_repeat('a', 200), // needs 2 credits
    ))->toThrow(SmsRejection::class);

    expect(app(SmsCredits::class)->remaining($this->customer))->toBe(1)
        ->and(SmsLog::withoutTenancy()->count())->toBe(0);
});

it('tops up credits through the documented purchase hook (F-2.10-003)', function (): void {
    $credits = app(SmsCredits::class);

    CustomerLimit::query()->create([
        'customer_id' => $this->customer->id,
        'key' => SmsCredits::LIMIT_KEY,
        'value' => 5,
    ]);

    expect($credits->add($this->customer, 20))->toBe(25)
        ->and($credits->remaining($this->customer))->toBe(25)
        ->and($credits->consume($this->customer, 5))->toBeTrue()
        ->and($credits->remaining($this->customer))->toBe(20);

    // Unlimited accounts never materialise a row.
    $unlimited = Customer::factory()->create();
    CustomerLimit::query()->create(['customer_id' => $unlimited->id, 'key' => SmsCredits::LIMIT_KEY, 'value' => -1]);

    expect($credits->remaining($unlimited))->toBeNull()
        ->and($credits->consume($unlimited, 99))->toBeTrue();
});

it('refunds the reservation when the message never reaches a gateway (F-2.10-003)', function (): void {
    CustomerLimit::query()->create([
        'customer_id' => $this->customer->id,
        'key' => SmsCredits::LIMIT_KEY,
        'value' => 10,
    ]);

    $log = app(SmsSender::class)->accept(
        customer: $this->customer,
        to: '+15550100100',
        body: str_repeat('a', 200),
        dispatch: false,
    );

    expect(app(SmsCredits::class)->remaining($this->customer))->toBe(8);

    // The gateway is gone by the time the job runs.
    $this->gateway->forceFill(['is_active' => false])->save();

    (new SendSmsJob((int) $log->id))->handle(app(SmsSender::class));

    expect($log->refresh()->status)->toBe(SmsLog::STATUS_FAILED)
        ->and(app(SmsCredits::class)->remaining($this->customer))->toBe(10);
});

it('honours the STOP keyword register on every send path (F-2.10-005)', function (): void {
    $optOuts = app(SmsOptOutService::class);

    expect($optOuts->keywordFor('STOP'))->toBe(SmsOptOutService::ACTION_STOP)
        ->and($optOuts->keywordFor('stop please'))->toBe(SmsOptOutService::ACTION_STOP)
        ->and($optOuts->keywordFor('Unsubscribe'))->toBe(SmsOptOutService::ACTION_STOP)
        ->and($optOuts->keywordFor('START'))->toBe(SmsOptOutService::ACTION_START)
        ->and($optOuts->keywordFor('hello there'))->toBeNull();

    $optOuts->optOut($this->customer, '+1 555 0100 100');

    expect($optOuts->isOptedOut((int) $this->customer->id, '+15550100100'))->toBeTrue()
        // Formatting differences collapse to the same register row.
        ->and($optOuts->isOptedOut((int) $this->customer->id, '00 1 555 0100 100'))->toBeTrue();

    expect(fn () => app(SmsSender::class)->accept(
        customer: $this->customer,
        to: '+15550100100',
        body: 'hello',
    ))->toThrow(SmsRejection::class);

    $optOuts->optIn($this->customer, '+15550100100');

    expect($optOuts->isOptedOut((int) $this->customer->id, '+15550100100'))->toBeFalse()
        ->and(app(SmsSender::class)->accept(
            customer: $this->customer,
            to: '+15550100100',
            body: 'hello',
        )->refresh()->status)->toBe(SmsLog::STATUS_SENT);

    expect(SmsOptOut::withoutTenancy()->where('customer_id', $this->customer->id)->count())->toBe(1);
});

it('keeps opt-out registers separate per tenant (cross-tenant denial)', function (): void {
    $other = Customer::factory()->create();
    SmsGatewayConfig::factory()->create(['customer_id' => $other->id]);

    app(SmsOptOutService::class)->optOut($this->customer, '+15550100100');

    expect(app(SmsOptOutService::class)->isOptedOut((int) $other->id, '+15550100100'))->toBeFalse()
        ->and(app(SmsSender::class)->accept($other, '+15550100100', 'hi')->refresh()->status)->toBe(SmsLog::STATUS_SENT);
});

it('shortens links before counting segments and tracks the click (F-2.10-006/007)', function (): void {
    $long = 'https://example.test/'.str_repeat('x', 160);

    $log = app(SmsSender::class)->accept(
        customer: $this->customer,
        to: '+15550100100',
        body: 'Deal: '.$long,
    );

    $link = ShortLink::withoutTenancy()->where('sms_log_id', $log->id)->sole();

    expect($log->body)->toContain($link->shortUrl())
        ->and($log->body)->not->toContain($long)
        // The shortened body fits one segment; the raw one would not.
        ->and($log->segments)->toBe(1)
        ->and(app(SegmentCounter::class)->segments('Deal: '.$long))->toBe(2);

    $this->get(route('sms.short_link', ['code' => $link->code]))->assertRedirect($long);

    expect($link->refresh()->clicks_count)->toBe(1)
        ->and($link->last_clicked_at)->not->toBeNull()
        ->and($log->refresh()->clicks_count)->toBe(1);

    $this->get(route('sms.short_link', ['code' => 'nope0000']))->assertNotFound();
});

it('leaves links alone when shortening is off (F-2.10-007)', function (): void {
    $log = app(SmsSender::class)->accept(
        customer: $this->customer,
        to: '+15550100100',
        body: 'Go to https://example.test/a',
        shortenLinks: false,
    );

    expect($log->body)->toContain('https://example.test/a')
        ->and(ShortLink::withoutTenancy()->count())->toBe(0);
});

it('records the gateway message id and rejects an invalid number (F-2.10-006/008)', function (): void {
    $log = app(SmsSender::class)->accept($this->customer, '+15550100100', 'hi');

    expect($log->refresh()->status)->toBe(SmsLog::STATUS_SENT)
        ->and($log->gateway_message_id)->toBe('SM-1')
        ->and($log->sent_at)->not->toBeNull();

    expect(fn () => app(SmsSender::class)->accept($this->customer, '123', 'hi'))
        ->toThrow(SmsRejection::class);
});

it('refuses to send at all when the group forbids SMS (D-42 gate)', function (): void {
    CustomerPermission::query()->create([
        'customer_id' => $this->customer->id,
        'key' => SmsSender::PERMISSION_KEY,
        'allowed' => false,
    ]);

    expect(fn () => app(SmsSender::class)->accept($this->customer, '+15550100100', 'hi'))
        ->toThrow(SmsRejection::class);

    expect(SmsLog::withoutTenancy()->count())->toBe(0);
});

it('refuses to send with no active gateway (F-2.10-002)', function (): void {
    $this->gateway->forceFill(['is_active' => false])->save();

    expect(fn () => app(SmsSender::class)->accept($this->customer, '+15550100100', 'hi'))
        ->toThrow(SmsRejection::class);
});
