<?php

declare(strict_types=1);

use App\Enums\AutomationNodeType;
use App\Enums\AutomationRunStatus;
use App\Enums\SubscriberStatus;
use App\Mail\AutomationNotificationMail;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\AutomationRunLog;
use App\Models\AutomationWebhookLog;
use App\Models\GlobalBlacklistEmail;
use App\Models\Subscriber;
use App\Models\SuppressionList;
use App\Services\Automations\Enroller;
use App\Services\Subscribers\SubscriberTagService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AutomationFixtures as Fx;

/*
 * §2.4.2 action nodes: tags (F-2.4.2-025), notify team (024), list ops
 * (027), suppression/blacklist (028), cross-automation (029), external
 * webhook + log rows (030, F-2.4.3-006).
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-08-08 10:00:00');
    $this->customer = Fx::actingAsCustomer();
    [$this->list, $this->subscriber] = Fx::listWithSubscriber($this->customer);
});

afterEach(fn () => Carbon::setTestNow());

/** Build an active manual automation around one action node. */
function actionFlow(AutomationNodeType $type, array $config): Automation
{
    return Fx::automation(test()->customer, [
        Fx::node('t1', AutomationNodeType::TriggerManual, [], ['next' => 'a1']),
        Fx::node('a1', $type, $config, ['next' => 'x1']),
        Fx::node('x1', AutomationNodeType::LogicExit, [], []),
    ]);
}

it('adds and removes tags through the tag service (F-2.4.2-025)', function (): void {
    $tags = app(SubscriberTagService::class);
    $enroller = app(Enroller::class);

    $add = actionFlow(AutomationNodeType::ActionAddTag, ['tag' => 'VIP']);
    $enroller->enter($add, $this->subscriber);

    expect($tags->tagsFor($this->subscriber))->toBe(['vip']);

    $remove = actionFlow(AutomationNodeType::ActionRemoveTag, ['tag' => 'vip']);
    $enroller->enter($remove, $this->subscriber);

    expect($tags->tagsFor($this->subscriber))->toBe([]);
});

it('queues internal team notifications with merged content (F-2.4.2-024)', function (): void {
    Mail::fake();

    $automation = actionFlow(AutomationNodeType::ActionNotifyTeam, [
        'recipients' => 'team@acme.test, ops@acme.test',
        'subject' => 'New journey contact: {EMAIL}',
        'body' => 'Contact {EMAIL} reached the notify step.',
    ]);

    app(Enroller::class)->enter($automation, $this->subscriber);

    Mail::assertQueued(AutomationNotificationMail::class, 2);
    Mail::assertQueued(AutomationNotificationMail::class, function (AutomationNotificationMail $mail): bool {
        return $mail->subjectLine === 'New journey contact: anna@example.com'
            && str_contains($mail->htmlBody, 'anna@example.com');
    });
});

it('adds, removes and moves contacts across lists (F-2.4.2-027)', function (): void {
    $target = App\Models\EmailList::factory()->create(['customer_id' => $this->customer->id]);

    // add
    app(Enroller::class)->enter(actionFlow(AutomationNodeType::ActionList, [
        'op' => 'add', 'list_id' => $target->id,
    ]), $this->subscriber);

    $clone = Subscriber::withoutTenancy()->where('list_id', $target->id)->where('email', $this->subscriber->email)->first();
    expect($clone)->not->toBeNull();

    // remove
    app(Enroller::class)->enter(actionFlow(AutomationNodeType::ActionList, [
        'op' => 'remove', 'list_id' => $target->id,
    ]), $this->subscriber);

    expect(Subscriber::withoutTenancy()->where('list_id', $target->id)->where('email', $this->subscriber->email)->exists())->toBeFalse();

    // move
    $third = App\Models\EmailList::factory()->create(['customer_id' => $this->customer->id]);

    app(Enroller::class)->enter(actionFlow(AutomationNodeType::ActionList, [
        'op' => 'move', 'list_id' => $third->id,
    ]), $this->subscriber);

    expect(Subscriber::withoutTenancy()->where('list_id', $third->id)->where('email', $this->subscriber->email)->exists())->toBeTrue()
        ->and($this->subscriber->refresh()->status)->toBe(SubscriberStatus::Moved);
});

