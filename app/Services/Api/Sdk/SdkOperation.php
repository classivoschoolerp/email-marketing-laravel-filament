<?php

declare(strict_types=1);

namespace App\Services\Api\Sdk;

use Illuminate\Support\Str;

/**
 * One OpenAPI operation, reduced to the handful of facts an SDK method needs
 * (F-Endpoints-to-impleme-028).
 *
 * Nothing here is hand-maintained: every value is read out of
 * {@see \App\Services\Api\OpenApiSpec::build()}, which is itself kept in step
 * with the router by two anti-drift tests. That is the whole point — an SDK
 * that is TYPED FROM the document cannot describe an endpoint the server does
 * not serve.
 */
final readonly class SdkOperation
{
    /**
     * @param  list<string>  $pathParams  path placeholders, in path order
     */
    public function __construct(
        public string $id,
        public string $httpMethod,
        public string $path,
        public array $pathParams,
        public bool $hasBody,
        public bool $paginated,
        public string $summary,
    ) {}

    /** `listLists` — PHP and JavaScript keep the document's own name. */
    public function camelName(): string
    {
        return $this->id;
    }

    /** `list_lists` — Python is snake_case, because Python is snake_case. */
    public function snakeName(): string
    {
        return Str::snake($this->id);
    }

    /** Path placeholders as camelCase argument names. */
    public function argNames(): array
    {
        return array_map(static fn (string $param): string => Str::camel($param), $this->pathParams);
    }
}
