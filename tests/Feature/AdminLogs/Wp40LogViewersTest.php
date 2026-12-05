<?php

declare(strict_types=1);

use App\Filament\Admin\Resources\ApiRequestLogResource;
use App\Filament\Admin\Resources\ApiRequestLogResource\Pages\ListApiRequestLogs;
use App\Filament\Admin\Resources\AuditLogResource;
use App\Filament\Admin\Resources\AuditLogResource\Pages\ListAuditLogs;
use App\Filament\Admin\Resources\WebhookDeliveryLogResource;
use App\Filament\Admin\Resources\WebhookDeliveryLogResource\Pages\ListWebhookDeliveryLogs;
use App\Jobs\Reports\RunAdminLogExportJob;
use App\Models\ActivityLog;
use App\Models\ApiKey;
use App\Models\ApiRequestLog;
use App\Models\Customer;
use App\Models\DeliveryServer;
use App\Models\EmailList;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Observers\ActivityLogObserver;
use App\Services\Activity\ActivityRecorder;
use App\Services\Reports\AdminLogExporter;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\AdminTestHelpers;

/*
 * §3.27 P2 log viewers (WP-40):
 *   F-3.27-009 API request logs
 *   F-3.27-010 Webhook delivery logs
 *   F-3.27-011 Audit log with before/after diff
 */

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-08-14 12:00:00', 'UTC'));

    $this->alpha = Customer::factory()->create(['email' => 'alpha@tenant.test']);
    $this->beta = Customer::factory()->create(['email' => 'beta@tenant.test']);
});

/* ==================================================================== *
 *  F-3.27-009 — API request logs
 * ==================================================================== */

it('lists api requests across tenants with status and duration filters', function (): void {
    $key = ApiKey::withoutTenancy()->create([
        'customer_id' => $this->alpha->id,
        'name' => 'Alpha key',
        'public_key' => str_repeat('k', 32),
        'secret_hash' => hash('sha256', 'secret'),
        'secret_encrypted' => 'secret',
    ]);

    $ok = ApiRequestLog::query()->create([
        'api_key_id' => $key->id,
        'customer_id' => $this->alpha->id,
        'method' => 'GET',
        'path' => '/api/v1/lists',
        'status' => 200,
        'duration_ms' => 25,
        'ip' => '1.1.1.1',
    ]);

    $slowServerError = ApiRequestLog::query()->create([
        'api_key_id' => null,
        'customer_id' => $this->beta->id,
        'method' => 'POST',
        'path' => '/api/v1/campaigns',
        'status' => 500,
        'duration_ms' => 4200,
        'ip' => '2.2.2.2',
    ]);

    $unauthenticated = ApiRequestLog::query()->create([
        'api_key_id' => null,
        'customer_id' => null,
        'method' => 'GET',
        'path' => '/api/v1/lists',
        'status' => 401,
        'duration_ms' => 3,
        'ip' => '3.3.3.3',
    ]);

    AdminTestHelpers::actingAdmin(['logs.view']);

    $this->get(ApiRequestLogResource::getUrl('index', panel: 'admin'))->assertOk();

    Livewire::test(ListApiRequestLogs::class)
        ->assertCanSeeTableRecords([$ok, $slowServerError, $unauthenticated])
        ->assertSee('Alpha key')
        ->filterTable('status_class', 'server_error')
        ->assertCanSeeTableRecords([$slowServerError])
        ->assertCanNotSeeTableRecords([$ok, $unauthenticated])
        ->resetTableFilters()
        ->filterTable('customer_id', $this->alpha->id)
        ->assertCanSeeTableRecords([$ok])
        ->assertCanNotSeeTableRecords([$slowServerError]);

    Livewire::test(ListApiRequestLogs::class, ['activeTab' => 'errors'])
        ->assertCanSeeTableRecords([$slowServerError, $unauthenticated])
        ->assertCanNotSeeTableRecords([$ok]);

    Livewire::test(ListApiRequestLogs::class, ['activeTab' => 'slow'])
        ->assertCanSeeTableRecords([$slowServerError])
        ->assertCanNotSeeTableRecords([$ok, $unauthenticated]);
});

