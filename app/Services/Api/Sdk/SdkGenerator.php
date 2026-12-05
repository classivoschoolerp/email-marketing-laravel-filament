<?php

declare(strict_types=1);

namespace App\Services\Api\Sdk;

use App\Services\Api\OpenApiSpec;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Official client libraries for API v1 (spec Part 5
 * F-Endpoints-to-impleme-028), GENERATED FROM the OpenAPI document.
 *
 * WHY GENERATED. A hand-written SDK is a second, slower copy of the API
 * surface, and the day someone adds an endpoint it starts lying. Here the
 * ONLY input is {@see OpenApiSpec::build()} — the same document served at
 * `GET /api/v1/openapi.json` — which two existing tests already pin to the
 * router in both directions. So the chain is: router ⇄ spec ⇄ SDKs, and the
 * SDK anti-drift test (every operationId has a method in every language)
 * closes the last link.
 *
 * WHAT IS GENERATED, per language:
 *  - a transport/client implementing ALL THREE credential modes the API
 *    accepts — key pair, bearer, and the HMAC signature whose canonical
 *    string is byte-for-byte {@see \App\Services\Api\HmacSigner}'s;
 *  - one resource class per OpenAPI tag, one method per operationId;
 *  - pagination that reads `meta.pagination` exactly as the PaginationMeta
 *    schema declares it;
 *  - an error type carrying `error.code`, `error.message` and `error.details`
 *    from the ErrorEnvelope schema.
 *
 * Output goes to `sdks/{php,js,python}` and NOWHERE else — never into `app/`,
 * `public/` or `vendor/`.
 */
final class SdkGenerator
{
    public const LANGUAGES = ['php', 'js', 'python'];

    /** Header stamped into every generated file so nobody hand-edits one. */
    public const GENERATED_MARKER = 'GENERATED FILE — do not edit by hand.';

    public function __construct(private readonly OpenApiSpec $spec) {}

    /** The directory an SDK is written to, relative to the repository root. */
    public static function directory(string $language): string
    {
        return 'sdks/'.$language;
    }

    /**
     * The resource model every emitter consumes.
     *
     * @return list<SdkResource>
     */
    public function resources(): array
    {
        $spec = $this->spec->build();
        $descriptions = [];

        foreach ((array) ($spec['tags'] ?? []) as $tag) {
            $descriptions[(string) $tag['name']] = (string) ($tag['description'] ?? '');
        }

        /** @var array<string, list<SdkOperation>> $byTag */
        $byTag = [];

        foreach ((array) ($spec['paths'] ?? []) as $path => $operations) {
            foreach ((array) $operations as $method => $operation) {
                if (! is_array($operation) || ! isset($operation['operationId'])) {
                    continue;
                }

                $tag = (string) (($operation['tags'][0]) ?? 'Meta');
                $byTag[$tag][] = new SdkOperation(
                    id: (string) $operation['operationId'],
                    httpMethod: strtoupper((string) $method),
                    path: (string) $path,
                    pathParams: self::pathParams((string) $path),
                    hasBody: isset($operation['requestBody']),
                    paginated: self::isPaginated($operation),
                    summary: (string) ($operation['summary'] ?? ''),
                );
            }
        }

        $resources = [];

        foreach ($byTag as $tag => $operations) {
            // Lower-case the whole tag BEFORE snake-casing: Str::snake('SMS')
            // would give "s_m_s", and nobody wants to import s_m_s.py.
            $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower((string) $tag)), '_');

            $resources[] = new SdkResource(
                tag: $tag,
                className: Str::studly($slug),
                property: Str::camel($slug),
                module: $slug,
                description: $descriptions[$tag] ?? '',
                operations: $operations,
            );
        }

        return $resources;
    }

    /**
     * Every file of one SDK, as relative path => contents.
     *
     * @return array<string, string>
     */
    public function files(string $language): array
    {
        $spec = $this->spec->build();
        $resources = $this->resources();

        return match ($language) {
            'php' => (new PhpSdkEmitter)->files($spec, $resources),
            'js' => (new JsSdkEmitter)->files($spec, $resources),
            'python' => (new PythonSdkEmitter)->files($spec, $resources),
            default => throw new RuntimeException('Unknown SDK language: '.$language),
        };
    }

    /**
     * Write one SDK under $root (the repository root) and return the relative
     * paths written, sorted.
     *
     * @return list<string>
     */
    public function write(string $language, string $root): array
    {
        $base = rtrim(str_replace('\\', '/', $root), '/').'/'.self::directory($language);

        // Regenerating must also REMOVE what the document no longer describes:
        // an orphaned resource file left behind by a renamed tag is exactly the
        // drift this whole approach exists to prevent. Guarded on the path so
        // the recursive delete can only ever touch sdks/{language}.
        if (! str_ends_with($base, '/'.self::directory($language))) {
            throw new RuntimeException('Refusing to write an SDK outside sdks/: '.$base);
        }

        $this->prune($base);

        $written = [];

        foreach ($this->files($language) as $relative => $contents) {
            $target = $base.'/'.$relative;
            $directory = dirname($target);

            if (! is_dir($directory) && ! mkdir($directory, 0o775, true) && ! is_dir($directory)) {
                throw new RuntimeException('Cannot create SDK directory: '.$directory);
            }

            file_put_contents($target, $contents);
            $written[] = self::directory($language).'/'.$relative;
        }

        sort($written);

        return $written;
    }

    /** Recursively empty one already-guarded SDK directory. */
    private function prune(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach ((array) scandir($directory) as $entry) {
            if ($entry === '.' || $entry === '..' || ! is_string($entry)) {
                continue;
            }

            $path = $directory.'/'.$entry;

            if (is_dir($path)) {
                $this->prune($path);
                @rmdir($path);

                continue;
            }

            @unlink($path);
        }
    }

    /**
     * `/lists/{uid}/subscribers/{subscriberUid}` → ['uid', 'subscriberUid'].
     *
     * @return list<string>
     */
    public static function pathParams(string $path): array
    {
        preg_match_all('/\{([^}]+)\}/', $path, $matches);

        return array_values($matches[1]);
    }

    /**
     * True when the 200 response carries the PaginationMeta envelope — which
     * is what tells an SDK the operation can be walked page by page.
     *
     * @param  array<string, mixed>  $operation
     */
    private static function isPaginated(array $operation): bool
    {
        $meta = $operation['responses']['200']['content']['application/json']['schema']['properties']['meta']['$ref'] ?? null;

        return $meta === '#/components/schemas/PaginationMeta';
    }
}