it('adds the contact to a suppression list or the blacklist (F-2.4.2-028)', function (): void {
    $suppression = SuppressionList::query()->create([
        'customer_id' => $this->customer->id,
        'name' => 'Kill list',
    ]);

    app(Enroller::class)->enter(actionFlow(AutomationNodeType::ActionSuppress, [
        'mode' => 'suppression', 'suppression_list_id' => $suppression->id,
    ]), $this->subscriber);

    expect($suppression->emails()->where('email', $this->subscriber->email)->exists())->toBeTrue();

    app(Enroller::class)->enter(actionFlow(AutomationNodeType::ActionSuppress, [
        'mode' => 'blacklist',
    ]), $this->subscriber);

    $row = GlobalBlacklistEmail::query()->where('email', $this->subscriber->email)->first();
    expect($row)->not->toBeNull()
        ->and($row->source)->toBe(GlobalBlacklistEmail::SOURCE_AUTOMATION)
        ->and((int) $row->customer_id)->toBe($this->customer->id);
});

it('subscribes to and unsubscribes from another automation (F-2.4.2-029)', function (): void {
    $target = Fx::automation($this->customer, [
        Fx::node('t1', AutomationNodeType::TriggerManual, [], ['next' => 'd1']),
        Fx::node('d1', AutomationNodeType::LogicDelay, ['mode' => 'duration', 'value' => 1, 'unit' => 'days'], []),
    ]);

    app(Enroller::class)->enter(actionFlow(AutomationNodeType::ActionCrossAutomation, [
        'op' => 'subscribe', 'automation_id' => $target->id,
    ]), $this->subscriber);

    $targetRun = AutomationRun::withoutTenancy()->where('automation_id', $target->id)->first();
    expect($targetRun)->not->toBeNull()->and($targetRun->status)->toBe(AutomationRunStatus::Active);

    app(Enroller::class)->enter(actionFlow(AutomationNodeType::ActionCrossAutomation, [
        'op' => 'unsubscribe', 'automation_id' => $target->id,
    ]), $this->subscriber);

    expect($targetRun->refresh()->status)->toBe(AutomationRunStatus::Exited)
        ->and($targetRun->exit_reason)->toBe('cross_automation');
});

it('calls external webhooks and records success (F-2.4.2-030)', function (): void {
    Http::fake(['hooks.example.com/*' => Http::response(['ok' => true], 200)]);

    $automation = actionFlow(AutomationNodeType::ActionWebhook, [
        'url' => 'https://hooks.example.com/in',
        'payload' => '{"source":"test"}',
    ]);

    app(Enroller::class)->enter($automation, $this->subscriber);

    $log = AutomationWebhookLog::withoutTenancy()->where('automation_id', $automation->id)->first();
    expect($log)->not->toBeNull()
        ->and($log->status)->toBe(AutomationWebhookLog::STATUS_SUCCESS)
        ->and($log->status_code)->toBe(200);

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://hooks.example.com/in'
            && $request['subscriber']['email'] === 'anna@example.com'
            && $request['data']['source'] === 'test';
    });
});

it('records failed webhooks in the log + run error trail (F-2.4.3-006)', function (): void {
    Http::fake(['hooks.example.com/*' => Http::response('nope', 500)]);

    $automation = actionFlow(AutomationNodeType::ActionWebhook, [
        'url' => 'https://hooks.example.com/in',
    ]);

    app(Enroller::class)->enter($automation, $this->subscriber);

    $log = AutomationWebhookLog::withoutTenancy()->where('automation_id', $automation->id)->first();
    expect($log->status)->toBe(AutomationWebhookLog::STATUS_FAILED)
        ->and($log->status_code)->toBe(500)
        ->and($log->attempts)->toBeGreaterThanOrEqual(1);

    expect(AutomationRunLog::query()
        ->where('automation_id', $automation->id)
        ->where('action', AutomationRunLog::ACTION_ERROR)
        ->exists())->toBeTrue();

    // The journey itself still completed (fire-and-forget webhook).
    expect(AutomationRun::withoutTenancy()->where('automation_id', $automation->id)->first()->status)
        ->toBe(AutomationRunStatus::Exited);
});