it('denies the api request log without logs.view', function (): void {
    AdminTestHelpers::actingAdmin();

    $this->get(ApiRequestLogResource::getUrl('index', panel: 'admin'))->assertForbidden();

    expect(Gate::forUser($this->alpha)->allows('viewAny', ApiRequestLog::class))->toBeFalse();
});

/* ==================================================================== *
 *  F-3.27-010 — webhook delivery logs
 * ==================================================================== */

it('lists webhook deliveries across tenants with their bodies', function (): void {
    $webhook = Webhook::withoutTenancy()->create([
        'customer_id' => $this->alpha->id,
        'name' => 'Alpha hook',
        'url' => 'https://hooks.alpha.test/emp',
        'secret' => 'shh',
        'events' => ['subscriber.created'],
        'is_active' => true,
    ]);

    $success = WebhookDelivery::withoutTenancy()->create([
        'customer_id' => $this->alpha->id,
        'webhook_id' => $webhook->id,
        'event' => 'subscriber.created',
        'url' => $webhook->url,
        'request_body' => '{"event":"subscriber.created"}',
        'status' => WebhookDelivery::STATUS_SUCCESS,
        'response_status' => 200,
        'response_body' => 'OK',
        'attempts' => 1,
        'duration_ms' => 120,
        'delivered_at' => now(),
    ]);

    $failed = WebhookDelivery::withoutTenancy()->create([
        'customer_id' => $this->beta->id,
        'webhook_id' => $webhook->id,
        'event' => 'campaign.sent',
        'url' => 'https://hooks.beta.test/emp',
        'request_body' => '{"event":"campaign.sent"}',
        'status' => WebhookDelivery::STATUS_FAILED,
        'response_status' => 500,
        'response_body' => 'boom',
        'attempts' => 3,
        'error' => 'connection refused',
    ]);

    AdminTestHelpers::actingAdmin(['logs.view']);

    $this->get(WebhookDeliveryLogResource::getUrl('index', panel: 'admin'))->assertOk();

    Livewire::test(ListWebhookDeliveryLogs::class)
        ->assertCanSeeTableRecords([$success, $failed])
        ->assertSee('alpha@tenant.test')
        ->assertSee('beta@tenant.test')
        ->filterTable('status', WebhookDelivery::STATUS_FAILED)
        ->assertCanSeeTableRecords([$failed])
        ->assertCanNotSeeTableRecords([$success]);

    Livewire::test(ListWebhookDeliveryLogs::class, ['activeTab' => 'failed'])
        ->assertCanSeeTableRecords([$failed])
        ->assertCanNotSeeTableRecords([$success]);

    Livewire::test(ListWebhookDeliveryLogs::class)
        ->mountTableAction('inspect', $failed)
        ->assertTableActionMounted('inspect');
});

it('never lets an operator replay a customer webhook', function (): void {
    $webhook = Webhook::withoutTenancy()->create([
        'customer_id' => $this->alpha->id,
        'name' => 'Alpha hook',
        'url' => 'https://hooks.alpha.test/emp',
        'secret' => 'shh',
        'events' => ['subscriber.created'],
        'is_active' => true,
    ]);

    $delivery = WebhookDelivery::withoutTenancy()->create([
        'customer_id' => $this->alpha->id,
        'webhook_id' => $webhook->id,
        'event' => 'subscriber.created',
        'url' => $webhook->url,
        'request_body' => '{}',
        'status' => WebhookDelivery::STATUS_FAILED,
        'attempts' => 1,
    ]);

    $admin = AdminTestHelpers::actingAdmin(['logs.view']);

    expect($admin->can('view', $delivery))->toBeTrue()
        ->and($admin->can('replay', $delivery))->toBeFalse()
        ->and($admin->can('delete', $delivery))->toBeFalse();
});

