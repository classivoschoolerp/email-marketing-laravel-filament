<?php

declare(strict_types=1);

/*
 * Part 5 F-Endpoints-to-impleme-020 `POST /automations/{uid}/enroll` and
 * F-Endpoints-to-impleme-021 `POST /events`.
 *
 * Both reuse WP-21 machinery verbatim — the Enroller for enrollment (so the
 * F-2.4.2-043 re-entry rules make the endpoint duplicate-safe) and
 * AutomationEvents::normalizeInbound() + ProcessAutomationEventJob for events
 * (so D-92 namespacing is not re-implemented, and cannot be bypassed).
 */

use App\Enums\AutomationNodeType;
use App\Enums\AutomationStatus;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\EmailList;
use App\Models\Subscriber;
use App\Services\Automations\AutomationEvents;
use App\Services\Subscribers\SubscriberTagService;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;
use Tests\Support\AutomationFixtures as Fx;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

/** trigger → add tag → exit: a fired trigger leaves a visible side effect. */
function wp42_taggingFlow(AutomationNodeType $trigger, array $config, string $tag): array
{
    return [
        Fx::node('t1', $trigger, $config, ['next' => 'a1']),
        Fx::node('a1', AutomationNodeType::ActionAddTag, ['tag' => $tag], ['next' => 'x1']),
        Fx::node('x1', AutomationNodeType::LogicExit, [], []),
    ];
}

function wp42_runCount(Automation $automation): int
{
    return AutomationRun::withoutTenancy()->where('automation_id', $automation->id)->count();
}

it('enrolls a subscriber into an automation and is duplicate-safe (F-Endpoints-to-impleme-020)', function (): void {
    $ctx = ApiTestHelpers::key();
    app(CurrentCustomer::class)->set($ctx['customer']);

    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);
    $subscriber = Subscriber::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $ctx['customer']->id,
        'email' => 'jane@example.test',
    ]);

    $automation = Fx::automation($ctx['customer'], [
        Fx::node('t1', AutomationNodeType::TriggerWebhook, ['list_id' => $list->id, 'token' => 'tok'], ['next' => 'x1']),
        Fx::node('x1', AutomationNodeType::LogicExit, [], []),
    ]);

    app(CurrentCustomer::class)->set(null);

    $first = $this->postJson("/api/v1/automations/{$automation->uid}/enroll", [
        'email' => 'jane@example.test',
        'list_uid' => $list->uid,
        'payload' => ['plan' => 'pro'],
    ], $ctx['headers'])->assertCreated();

    $first->assertJsonPath('data.enrolled', true)
        ->assertJsonPath('data.reason', null)
        ->assertJsonPath('data.automation_uid', $automation->uid)
        ->assertJsonPath('data.subscriber_uid', $subscriber->uid);

    expect($first->json('data.run_uid'))->not->toBeNull()
        ->and(wp42_runCount($automation))->toBe(1);

    $run = AutomationRun::withoutTenancy()->where('automation_id', $automation->id)->sole();
    expect($run->payload)->toBe(['api' => ['plan' => 'pro']]);

    // Second identical call: the Enroller's re-entry rules refuse, and the
    // endpoint says so with 200 instead of creating a second journey.
    $this->postJson("/api/v1/automations/{$automation->uid}/enroll", [
        'subscriber_uid' => $subscriber->uid,
    ], $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.enrolled', false)
        ->assertJsonPath('data.reason', 'reentry_blocked')
        ->assertJsonPath('data.run_uid', null);

    expect(wp42_runCount($automation))->toBe(1);
});

it('refuses enrollment into a draft automation and an unknown subscriber (F-Endpoints-to-impleme-020)', function (): void {
    $ctx = ApiTestHelpers::key();
    app(CurrentCustomer::class)->set($ctx['customer']);

    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);
    Subscriber::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $ctx['customer']->id,
        'email' => 'jane@example.test',
    ]);

    $automation = Fx::automation($ctx['customer'], [
        Fx::node('t1', AutomationNodeType::TriggerWebhook, ['list_id' => $list->id, 'token' => 'tok'], ['next' => 'x1']),
        Fx::node('x1', AutomationNodeType::LogicExit, [], []),
    ], activate: false);

    Automation::withoutTenancy()->whereKey($automation->id)->update(['status' => AutomationStatus::Draft->value]);

    app(CurrentCustomer::class)->set(null);

    $this->postJson("/api/v1/automations/{$automation->uid}/enroll", [
        'email' => 'jane@example.test',
    ], $ctx['headers'])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'automation_inactive');

    expect(wp42_runCount($automation))->toBe(0);

    // Reactivate; an unknown address is a 404 envelope, not a 500.
    Automation::withoutTenancy()->whereKey($automation->id)->update(['status' => AutomationStatus::Active->value]);

    $this->postJson("/api/v1/automations/{$automation->uid}/enroll", [
        'email' => 'nobody@example.test',
    ], $ctx['headers'])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');

    // Neither identifier at all is a 422 envelope.
    $this->postJson("/api/v1/automations/{$automation->uid}/enroll", [], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
});

