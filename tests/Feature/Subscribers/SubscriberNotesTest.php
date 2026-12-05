<?php

declare(strict_types=1);

use App\Filament\Customer\Resources\SubscriberResource;
use App\Filament\Customer\Resources\SubscriberResource\Pages\ViewSubscriber;
use App\Jobs\Subscribers\GdprEraseSubscriberJob;
use App\Models\Customer;
use App\Models\EmailList;
use App\Models\Subscriber;
use App\Support\Tenancy\CurrentCustomer;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * F-2.2.5-011 — internal notes on the subscriber profile: operator-only prose
 * that is never shown to the subscriber, and that a GDPR erasure takes with
 * everything else (D-31).
 */
beforeEach(function (): void {
    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
    Filament::setCurrentPanel(Filament::getPanel('customer'));
    app(CurrentCustomer::class)->set($this->customer);

    $this->list = EmailList::factory()->for($this->customer)->create();
    $this->subscriber = Subscriber::factory()->for($this->list, 'list')->create(['email' => 'noted@x.example']);
});

it('saves an internal note from the profile and reads it back (F-2.2.5-011)', function (): void {
    Livewire::test(ViewSubscriber::class, ['record' => $this->subscriber->getRouteKey()])
        ->fillForm(['notes' => "Called on 2026-08-10 — asked for quarterly sends only.\nEscalate to Ada."])
        ->call('saveFields')
        ->assertHasNoFormErrors();

    expect($this->subscriber->refresh()->notes)
        ->toBe("Called on 2026-08-10 — asked for quarterly sends only.\nEscalate to Ada.");

    Livewire::test(ViewSubscriber::class, ['record' => $this->subscriber->getRouteKey()])
        ->assertFormSet(['notes' => "Called on 2026-08-10 — asked for quarterly sends only.\nEscalate to Ada."]);

    $this->get(SubscriberResource::getUrl('view', ['record' => $this->subscriber], panel: 'customer'))
        ->assertOk()
        ->assertSee(__('subscribers.notes.label'));
});

it('stores an emptied note as null rather than an empty string (F-2.2.5-011)', function (): void {
    $this->subscriber->forceFill(['notes' => 'temporary'])->save();

    Livewire::test(ViewSubscriber::class, ['record' => $this->subscriber->getRouteKey()])
        ->fillForm(['notes' => ''])
        ->call('saveFields')
        ->assertHasNoFormErrors();

    expect($this->subscriber->refresh()->notes)->toBeNull();
});

it('keeps internal notes out of the subscriber JSON export and the API shape (F-2.2.5-011)', function (): void {
    $this->subscriber->forceFill(['notes' => 'Internal: do not quote this back to them.'])->save();

    $page = new ViewSubscriber;
    $page->record = $this->subscriber->refresh();

    expect($page->exportPayload())->not->toHaveKey('notes');

    $api = (new App\Http\Resources\Api\V1\SubscriberResource($this->subscriber))
        ->toArray(request());

    expect($api)->not->toHaveKey('notes');
});

it('wipes internal notes on GDPR erasure (F-2.2.5-011)', function (): void {
    $this->subscriber->forceFill(['notes' => 'Spoke to Ada about her account.'])->save();

    (new GdprEraseSubscriberJob($this->customer->id, (int) $this->subscriber->id, (string) Str::uuid()))->handle();

    expect($this->subscriber->refresh()->notes)->toBeNull();
});

it('never exposes another tenant\'s notes (F-2.2.5-011)', function (): void {
    $foreign = Subscriber::factory()->create();
    $foreign->forceFill(['notes' => 'other-tenant-secret-note'])->save();

    $this->get(SubscriberResource::getUrl('view', ['record' => $foreign], panel: 'customer'))
        ->assertNotFound();

    $this->get(SubscriberResource::getUrl('view', ['record' => $this->subscriber], panel: 'customer'))
        ->assertOk()
        ->assertDontSee('other-tenant-secret-note');
});
