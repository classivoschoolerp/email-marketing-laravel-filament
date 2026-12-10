<?php

declare(strict_types=1);

/*
 * WP-32 §2.10 F-2.10-012 — the multichannel journey node: an `action.sms`
 * step inside the existing automations engine ("email → wait → SMS if
 * unopened"). The engine itself is untouched; only a new node type, its
 * executor and its queued job were added.
 */

use App\Enums\AutomationNodeType;
use App\Enums\AutomationRunStatus;
use App\Enums\ListFieldType;
use App\Jobs\Automations\AutomationSmsJob;
use App\Models\AutomationNode;
use App\Models\AutomationRun;
use App\Models\AutomationRunLog;
use App\Models\Customer;
use App\Models\ListField;
use App\Models\SmsGatewayConfig;
use App\Models\SmsLog;
use App\Models\SubscriberFieldValue;
use App\Services\Automations\Enroller;
use App\Services\Automations\ExecutionContext;
use App\Services\Automations\ExecutorRegistry;
use App\Services\Automations\Executors\SmsExecutor;
use App\Services\Automations\Graph;
use App\Services\Automations\GraphValidator;
use App\Services\Sms\SmsOptOutService;
use App\Services\Sms\SmsSender;
use App\Support\Queue\Queues;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AutomationFixtures as Fx;

beforeEach(function (): void {
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM-auto'], 201)]);
});

afterEach(fn () => app(CurrentCustomer::class)->set(null));

/** trigger.manual → action.sms → logic.exit, published and enrolled. */
function wp32_sms_flow(array $smsConfig = []): array
{
    $customer = Fx::actingAsCustomer();
    [$list, $subscriber] = Fx::listWithSubscriber($customer);

    $field = ListField::factory()->create([
        'list_id' => $list->id,
        'customer_id' => $customer->id,
        'type' => ListFieldType::Phone,
        'label' => 'Mobile',
        'tag' => 'MOBILE',
    ]);

    SubscriberFieldValue::query()->create([
        'subscriber_id' => $subscriber->id,
        'list_field_id' => $field->id,
        'value' => '+15550100100',
    ]);

    $gateway = SmsGatewayConfig::factory()->create(['customer_id' => $customer->id]);

    $automation = Fx::automation($customer, [
        Fx::node('t', AutomationNodeType::TriggerManual, [], ['next' => 's']),
        Fx::node('s', AutomationNodeType::ActionSms, array_merge([
            'body' => 'Hi {FNAME|there}, come back!',
        ], $smsConfig), ['next' => 'x']),
        Fx::node('x', AutomationNodeType::LogicExit),
    ]);

    return compact('customer', 'list', 'subscriber', 'field', 'gateway', 'automation');
}

it('exposes action.sms as an action node with the default branch (F-2.10-012)', function (): void {
    $type = AutomationNodeType::ActionSms;

    expect($type->value)->toBe('action.sms')
        ->and($type->isAction())->toBeTrue()
        ->and($type->isTrigger())->toBeFalse()
        ->and($type->branches())->toBe(['next'])
        ->and($type->label())->toBe(__('automations.node_type.action_sms'))
        ->and(AutomationNodeType::actions())->toContain($type)
        ->and(app(ExecutorRegistry::class)->for($type))->toBeInstanceOf(SmsExecutor::class);
});

it('requires a message body before the graph can be published (F-2.10-012)', function (): void {
    $customer = Fx::actingAsCustomer();

    $errors = app(GraphValidator::class)->validate(['nodes' => [
        Fx::node('t', AutomationNodeType::TriggerManual, [], ['next' => 's']),
        Fx::node('s', AutomationNodeType::ActionSms, [], ['next' => 'x']),
        Fx::node('x', AutomationNodeType::LogicExit),
    ]]);

    expect($errors)->not->toBe([]);
    expect(implode(' ', $errors))->toContain('body');
    expect($customer)->not->toBeNull();
});

