<?php

declare(strict_types=1);

use App\Filament\Admin\Pages\Settings\ApiSettingsPage;
use App\Models\Customer;
use App\Models\User;
use App\Services\Settings\SettingsReader;
use App\Settings\ApiSettings;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->create(), 'admin');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

// F-3.25.7-001
it('renders the API settings page for an admin', function (): void {
    $this->get(ApiSettingsPage::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertSee(__('settings.api.title'));
});

it('denies the customer guard access to the API settings page', function (): void {
    auth('admin')->logout();
    $this->actingAs(Customer::factory()->create(), 'customer');

    $this->get(ApiSettingsPage::getUrl(panel: 'admin'))->assertRedirect();
});

it('shows the seeded API defaults', function (): void {
    Livewire::test(ApiSettingsPage::class)
        ->assertFormSet([
            'enabled' => true,
            'require_signature' => false,
            'ip_allowlist' => [],
            'ip_blocklist' => [],
            'rate_limit_per_minute' => 60,
            'rate_limit_per_hour' => 1000,
            'max_records_per_page' => 100,
            'cors_origins' => [],
            'request_logging_enabled' => false,
            'request_log_retention_days' => 30,
        ]);
});

// F-3.25.7-001 … F-3.25.7-007
it('persists API settings', function (): void {
    Livewire::test(ApiSettingsPage::class)
        ->fillForm([
            'enabled' => false,
            'require_signature' => true,
            'ip_allowlist' => ['203.0.113.0/24', '2001:db8::1'],
            'ip_blocklist' => ['198.51.100.7'],
            'rate_limit_per_minute' => 0,
            'rate_limit_per_hour' => 5000,
            'max_records_per_page' => 250,
            'cors_origins' => ['https://app.example.com', '*'],
            'request_logging_enabled' => true,
            'request_log_retention_days' => 90,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(ApiSettings::class)->refresh();

    expect($settings->enabled)->toBeFalse()
        ->and($settings->require_signature)->toBeTrue()
        ->and($settings->ip_allowlist)->toBe(['203.0.113.0/24', '2001:db8::1'])
        ->and($settings->ip_blocklist)->toBe(['198.51.100.7'])
        ->and($settings->rate_limit_per_minute)->toBe(0)
        ->and($settings->rate_limit_per_hour)->toBe(5000)
        ->and($settings->max_records_per_page)->toBe(250)
        ->and($settings->cors_origins)->toBe(['https://app.example.com', '*'])
        ->and($settings->request_logging_enabled)->toBeTrue()
        ->and($settings->request_log_retention_days)->toBe(90);
});

// F-3.25.7-003 / F-3.25.7-006 — IPs, CIDRs and origins are validated
it('rejects invalid IPs, CIDRs and CORS origins', function (): void {
    Livewire::test(ApiSettingsPage::class)
        ->fillForm([
            'ip_allowlist' => ['999.999.1.1'],
            'ip_blocklist' => ['203.0.113.0/99'],
            'cors_origins' => ['not-an-origin'],
        ])
        ->call('save')
        ->assertHasFormErrors([
            'ip_allowlist.0',
            'ip_blocklist.0',
            'cors_origins.0',
        ]);
});

// F-3.25.7-004 / F-3.25.7-005
it('rejects out-of-range API limits', function (): void {
    Livewire::test(ApiSettingsPage::class)
        ->fillForm([
            'rate_limit_per_minute' => -1,
            'max_records_per_page' => 0,
        ])
        ->call('save')
        ->assertHasFormErrors(['rate_limit_per_minute', 'max_records_per_page']);
});

it('exposes API settings through the reader without touching cors config', function (): void {
    $settings = app(ApiSettings::class);
    $settings->cors_origins = ['https://app.example.com'];
    $settings->save();

    expect(SettingsReader::api()->corsOrigins())->toBe(['https://app.example.com'])
        ->and(SettingsReader::api()->maxRecordsPerPage())->toBe(100)
        ->and(SettingsReader::api()->rateLimitPerMinute())->toBe(60)
        // config/cors.php stays untouched (stored origins only).
        ->and(config('cors.allowed_origins', ['*']))->toBe(['*']);
});
