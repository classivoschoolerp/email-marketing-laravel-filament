<?php

declare(strict_types=1);

/*
 * WP-32 §2.10 — SMS campaigns: index + create with sender id, merge tags and
 * the character/segment counter (F-2.10-001), scheduling with a timezone
 * (F-2.10-004), and the delivery counters (F-2.10-006).
 */

use App\Enums\ListFieldType;
use App\Filament\Customer\Resources\SmsCampaignResource;
use App\Filament\Customer\Resources\SmsCampaignResource\Pages\CreateSmsCampaign;
use App\Filament\Customer\Resources\SmsCampaignResource\Pages\ListSmsCampaigns;
use App\Filament\Customer\Resources\SmsGatewayResource;
use App\Filament\Customer\Resources\SmsLogResource;
use App\Filament\Customer\Resources\SmsLogResource\Pages\ListSmsLogs;
use App\Jobs\Sms\StartSmsCampaignJob;
use App\Models\Customer;
use App\Models\CustomerPermission;
use App\Models\EmailList;
use App\Models\ListField;
use App\Models\SmsCampaign;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Models\Subscriber;
use App\Models\SubscriberFieldValue;
use App\Services\Sms\SmsCampaignScheduler;
use App\Services\Sms\SmsOptOutService;
use App\Services\Sms\SmsRecipients;
use App\Services\Sms\SmsSender;
use App\Support\Tenancy\CurrentCustomer;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM-1'], 201)]);

    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
    Filament::setCurrentPanel(Filament::getPanel('customer'));
    app(CurrentCustomer::class)->set($this->customer);

    $this->gateway = SmsGatewayConfig::factory()->create(['customer_id' => $this->customer->id]);
});

afterEach(fn () => app(CurrentCustomer::class)->set(null));

/** @return array{0: EmailList, 1: ListField} */
function wp32_sms_list(Customer $customer): array
{
    $list = EmailList::factory()->create(['customer_id' => $customer->id]);

    $field = ListField::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $customer->id,
        'type' => ListFieldType::Phone,
        'label' => 'Mobile',
        'tag' => 'MOBILE',
    ]);

    return [$list, $field];
}

function wp32_sms_subscriber(Customer $customer, EmailList $list, ListField $field, string $number): Subscriber
{
    $subscriber = Subscriber::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $customer->id,
    ]);

    SubscriberFieldValue::query()->create([
        'subscriber_id' => $subscriber->id,
        'list_field_id' => $field->id,
        'value' => $number,
    ]);

    return $subscriber;
}