it('never lets a key enroll into another tenant\'s automation (tenancy fence, F-Endpoints-to-impleme-020)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    app(CurrentCustomer::class)->set($other['customer']);

    $list = EmailList::factory()->create(['customer_id' => $other['customer']->id]);
    Subscriber::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $other['customer']->id,
        'email' => 'theirs@example.test',
    ]);

    $foreign = Fx::automation($other['customer'], [
        Fx::node('t1', AutomationNodeType::TriggerWebhook, ['list_id' => $list->id, 'token' => 'tok'], ['next' => 'x1']),
        Fx::node('x1', AutomationNodeType::LogicExit, [], []),
    ]);

    app(CurrentCustomer::class)->set(null);

    $this->postJson("/api/v1/automations/{$foreign->uid}/enroll", [
        'email' => 'theirs@example.test',
    ], $mine['headers'])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');

    expect(wp42_runCount($foreign))->toBe(0);
});

it('ingests a custom event and fires the automation it feeds (F-Endpoints-to-impleme-021)', function (): void {
    $ctx = ApiTestHelpers::key();
    app(CurrentCustomer::class)->set($ctx['customer']);

    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);
    $subscriber = Subscriber::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $ctx['customer']->id,
        'email' => 'jane@example.test',
    ]);

    // form_submitted is one of the two canonical inbound names (D-92).
    $canonical = Fx::automation($ctx['customer'], wp42_taggingFlow(
        AutomationNodeType::TriggerFormSubmitted,
        ['list_id' => $list->id],
        'via-event',
    ));

    app(CurrentCustomer::class)->set(null);

    $this->postJson('/api/v1/events', [
        'event' => 'form_submitted',
        'email' => 'jane@example.test',
        'list_uid' => $list->uid,
        'properties' => ['form' => 'newsletter'],
    ], $ctx['headers'])
        ->assertStatus(202)
        ->assertJsonPath('data.event', 'form_submitted')
        ->assertJsonPath('data.canonical', true)
        ->assertJsonPath('data.subscriber_uid', $subscriber->uid)
        ->assertJsonPath('data.queued', true);

    expect(wp42_runCount($canonical))->toBe(1)
        ->and(app(SubscriberTagService::class)->has($subscriber->refresh(), 'via-event'))->toBeTrue();
});

it('namespaces a forged lifecycle event so it can never fire the subscribed trigger (D-92, F-Endpoints-to-impleme-021)', function (): void {
    $ctx = ApiTestHelpers::key();
    app(CurrentCustomer::class)->set($ctx['customer']);

    $list = EmailList::factory()->create(['customer_id' => $ctx['customer']->id]);

    $subscribedFlow = Fx::automation($ctx['customer'], wp42_taggingFlow(
        AutomationNodeType::TriggerSubscribed,
        ['list_id' => $list->id],
        'forged',
    ));

    $unsubscribedFlow = Fx::automation($ctx['customer'], wp42_taggingFlow(
        AutomationNodeType::TriggerUnsubscribed,
        ['list_id' => $list->id],
        'forged-out',
    ));

    // Created BEFORE the request, so the genuine subscribed trigger has already
    // had its chance — any later run could only come from the forged event.
    $subscriber = Subscriber::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $ctx['customer']->id,
        'email' => 'jane@example.test',
    ]);

    $baseline = wp42_runCount($subscribedFlow);

    app(CurrentCustomer::class)->set(null);

    foreach ([AutomationEvents::SUBSCRIBED, AutomationEvents::UNSUBSCRIBED] as $forged) {
        $this->postJson('/api/v1/events', [
            'event' => $forged,
            'subscriber_uid' => $subscriber->uid,
        ], $ctx['headers'])
            ->assertStatus(202)
            ->assertJsonPath('data.event', AutomationEvents::CUSTOM_PREFIX.$forged)
            ->assertJsonPath('data.canonical', false);
    }

    expect(wp42_runCount($subscribedFlow))->toBe($baseline)
        ->and(wp42_runCount($unsubscribedFlow))->toBe(0)
        ->and(app(SubscriberTagService::class)->has($subscriber->refresh(), 'forged-out'))->toBeFalse();

    // An arbitrary custom name is namespaced the same way.
    $this->postJson('/api/v1/events', [
        'event' => 'Cart_Abandoned',
        'subscriber_uid' => $subscriber->uid,
    ], $ctx['headers'])
        ->assertStatus(202)
        ->assertJsonPath('data.event', 'custom:cart_abandoned')
        ->assertJsonPath('data.canonical', false);
});

it('fences event ingestion to the key\'s tenant (tenancy fence, F-Endpoints-to-impleme-021)', function (): void {
    $mine = ApiTestHelpers::key();
    $other = ApiTestHelpers::key();

    $list = EmailList::factory()->create(['customer_id' => $other['customer']->id]);
    $foreign = Subscriber::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $other['customer']->id,
        'email' => 'theirs@example.test',
    ]);

    $this->postJson('/api/v1/events', [
        'event' => 'cart_abandoned',
        'subscriber_uid' => $foreign->uid,
    ], $mine['headers'])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');

    $this->postJson('/api/v1/events', [
        'event' => 'cart_abandoned',
        'email' => 'theirs@example.test',
    ], $mine['headers'])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});