it('denies the webhook delivery log without logs.view', function (): void {
    AdminTestHelpers::actingAdmin();

    $this->get(WebhookDeliveryLogResource::getUrl('index', panel: 'admin'))->assertForbidden();
});

/* ==================================================================== *
 *  F-3.27-011 — audit log with before/after diff
 * ==================================================================== */

it('records the before and after value of every changed field', function (): void {
    app(CurrentCustomer::class)->set($this->alpha);

    $list = EmailList::factory()->create([
        'customer_id' => $this->alpha->id,
        'name' => 'Original name',
    ]);

    $list->forceFill(['name' => 'Renamed list'])->save();

    $entry = ActivityLog::withoutTenancy()
        ->where('action', 'list.updated')
        ->latest('id')
        ->firstOrFail();

    expect($entry->old_values)->toBe(['name' => 'Original name'])
        ->and($entry->new_values)->toBe(['name' => 'Renamed list'])
        ->and($entry->hasDiff())->toBeTrue()
        ->and($entry->diff())->toBe([
            ['field' => 'name', 'old' => 'Original name', 'new' => 'Renamed list'],
        ]);

    // A create carries no diff — there is no "before".
    $created = ActivityLog::withoutTenancy()->where('action', 'list.created')->latest('id')->firstOrFail();

    expect($created->hasDiff())->toBeFalse()
        ->and($created->diff())->toBe([]);
});

it('never writes a credential into the audit trail', function (): void {
    app(CurrentCustomer::class)->set($this->alpha);

    $server = DeliveryServer::factory()->create([
        'customer_id' => $this->alpha->id,
        'name' => 'Relay',
        'password' => 'old-secret',
    ]);

    $server->forceFill(['password' => 'new-secret', 'name' => 'Relay 2'])->save();

    $entry = ActivityLog::withoutTenancy()
        ->where('action', 'server.updated')
        ->latest('id')
        ->firstOrFail();

    expect($entry->new_values['password'])->toBe(ActivityLogObserver::REDACTED)
        ->and($entry->old_values['password'])->toBe(ActivityLogObserver::REDACTED)
        ->and($entry->new_values['name'])->toBe('Relay 2');

    $raw = json_encode($entry->old_values).json_encode($entry->new_values);

    expect($raw)->not->toContain('old-secret')
        ->and($raw)->not->toContain('new-secret');
});

it('lists audit entries across tenants and renders the diff', function (): void {
    app(CurrentCustomer::class)->set($this->alpha);

    $recorder = app(ActivityRecorder::class);

    $withDiff = $recorder->record(
        'list.updated',
        customer: $this->alpha,
        oldValues: ['name' => 'Before', 'visible' => false],
        newValues: ['name' => 'After', 'visible' => true],
    );

    $withoutDiff = $recorder->record('campaign.sent', customer: $this->beta);

    AdminTestHelpers::actingAdmin(['logs.view']);

    $this->get(AuditLogResource::getUrl('index', panel: 'admin'))->assertOk();

    Livewire::test(ListAuditLogs::class)
        ->assertCanSeeTableRecords([$withDiff, $withoutDiff])
        ->assertSee('alpha@tenant.test')
        ->assertSee('beta@tenant.test')
        ->filterTable('customer_id', $this->alpha->id)
        ->assertCanSeeTableRecords([$withDiff])
        ->assertCanNotSeeTableRecords([$withoutDiff])
        ->resetTableFilters()
        ->filterTable('has_diff', true)
        ->assertCanSeeTableRecords([$withDiff])
        ->assertCanNotSeeTableRecords([$withoutDiff]);

    expect($withDiff->diff())->toBe([
        ['field' => 'name', 'old' => 'Before', 'new' => 'After'],
        ['field' => 'visible', 'old' => false, 'new' => true],
    ]);

    Livewire::test(ListAuditLogs::class)
        ->mountTableAction('diff', $withDiff)
        ->assertTableActionMounted('diff');
});

