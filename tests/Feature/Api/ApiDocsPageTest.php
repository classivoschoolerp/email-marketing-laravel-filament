<?php

declare(strict_types=1);

/*
 * WP-19 §2.14.3 — customer-panel API docs page rendered from the OpenAPI
 * document with embedded code samples (F-2.14.3-001/002).
 */

use App\Filament\Customer\Pages\ApiDocs;
use App\Models\Customer;
use App\Services\Api\CodeSampleGenerator;
use App\Services\Api\OpenApiSpec;
use App\Support\Tenancy\CurrentCustomer;
use Filament\Facades\Filament;

beforeEach(function (): void {
    $this->customer = Customer::factory()->create();
    $this->actingAs($this->customer, 'customer');
    Filament::setCurrentPanel(Filament::getPanel('customer'));
    app(CurrentCustomer::class)->set($this->customer);
});

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('renders the docs from the OpenAPI document with endpoints grouped by tag (F-2.14.3-001)', function (): void {
    $response = $this->get(ApiDocs::getUrl(panel: 'customer'))->assertOk();

    $response->assertSee('/lists/{uid}/subscribers', escape: false)
        ->assertSee('/campaigns/{uid}/pause-unpause', escape: false)
        ->assertSee(__('api.docs.authentication'))
        ->assertSee(route('api.v1.openapi'));
});

it('embeds cURL, PHP, JavaScript and Python samples per endpoint (F-2.14.3-002)', function (): void {
    $response = $this->get(ApiDocs::getUrl(panel: 'customer'))->assertOk();

    $response->assertSee('curl -X', escape: false)
        ->assertSee('curl_setopt', escape: false)
        ->assertSee('await fetch', escape: false)
        ->assertSee('import requests', escape: false);
});

it('generates runnable-looking samples from the spec for a body-carrying endpoint (F-2.14.3-002)', function (): void {
    $spec = app(OpenApiSpec::class)->build();
    $operation = $spec['paths']['/lists/{uid}/subscribers']['post'];

    $samples = app(CodeSampleGenerator::class)->samples($spec, 'post', '/lists/{uid}/subscribers', $operation);

    expect($samples)->toHaveKeys(['curl', 'php', 'javascript', 'python'])
        ->and($samples['curl'])->toContain('curl -X POST')->toContain('jane@example.com')
        ->and($samples['php'])->toContain("CURLOPT_CUSTOMREQUEST, 'POST'")
        ->and($samples['javascript'])->toContain("method: 'POST'")
        ->and($samples['python'])->toContain('"POST"');
});

it('is hidden without the api.enabled permission (§3.25.7)', function (): void {
    $this->customer->permissionOverrides()->create(['key' => 'api.enabled', 'allowed' => false]);

    $this->get(ApiDocs::getUrl(panel: 'customer'))->assertForbidden();
});
