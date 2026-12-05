<?php

declare(strict_types=1);

namespace App\Services\Api\Sdk;

/**
 * One OpenAPI tag, projected into the resource class each SDK emits
 * (F-Endpoints-to-impleme-028).
 */
final readonly class SdkResource
{
    /**
     * @param  list<SdkOperation>  $operations
     */
    public function __construct(
        public string $tag,
        public string $className,
        public string $property,
        public string $module,
        public string $description,
        public array $operations,
    ) {}
}
