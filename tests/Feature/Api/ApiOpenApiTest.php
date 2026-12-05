<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 — OpenAPI 3.1 document (F-Endpoints-to-impleme-027): served at
 * /api/v1/openapi.json and kept honest by asserting every registered v1 route
 * appears in the document's paths.
 */

use App\Services\Api\OpenApiSpec;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Support\Facades\Route;

afterEach(fn () => app(CurrentCustomer::class)->set(null));

it('serves the OpenAPI 3.1 document without credentials (F-Endpoints-to-impleme-027)', function (): void {
    $this->getJson('/api/v1/openapi.json')
        ->assertOk()
        ->assertJsonPath('openapi', '3.1.0')
        ->assertJsonStructure(['info' => ['title', 'version'], 'paths', 'components' => ['schemas', 'securitySchemes']]);
});

it('documents every registered /api/v1 route — the spec cannot drift (F-Endpoints-to-impleme-027)', function (): void {
    $spec = app(OpenApiSpec::class)->build();

    // Normalize parameter names so `{uid}` and `{subscriberUid}` compare equal.
    $normalize = fn (string $path): string => (string) preg_replace('/\{[^}]+\}/', '{}', $path);

    $documented = [];

    foreach ($spec['paths'] as $path => $operations) {
        foreach (array_keys($operations) as $method) {
            $documented[strtoupper($method).' '.$normalize((string) $path)] = true;
        }
    }

    $missing = [];

    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();

        if (! str_starts_with($uri, 'api/v1')) {
            continue;
        }

        $name = (string) $route->getName();

        // Infrastructure routes: CORS preflight + envelope-shaped catch-all.
        if (in_array($name, ['api.v1.preflight', 'api.v1.fallback'], true)) {
            continue;
        }

        $specPath = $normalize(substr($uri, strlen('api/v1')));

        foreach ($route->methods() as $method) {
            if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                continue;
            }

            if (! isset($documented[$method.' '.$specPath])) {
                $missing[] = $method.' '.$uri;
            }
        }
    }

    expect($missing)->toBe([]);
});

it('declares the envelope schemas, auth schemes and shared parameters (F-Endpoints-to-impleme-027)', function (): void {
    $spec = app(OpenApiSpec::class)->build();

    expect($spec['components']['schemas'])->toHaveKeys(['ErrorEnvelope', 'PaginationMeta', 'EmailList', 'Subscriber', 'Campaign', 'Template'])
        ->and($spec['components']['securitySchemes'])->toHaveKeys(['ApiKeyPair', 'BearerToken'])
        ->and($spec['components']['parameters'])->toHaveKeys(['PageNumber', 'PageSize', 'Sort', 'Fields'])
        ->and($spec['components']['securitySchemes']['ApiKeyPair']['description'])->toContain('HMAC-SHA-256');
});
