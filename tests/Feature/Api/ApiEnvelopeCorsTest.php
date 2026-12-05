<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 — consistent error envelope + HTTP codes
 * (F-Endpoints-to-impleme-025), CORS from ApiSettings (D-38, F-3.25.7-006),
 * pagination caps / sorting / filtering / sparse fieldsets
 * (F-Endpoints-to-impleme-024).
 */

use App\Models\EmailList;
use App\Settings\ApiSettings;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

function wp19_env_settings(callable $mutate): void
{
    $settings = app(ApiSettings::class);
    $mutate($settings);
    $settings->save();
}

it('renders 404s for unknown resources and unknown v1 paths in the envelope (F-Endpoints-to-impleme-025)', function (): void {
    $ctx = ApiTestHelpers::key();

    $this->getJson('/api/v1/lists/does-not-exist', $ctx['headers'])
        ->assertStatus(404)
        ->assertJsonStructure(['error' => ['code', 'message']])
        ->assertJsonPath('error.code', 'not_found');

    $this->getJson('/api/v1/no-such-endpoint', $ctx['headers'])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
});

it('renders 422 validation failures with field details in the envelope (F-Endpoints-to-impleme-025)', function (): void {
    $ctx = ApiTestHelpers::key();

    $this->postJson('/api/v1/lists', ['description' => 'no name'], $ctx['headers'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['name', 'from_name', 'from_email']]]);
});

it('serves CORS headers only for origins stored in ApiSettings (D-38, F-3.25.7-006)', function (): void {
    $ctx = ApiTestHelpers::key();
    wp19_env_settings(fn (ApiSettings $s) => $s->cors_origins = ['https://app.example.com']);

    $this->getJson('/api/v1/lists', $ctx['headers'] + ['Origin' => 'https://app.example.com'])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com');

    $response = $this->getJson('/api/v1/lists', $ctx['headers'] + ['Origin' => 'https://evil.example.com']);
    expect($response->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
});

it('answers preflight OPTIONS requests without credentials (D-38)', function (): void {
    wp19_env_settings(fn (ApiSettings $s) => $s->cors_origins = ['*']);

    $response = $this->call('OPTIONS', '/api/v1/lists', server: [
        'HTTP_ORIGIN' => 'https://anywhere.example.com',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    $response->assertNoContent();
    expect($response->headers->get('Access-Control-Allow-Origin'))->toBe('https://anywhere.example.com')
        ->and($response->headers->get('Access-Control-Allow-Methods'))->toContain('POST')
        ->and($response->headers->get('Access-Control-Allow-Headers'))->toContain('X-API-KEY');
});

it('adds CORS headers to error responses too (D-38)', function (): void {
    wp19_env_settings(fn (ApiSettings $s) => $s->cors_origins = ['*']);

    $this->getJson('/api/v1/lists', ['Origin' => 'https://spa.example.com'])
        ->assertStatus(401)
        ->assertHeader('Access-Control-Allow-Origin', 'https://spa.example.com');
});

it('caps page[size] at the §3.25.7 max and paginates with the documented meta (F-Endpoints-to-impleme-024)', function (): void {
    $ctx = ApiTestHelpers::key();
    wp19_env_settings(fn (ApiSettings $s) => $s->max_records_per_page = 2);

    EmailList::factory()->count(5)->create(['customer_id' => $ctx['customer']->id]);

    $this->getJson('/api/v1/lists?page[size]=50&page[number]=2', $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('meta.pagination.per_page', 2)
        ->assertJsonPath('meta.pagination.page', 2)
        ->assertJsonPath('meta.pagination.total', 5)
        ->assertJsonPath('meta.pagination.total_pages', 3)
        ->assertJsonCount(2, 'data');
});

it('sorts, filters and honours sparse fieldsets (F-Endpoints-to-impleme-024)', function (): void {
    $ctx = ApiTestHelpers::key();

    EmailList::factory()->create(['customer_id' => $ctx['customer']->id, 'name' => 'Alpha']);
    EmailList::factory()->create(['customer_id' => $ctx['customer']->id, 'name' => 'Beta']);

    $this->getJson('/api/v1/lists?sort=name', $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Alpha');

    $this->getJson('/api/v1/lists?sort=-name', $ctx['headers'])
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Beta');

    $this->getJson('/api/v1/lists?filter[name]=Beta', $ctx['headers'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Beta');

    $sparse = $this->getJson('/api/v1/lists?fields=uid,name', $ctx['headers'])->assertOk();
    $row = $sparse->json('data.0');

    expect(array_keys($row))->toBe(['uid', 'name']);
});
