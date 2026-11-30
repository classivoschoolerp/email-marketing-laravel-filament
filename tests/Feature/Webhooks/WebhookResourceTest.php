<?php

declare(strict_types=1);

/*
 * WP-32 §2.14.2 — the customer-panel webhook UI: register endpoint + secret
 * (F-2.14.2-001), event checkboxes (F-2.14.2-002), delivery log with
 * request/response bodies + manual replay (F-2.14.2-004), enable/disable
 * (F-2.14.2-005), and the tenant fence on every one of them.
 */

use App\Filament\Customer\Resources\WebhookResource;
use App\Filament\Customer\Resources\WebhookResource\Pages\ListWebhooks;
use App\Filament\Customer\Resources\WebhookResource\Pages\WebhookDeliveries;
use App\Models\Customer;
use App\Models\CustomerPermission;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookEvents;
use App\Support\Tenancy\CurrentCustomer;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    Http::fake(['*' => Http::response('ok', 200)]);

    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
    Filament::setCurrentPanel(Filament::getPanel('customer'));
    app(CurrentCustomer::class)->set($this->customer);
});

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('registers an endpoint with a generated HMAC secret (F-2.14.2-001)', function (): void {
    Livewire::test(WebhookResource\Pages\CreateWebhook::class)
        ->fillForm([
            'name' => 'Ops hook',
            'url' => 'https://hooks.example.test/ops',
            'events' => [WebhookEvents::SUBSCRIBER_CREATED, WebhookEvents::CAMPAIGN_SENT],
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $webhook = Webhook::withoutTenancy()->where('customer_id', $this->customer->id)->sole();

    expect($webhook->url)->toBe('https://hooks.example.test/ops')
        ->and($webhook->subscribedEvents())->toBe([WebhookEvents::SUBSCRIBER_CREATED, WebhookEvents::CAMPAIGN_SENT])
        ->and($webhook->secret)->toHaveLength(64)
        ->and($webhook->uid)->not->toBeEmpty();
});

it('requires at least one event subscription (F-2.14.2-002)', function (): void {
    Livewire::test(WebhookResource\Pages\CreateWebhook::class)
        ->fillForm([
            'name' => 'No events',
            'url' => 'https://hooks.example.test/none',
            'events' => [],
        ])
        ->call('create')
        ->assertHasFormErrors(['events']);
});

it('names the declared-but-unproduced events in the checkbox help text (F-2.14.2-002)', function (): void {
    expect(WebhookResource::eventsHelp())->toContain(WebhookEvents::FORM_SUBMITTED)
        ->and(array_keys(WebhookResource::eventOptions()))->toBe(WebhookEvents::all());
});

it('lists only the tenant\'s webhooks (cross-tenant denial)', function (): void {
    $own = Webhook::factory()->create(['customer_id' => $this->customer->id]);
    $foreign = Webhook::factory()->create();

    $this->get(WebhookResource::getUrl('index', panel: 'customer'))->assertOk();

    Livewire::test(ListWebhooks::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign]);
});

it('refuses the delivery log of another tenant\'s webhook (cross-tenant denial)', function (): void {
    $foreign = Webhook::factory()->create();

    // 404, not 403: the CustomerScope hides the row before the policy is even
    // consulted, so the page cannot resolve a record. Either way no payload
    // leaks — and the deliveries themselves stay invisible too.
    $this->get(WebhookDeliveries::getUrl(['record' => $foreign], panel: 'customer'))
        ->assertNotFound();

    expect(Webhook::query()->whereKey($foreign->id)->exists())->toBeFalse();
});

it('toggles a webhook off and on (F-2.14.2-005)', function (): void {
    $webhook = Webhook::factory()->create(['customer_id' => $this->customer->id]);

    Livewire::test(ListWebhooks::class)
        ->callTableAction('toggleActive', $webhook);

    expect($webhook->refresh()->is_active)->toBeFalse();

    Livewire::test(ListWebhooks::class)
        ->callTableAction('toggleActive', $webhook);

    expect($webhook->refresh()->is_active)->toBeTrue();
});

it('rotates the signing secret (F-2.14.2-001)', function (): void {
    $webhook = Webhook::factory()->create(['customer_id' => $this->customer->id]);
    $before = $webhook->secret;

    Livewire::test(ListWebhooks::class)
        ->callTableAction('rotateSecret', $webhook);

    expect($webhook->refresh()->secret)->not->toBe($before)->toHaveLength(64);
});

it('shows the delivery log and replays a delivery (F-2.14.2-004)', function (): void {
    $webhook = Webhook::factory()->create(['customer_id' => $this->customer->id]);

    $ids = app(WebhookDispatcher::class)->dispatch(
        (int) $this->customer->id,
        WebhookEvents::SUBSCRIBER_CREATED,
        ['email' => 'log@example.test'],
    );

    $delivery = WebhookDelivery::withoutTenancy()->findOrFail($ids[0]);

    $this->get(WebhookDeliveries::getUrl(['record' => $webhook], panel: 'customer'))->assertOk();

    Livewire::test(WebhookDeliveries::class, ['record' => $webhook->getRouteKey()])
        ->assertCanSeeTableRecords([$delivery])
        ->callTableAction('replay', $delivery);

    expect(WebhookDelivery::withoutTenancy()->where('replay_of_id', $delivery->id)->count())->toBe(1);
});

it('hides the whole module when the group forbids the API permission (D-42 gate)', function (): void {
    CustomerPermission::query()->create([
        'customer_id' => $this->customer->id,
        'key' => 'api.enabled',
        'allowed' => false,
    ]);

    expect(WebhookResource::canViewAny())->toBeFalse();

    $this->get(WebhookResource::getUrl('index', panel: 'customer'))->assertForbidden();
});