it('sends the SMS when a contact reaches the node and continues the journey (F-2.10-012)', function (): void {
    $context = wp32_sms_flow();

    app(Enroller::class)->enter($context['automation'], $context['subscriber']);

    $log = SmsLog::withoutTenancy()->sole();

    expect($log->to_number)->toBe('+15550100100')
        ->and($log->source)->toBe(SmsLog::SOURCE_AUTOMATION)
        ->and($log->body)->toContain('come back!')
        ->and($log->status)->toBe(SmsLog::STATUS_SENT);

    // The run moved past the node rather than parking on it.
    $run = AutomationRun::withoutTenancy()->sole();

    expect($run->status->value)->toBe('exited');
});

it('queues the SMS job on the automation queue with an idempotent key (docs/ARCHITECTURE.md rules 5 + 6)', function (): void {
    // Fake ONLY the SMS job: the engine's own advance job must still run, or
    // the journey never reaches the node.
    Queue::fake([AutomationSmsJob::class]);

    $context = wp32_sms_flow();

    app(Enroller::class)->enter($context['automation'], $context['subscriber']);

    Queue::assertPushed(AutomationSmsJob::class, function (AutomationSmsJob $job): bool {
        return $job->queue === Queues::AUTOMATION
            && str_starts_with($job->idempotencyKey(), 'automation-sms:');
    });

    expect(SmsLog::withoutTenancy()->count())->toBe(0);
});

it('logs an error on the run trail when the contact has no usable number (F-2.10-012)', function (): void {
    $context = wp32_sms_flow();

    SubscriberFieldValue::query()
        ->where('subscriber_id', $context['subscriber']->id)
        ->update(['value' => 'not-a-number']);

    app(Enroller::class)->enter($context['automation'], $context['subscriber']);

    expect(SmsLog::withoutTenancy()->count())->toBe(0)
        ->and(AutomationRunLog::query()->where('action', AutomationRunLog::ACTION_ERROR)->count())->toBe(1);
});

it('honours the opt-out register from inside a journey (F-2.10-005/012)', function (): void {
    $context = wp32_sms_flow();

    app(SmsOptOutService::class)->optOut($context['customer'], '+15550100100');

    app(Enroller::class)->enter($context['automation'], $context['subscriber']);

    expect(SmsLog::withoutTenancy()->count())->toBe(0)
        ->and(AutomationRunLog::query()->where('action', AutomationRunLog::ACTION_ERROR)->count())->toBe(1);
});

it('uses the node\'s own gateway and never another tenant\'s (cross-tenant denial)', function (): void {
    $other = Customer::factory()->create();
    $foreignGateway = SmsGatewayConfig::factory()->create(['customer_id' => $other->id]);

    $context = wp32_sms_flow(['sms_gateway_id' => $foreignGateway->id]);

    app(Enroller::class)->enter($context['automation'], $context['subscriber']);

    // The foreign id resolves to nothing, so the account default is used —
    // the message is never sent through another tenant's gateway.
    $log = SmsLog::withoutTenancy()->sole();

    expect($log->sms_gateway_id)->toBe((int) $context['gateway']->id)
        ->and($log->customer_id)->toBe((int) $context['customer']->id);
});

it('sends nothing in a dry run (simulator purity)', function (): void {
    $context = wp32_sms_flow();

    $node = AutomationNode::withoutGlobalScopes()
        ->where('automation_id', $context['automation']->id)
        ->where('type', AutomationNodeType::ActionSms)
        ->sole();

    $run = AutomationRun::withoutTenancy()->create([
        'automation_id' => $context['automation']->id,
        'customer_id' => $context['customer']->id,
        'subscriber_id' => $context['subscriber']->id,
        'status' => AutomationRunStatus::Active,
        'entered_at' => now(),
    ]);

    $ctx = new ExecutionContext(
        automation: $context['automation'],
        graph: Graph::for($context['automation']),
        subscriber: $context['subscriber'],
        run: $run,
        dryRun: true,
    );

    $result = app(SmsExecutor::class)->execute($node, $ctx);

    expect($result->detail['would_send_sms'] ?? false)->toBeTrue()
        ->and(SmsLog::withoutTenancy()->count())->toBe(0);

    expect(app(SmsSender::class))->not->toBeNull();
});
