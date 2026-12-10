<?php

declare(strict_types=1);

/*
 * WP-32 §2.10 F-2.10-005 — the manual half of the opt-out register: adding a
 * suppression by hand (normalised the same way the inbound STOP webhook
 * normalises it) and opting a number back in.
 */

use App\Filament\Customer\Resources\SmsOptOutResource;
use App\Filament\Customer\Resources\SmsOptOutResource\Pages\ManageSmsOptOuts;
use App\Models\Customer;
use App\Models\SmsOptOut;
use App\Services\Sms\SmsOptOutService;
use App\Support\Tenancy\CurrentCustomer;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
    Filament::setCurrentPanel(Filament::getPanel('customer'));
    app(CurrentCustomer::class)->set($this->customer);
});

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('adds an opt-out by hand and normalises the number (F-2.10-005)', function (): void {
    $this->get(SmsOptOutResource::getUrl('index', panel: 'customer'))->assertOk();

    Livewire::test(ManageSmsOptOuts::class)
        ->callAction('add', data: ['phone' => '+1 (555) 010-0100'])
        ->assertHasNoActionErrors();

    $row = SmsOptOut::withoutTenancy()->where('customer_id', $this->customer->id)->sole();

    expect($row->phone)->toBe('+15550100100')
        ->and($row->status)->toBe(SmsOptOut::STATUS_OPTED_OUT)
        ->and($row->source)->toBe(SmsOptOut::SOURCE_MANUAL)
        ->and(app(SmsOptOutService::class)->isOptedOut((int) $this->customer->id, '00 1 555 0100 100'))->toBeTrue();
});

it('rejects a number that is not a phone number (F-2.10-005)', function (): void {
    Livewire::test(ManageSmsOptOuts::class)
        ->callAction('add', data: ['phone' => '12'])
        ->assertHasActionErrors(['phone']);

    expect(SmsOptOut::withoutTenancy()->count())->toBe(0);
});

it('opts a number back in from the table (F-2.10-005)', function (): void {
    app(SmsOptOutService::class)->optOut($this->customer, '+15550100100');

    $row = SmsOptOut::withoutTenancy()->sole();

    Livewire::test(ManageSmsOptOuts::class)
        ->callTableAction('optIn', $row);

    expect($row->refresh()->status)->toBe(SmsOptOut::STATUS_OPTED_IN)
        ->and(app(SmsOptOutService::class)->isOptedOut((int) $this->customer->id, '+15550100100'))->toBeFalse();
});

it('lists only the tenant\'s opt-outs (cross-tenant denial)', function (): void {
    $other = Customer::factory()->create();

    app(SmsOptOutService::class)->optOut($this->customer, '+15550100100');
    app(SmsOptOutService::class)->optOut($other, '+15550100200');

    $mine = SmsOptOut::withoutTenancy()->where('customer_id', $this->customer->id)->sole();
    $theirs = SmsOptOut::withoutTenancy()->where('customer_id', $other->id)->sole();

    Livewire::test(ManageSmsOptOuts::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);
});