it('keeps the audit log read-only on both guards', function (): void {
    $entry = app(ActivityRecorder::class)->record('list.created', customer: $this->alpha);

    $admin = AdminTestHelpers::actingAdmin(['logs.view']);

    expect($admin->can('view', $entry))->toBeTrue()
        ->and($admin->can('update', $entry))->toBeFalse()
        ->and($admin->can('delete', $entry))->toBeFalse()
        ->and($admin->can('create', ActivityLog::class))->toBeFalse();

    expect(Gate::forUser($this->beta)->allows('view', $entry))->toBeFalse();
});

it('denies the audit log without logs.view', function (): void {
    AdminTestHelpers::actingAdmin();

    $this->get(AuditLogResource::getUrl('index', panel: 'admin'))->assertForbidden();
});

/* ==================================================================== *
 *  F-3.27-015 — the export registry now covers all three viewers
 * ==================================================================== */

it('exports each new log type', function (): void {
    Storage::fake('local');

    ApiRequestLog::query()->create([
        'customer_id' => $this->alpha->id,
        'method' => 'GET',
        'path' => '/api/v1/lists',
        'status' => 200,
        'duration_ms' => 12,
        'ip' => '1.1.1.1',
    ]);

    $webhook = Webhook::withoutTenancy()->create([
        'customer_id' => $this->alpha->id,
        'name' => 'Alpha hook',
        'url' => 'https://hooks.alpha.test/emp',
        'secret' => 'shh',
        'events' => ['subscriber.created'],
        'is_active' => true,
    ]);

    WebhookDelivery::withoutTenancy()->create([
        'customer_id' => $this->alpha->id,
        'webhook_id' => $webhook->id,
        'event' => 'subscriber.created',
        'url' => $webhook->url,
        'request_body' => '{}',
        'status' => WebhookDelivery::STATUS_SUCCESS,
        'response_status' => 200,
        'attempts' => 1,
    ]);

    app(ActivityRecorder::class)->record(
        'list.updated',
        customer: $this->alpha,
        oldValues: ['name' => 'Before'],
        newValues: ['name' => 'After'],
    );

    $exporter = app(AdminLogExporter::class);

    foreach (['api_requests', 'webhook_deliveries', 'audit'] as $type) {
        expect(AdminLogExporter::TYPES)->toContain($type);

        [, $rows] = $exporter->write($type, str_repeat('t', 32));

        expect($rows)->toBe(1);

        $csv = Storage::disk('local')->get(AdminLogExporter::relativePath($type, str_repeat('t', 32)));

        expect($csv)->toContain('alpha@tenant.test');
    }

    $audit = Storage::disk('local')->get(AdminLogExporter::relativePath('audit', str_repeat('t', 32)));

    expect($audit)->toContain('Before')->toContain('After');
});

it('queues the export from each viewer', function (): void {
    Queue::fake();

    $admin = AdminTestHelpers::actingAdmin(['logs.view']);

    Livewire::test(ListApiRequestLogs::class)->callTableAction('export_log');
    Livewire::test(ListWebhookDeliveryLogs::class)->callTableAction('export_log');
    Livewire::test(ListAuditLogs::class)->callTableAction('export_log');

    Queue::assertPushedOn('exports', RunAdminLogExportJob::class);
    Queue::assertPushed(RunAdminLogExportJob::class, 3);

    foreach (['api_requests', 'webhook_deliveries', 'audit'] as $type) {
        Queue::assertPushed(
            RunAdminLogExportJob::class,
            fn (RunAdminLogExportJob $job): bool => $job->type === $type && $job->userId === $admin->id,
        );
    }
});
