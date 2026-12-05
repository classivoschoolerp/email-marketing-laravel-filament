<?php

declare(strict_types=1);

namespace App\Filament\Customer\Pages;

use App\Models\Customer;
use App\Policies\ApiKeyPolicy;
use App\Services\Api\CodeSampleGenerator;
use App\Services\Api\OpenApiSpec;
use App\Services\Quota\QuotaService;
use Filament\Facades\Filament;
use Filament\Pages\Page;

/**
 * Customer-panel API documentation (spec §2.14.3, F-2.14.3-001/002).
 *
 * Self-contained, offline-safe renderer: no CDN-hosted Swagger/Scalar bundle
 * — the Blade view iterates the same OpenAPI 3.1 document that
 * /api/v1/openapi.json serves (grouped by tag, with parameter/schema tables)
 * and embeds generated cURL / PHP / JavaScript / Python samples per endpoint.
 * The raw document is linked at the top for tooling. Access follows the same
 * `api.enabled` group permission as the API keys resource.
 */
class ApiDocs extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static string $view = 'filament.customer.pages.api-docs';

    protected static ?string $slug = 'api-docs';

    protected static ?int $navigationSort = 20;

    public static function getNavigationLabel(): string
    {
        return __('api.docs.nav_title');
    }

    public function getTitle(): string
    {
        return __('api.docs.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('api.nav_group');
    }

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof Customer
            && app(QuotaService::class)->allows($user, ApiKeyPolicy::CUSTOMER_PERMISSION);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $spec = app(OpenApiSpec::class)->build();
        $samples = app(CodeSampleGenerator::class);

        $groups = [];

        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $tag = (string) ($operation['tags'][0] ?? 'Other');

                $groups[$tag][] = [
                    'method' => strtoupper((string) $method),
                    'path' => (string) $path,
                    'operation' => $operation,
                    'parameters' => $this->resolvedParameters($spec, $operation),
                    'body' => $this->bodySchema($spec, $operation),
                    'samples' => $samples->samples($spec, (string) $method, (string) $path, $operation),
                ];
            }
        }

        return [
            'spec' => $spec,
            'groups' => $groups,
            'baseUrl' => (string) ($spec['servers'][0]['url'] ?? '/api/v1'),
            'openApiUrl' => route('api.v1.openapi'),
        ];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $operation
     * @return list<array<string, mixed>>
     */
    private function resolvedParameters(array $spec, array $operation): array
    {
        $resolver = app(CodeSampleGenerator::class);
        $parameters = [];

        foreach ((array) ($operation['parameters'] ?? []) as $parameter) {
            if (isset($parameter['$ref'])) {
                $parameter = $resolver->resolveRef($spec, (string) $parameter['$ref']);
            }

            if ($parameter !== []) {
                $parameters[] = $parameter;
            }
        }

        return $parameters;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>|null
     */
    private function bodySchema(array $spec, array $operation): ?array
    {
        $schema = $operation['requestBody']['content']['application/json']['schema'] ?? null;

        if ($schema === null) {
            return null;
        }

        if (isset($schema['$ref'])) {
            $schema = app(CodeSampleGenerator::class)->resolveRef($spec, (string) $schema['$ref']);
        }

        return $schema === [] ? null : $schema;
    }
}