it('creates an SMS campaign from the panel with a live segment counter (F-2.10-001)', function (): void {
    [$list, $field] = wp32_sms_list($this->customer);

    Livewire::test(CreateSmsCampaign::class)
        ->fillForm([
            'name' => 'Flash sale',
            'list_id' => $list->id,
            'phone_field_id' => $field->id,
            'sms_gateway_id' => $this->gateway->id,
            'sender_id' => 'ACME',
            'body' => 'Hi {FNAME|there}, sale today!',
            'shorten_links' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $campaign = SmsCampaign::withoutTenancy()->where('customer_id', $this->customer->id)->sole();

    expect($campaign->status)->toBe(SmsCampaign::STATUS_DRAFT)
        ->and($campaign->sender_id)->toBe('ACME')
        ->and($campaign->body)->toContain('{FNAME|there}');

    // The counter shown in the form is the one the send path bills with.
    expect(SmsCampaignResource::counterText('Hi there'))->toContain('GSM7')
        ->and(SmsCampaignResource::counterText('Grüße 😀'))->toContain('UCS2');
});

it('lists only the tenant\'s campaigns, gateways and logs (cross-tenant denial)', function (): void {
    $own = SmsCampaign::factory()->create(['customer_id' => $this->customer->id]);
    $foreign = SmsCampaign::factory()->create();

    $ownLog = SmsLog::factory()->create(['customer_id' => $this->customer->id]);
    $foreignLog = SmsLog::factory()->create();

    Livewire::test(ListSmsCampaigns::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign]);

    Livewire::test(ListSmsLogs::class)
        ->assertCanSeeTableRecords([$ownLog])
        ->assertCanNotSeeTableRecords([$foreignLog]);

    $this->get(SmsCampaignResource::getUrl('edit', ['record' => $foreign], panel: 'customer'))->assertNotFound();
});

it('schedules in the campaign timezone and stores UTC (F-2.10-004)', function (): void {
    // The queue is faked so the DELAYED starter is asserted rather than run:
    // the sync driver executes delayed jobs immediately, which would send the
    // campaign the moment it was scheduled.
    Queue::fake();

    $campaign = SmsCampaign::factory()->create(['customer_id' => $this->customer->id]);
    $scheduler = app(SmsCampaignScheduler::class);

    $utc = $scheduler->toUtc('2026-09-01 09:00', 'America/New_York');

    expect($utc->toDateTimeString())->toBe('2026-09-01 13:00:00');

    $scheduler->schedule($campaign, $utc, 'America/New_York');
    $campaign->refresh();

    expect($campaign->status)->toBe(SmsCampaign::STATUS_SCHEDULED)
        ->and($campaign->scheduled_at->toDateTimeString())->toBe('2026-09-01 13:00:00')
        ->and($campaign->timezone)->toBe('America/New_York')
        ->and($scheduler->localSendTime($campaign)->format('H:i'))->toBe('09:00');

    Queue::assertPushed(StartSmsCampaignJob::class, function (StartSmsCampaignJob $job) use ($campaign, $utc): bool {
        return $job->campaignId === (int) $campaign->id
            && $job->scheduledFor === $utc->getTimestamp()
            && $job->delay !== null;
    });
});

it('picks up a due campaign with the sweep and starts it exactly once (F-2.10-004)', function (): void {
    [$list, $field] = wp32_sms_list($this->customer);
    wp32_sms_subscriber($this->customer, $list, $field, '+15550100100');

    $campaign = SmsCampaign::factory()->create([
        'customer_id' => $this->customer->id,
        'list_id' => $list->id,
        'phone_field_id' => $field->id,
        'sms_gateway_id' => $this->gateway->id,
        'body' => 'Sale!',
        'status' => SmsCampaign::STATUS_SCHEDULED,
        'scheduled_at' => Carbon::now()->subMinute(),
    ]);

    $this->artisan('sms:send')->assertSuccessful();

    $campaign->refresh();

    expect($campaign->status)->toBe(SmsCampaign::STATUS_SENT)
        ->and($campaign->recipients_total)->toBe(1)
        ->and($campaign->sent_count)->toBe(1)
        ->and(SmsLog::withoutTenancy()->where('sms_campaign_id', $campaign->id)->count())->toBe(1);

    // A second wave finds nothing to claim — no duplicate messages.
    (new StartSmsCampaignJob((int) $campaign->id))->handle(app(SmsSender::class), app(SmsRecipients::class));

    expect(SmsLog::withoutTenancy()->where('sms_campaign_id', $campaign->id)->count())->toBe(1);
});

it('skips recipients without a usable number and those who opted out (F-2.10-001/005)', function (): void {
    [$list, $field] = wp32_sms_list($this->customer);

    wp32_sms_subscriber($this->customer, $list, $field, '+15550100100');   // sendable
    wp32_sms_subscriber($this->customer, $list, $field, 'not-a-number');   // unusable
    wp32_sms_subscriber($this->customer, $list, $field, '+15550100200');   // opted out
    Subscriber::factory()->create(['list_id' => $list->id, 'customer_id' => $this->customer->id]); // no value

    app(SmsOptOutService::class)->optOut($this->customer, '+15550100200');

    $campaign = SmsCampaign::factory()->create([
        'customer_id' => $this->customer->id,
        'list_id' => $list->id,
        'phone_field_id' => $field->id,
        'sms_gateway_id' => $this->gateway->id,
        'status' => SmsCampaign::STATUS_SCHEDULED,
        'scheduled_at' => Carbon::now()->subMinute(),
    ]);

    expect(app(SmsRecipients::class)->count($campaign, app(SmsOptOutService::class)))->toBe(1);

    (new StartSmsCampaignJob((int) $campaign->id))->handle(app(SmsSender::class), app(SmsRecipients::class));

    $logs = SmsLog::withoutTenancy()->where('sms_campaign_id', $campaign->id)->get();

    expect($logs)->toHaveCount(1)
        ->and($logs->first()->to_number)->toBe('+15550100100')
        ->and($campaign->refresh()->recipients_total)->toBe(1);
});

it('renders merge tags per recipient (F-2.10-001)', function (): void {
    [$list, $field] = wp32_sms_list($this->customer);
    $subscriber = wp32_sms_subscriber($this->customer, $list, $field, '+15550100100');

    $log = app(SmsSender::class)->accept(
        customer: $this->customer,
        to: '+15550100100',
        body: 'Hi {EMAIL}, thanks!',
        subscriber: $subscriber,
    );

    expect($log->body)->toBe('Hi '.$subscriber->email.', thanks!');
});

it('ignores a stale delayed starter after the schedule moved (F-2.10-004)', function (): void {
    $campaign = SmsCampaign::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => SmsCampaign::STATUS_SCHEDULED,
        'scheduled_at' => Carbon::now()->addHour(),
    ]);

    (new StartSmsCampaignJob((int) $campaign->id, Carbon::now()->subDay()->getTimestamp()))
        ->handle(app(SmsSender::class), app(SmsRecipients::class));

    expect($campaign->refresh()->status)->toBe(SmsCampaign::STATUS_SCHEDULED);
});

it('gates every SMS resource on the sms.enabled permission (D-42)', function (): void {
    CustomerPermission::query()->create([
        'customer_id' => $this->customer->id,
        'key' => SmsSender::PERMISSION_KEY,
        'allowed' => false,
    ]);

    expect(SmsCampaignResource::canViewAny())->toBeFalse()
        ->and(SmsGatewayResource::canViewAny())->toBeFalse()
        ->and(SmsLogResource::canViewAny())->toBeFalse();

    $this->get(SmsCampaignResource::getUrl('index', panel: 'customer'))->assertForbidden();
});
