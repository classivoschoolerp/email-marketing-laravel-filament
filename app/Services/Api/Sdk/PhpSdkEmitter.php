<?php

declare(strict_types=1);

namespace App\Services\Api\Sdk;

/**
 * Emits the PHP client library under `sdks/php` (F-Endpoints-to-impleme-028).
 *
 * The PHP SDK is the one this repository can actually EXECUTE, so it is also
 * the one the test suite exercises end to end: `SdkGeneratedClientsTest`
 * requires this source, points it at the application's own routes through the
 * injectable transport, signs a request with the generated signer and proves a
 * real create/list round trip. The JavaScript and Python libraries are emitted
 * from the identical model but can only be asserted structurally here — see
 * their READMEs and docs/e2e-checklist.md.
 */
final class PhpSdkEmitter
{
    private const NAMESPACE = 'Emp\\Sdk';

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<SdkResource>  $resources
     * @return array<string, string>
     */
    public function files(array $spec, array $resources): array
    {
        $files = [
            'src/Client.php' => $this->client($spec, $resources),
            'src/Signer.php' => $this->signer(),
            'src/ApiException.php' => $this->exception(),
            'composer.json' => $this->composerJson(),
            'README.md' => $this->readme($spec, $resources),
        ];

        foreach ($resources as $resource) {
            $files['src/Resources/'.$resource->className.'.php'] = $this->resource($resource);
        }

        return $files;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<SdkResource>  $resources
     */
    private function client(array $spec, array $resources): string
    {
        $accessors = [];

        foreach ($resources as $resource) {
            $accessors[] = <<<PHP

                /** {$resource->tag} — {$resource->description} */
                public function {$resource->property}(): Resources\\{$resource->className}
                {
                    return \$this->resources['{$resource->property}'] ??= new Resources\\{$resource->className}(\$this);
                }
            PHP;
        }

        $version = (string) ($spec['info']['version'] ?? '1.0.0');
        $server = (string) ($spec['servers'][0]['url'] ?? '/api/v1');
        $marker = SdkGenerator::GENERATED_MARKER;

        $body = <<<'PHP'
        namespace Emp\Sdk;

        /**
         * Transport for the {{TITLE}} v1 REST API.
         *
         * Three credential modes, all three of which the server accepts:
         *
         *   'pair'   X-API-KEY + X-API-SECRET
         *   'bearer' Authorization: Bearer {public}:{secret}
         *   'hmac'   X-API-KEY + X-API-SIGNATURE, the signature being a
         *            lowercase hex HMAC-SHA-256 over
         *            "METHOD\nPATH\nSORTED-QUERY\nBODY-SHA256" keyed with the
         *            secret. Use this one when the account requires signed
         *            requests: the secret never travels over the wire.
         *
         * Responses are returned decoded, envelope and all: successful calls
         * give you ['data' => ..., 'meta' => ...]; anything outside 2xx raises
         * an ApiException carrying the server's error code, message and
         * details.
         *
         * `transport` lets you substitute the HTTP layer (tests, a PSR-18
         * client, a proxy). It receives (method, url, headers, body) and must
         * return ['status' => int, 'body' => string].
         */
        final class Client
        {
            public const VERSION = '{{VERSION}}';

            public const AUTH_PAIR = 'pair';

            public const AUTH_BEARER = 'bearer';

            public const AUTH_HMAC = 'hmac';

            private string $baseUrl;

            private string $publicKey;

            private string $secretKey;

            private string $auth;

            private int $timeout;

            /** @var callable|null */
            private $transport;

            private Signer $signer;

            /** @var array<string, object> */
            private array $resources = [];

            /**
             * @param array{
             *     base_url?: string, public_key?: string, secret_key?: string,
             *     auth?: string, timeout?: int, transport?: callable
             * } $config
             */
            public function __construct(array $config = [])
            {
                $this->baseUrl = rtrim((string) ($config['base_url'] ?? '{{SERVER}}'), '/');
                $this->publicKey = (string) ($config['public_key'] ?? '');
                $this->secretKey = (string) ($config['secret_key'] ?? '');
                $this->auth = (string) ($config['auth'] ?? self::AUTH_PAIR);
                $this->timeout = (int) ($config['timeout'] ?? 30);
                $this->transport = $config['transport'] ?? null;
                $this->signer = new Signer();

                if (! in_array($this->auth, [self::AUTH_PAIR, self::AUTH_BEARER, self::AUTH_HMAC], true)) {
                    throw new \InvalidArgumentException('Unknown auth mode: ' . $this->auth);
                }
            }

            public function signer(): Signer
            {
                return $this->signer;
            }

            public function baseUrl(): string
            {
                return $this->baseUrl;
            }

            /**
             * One API call.
             *
             * @param array<string, mixed> $query
             * @param array<string, mixed>|null $body
             * @return array<string, mixed>
             *
             * @throws ApiException
             */
            public function request(string $method, string $path, array $query = [], ?array $body = null): array
            {
                $method = strtoupper($method);
                $path = '/' . ltrim($path, '/');
                $payload = $body === null
                    ? null
                    : (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                $url = $this->baseUrl . $path;

                if ($query !== []) {
                    $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
                }

                $headers = ['Accept' => 'application/json', 'User-Agent' => 'emp-php-sdk/' . self::VERSION];

                if ($payload !== null) {
                    $headers['Content-Type'] = 'application/json';
                }

                foreach ($this->authHeaders($method, $path, $query, $payload ?? '') as $name => $value) {
                    $headers[$name] = $value;
                }

                [$status, $raw] = $this->send($method, $url, $headers, $payload);

                $decoded = $raw === '' ? [] : json_decode($raw, true);
                $decoded = is_array($decoded) ? $decoded : [];

                if ($status < 200 || $status >= 300) {
                    throw ApiException::fromEnvelope($status, $decoded);
                }

                return $decoded;
            }

            /**
             * Walk every page of a collection endpoint and return the merged
             * `data` items.
             *
             * The stop condition is the server's own PaginationMeta:
             * `meta.pagination.total_pages`. Pass $maxPages to cap the walk.
             *
             * @param array<string, mixed> $query
             * @return list<mixed>
             */
            public function paginate(string $path, array $query = [], int $maxPages = 0): array
            {
                $items = [];
                $page = max(1, (int) ($query['page']['number'] ?? 1));
                $walked = 0;

                while (true) {
                    $query['page'] = array_merge((array) ($query['page'] ?? []), ['number' => $page]);
                    $response = $this->request('GET', $path, $query);

                    foreach ((array) ($response['data'] ?? []) as $item) {
                        $items[] = $item;
                    }

                    $walked++;
                    $totalPages = (int) ($response['meta']['pagination']['total_pages'] ?? 0);

                    if ($totalPages <= $page || ($maxPages > 0 && $walked >= $maxPages)) {
                        return $items;
                    }

                    $page++;
                }
            }

            /**
             * @param array<string, mixed> $query
             * @return array<string, string>
             */
            private function authHeaders(string $method, string $path, array $query, string $body): array
            {
                if ($this->auth === self::AUTH_BEARER) {
                    return ['Authorization' => 'Bearer ' . $this->publicKey . ':' . $this->secretKey];
                }

                if ($this->auth === self::AUTH_HMAC) {
                    // The server signs its ABSOLUTE request path, so the base
                    // URL's own path prefix (/api/v1) belongs in the string.
                    $prefix = rtrim((string) parse_url($this->baseUrl, PHP_URL_PATH), '/');

                    return [
                        'X-API-KEY' => $this->publicKey,
                        Signer::HEADER => $this->signer->sign($method, $prefix . $path, $query, $body, $this->secretKey),
                    ];
                }

                return ['X-API-KEY' => $this->publicKey, 'X-API-SECRET' => $this->secretKey];
            }

            /**
             * @param array<string, string> $headers
             * @return array{0: int, 1: string}
             */
            private function send(string $method, string $url, array $headers, ?string $body): array
            {
                if ($this->transport !== null) {
                    $result = (array) ($this->transport)($method, $url, $headers, $body);

                    return [(int) ($result['status'] ?? 0), (string) ($result['body'] ?? '')];
                }

                if (! function_exists('curl_init')) {
                    throw new \RuntimeException('ext-curl is required, or supply your own "transport" callable.');
                }

                $flat = [];

                foreach ($headers as $name => $value) {
                    $flat[] = $name . ': ' . $value;
                }

                $handle = curl_init($url);
                curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);
                curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($handle, CURLOPT_TIMEOUT, $this->timeout);
                curl_setopt($handle, CURLOPT_HTTPHEADER, $flat);

                if ($body !== null) {
                    curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
                }

                $raw = curl_exec($handle);
                $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
                $error = curl_error($handle);
                curl_close($handle);

                if ($raw === false) {
                    throw new \RuntimeException('HTTP transport failed: ' . $error);
                }

                return [$status, (string) $raw];
            }
        {{ACCESSORS}}
        }
        PHP;

        return $this->banner('Client', $marker)."\n".str_replace(
            ['{{TITLE}}', '{{VERSION}}', '{{SERVER}}', '{{ACCESSORS}}'],
            [(string) ($spec['info']['title'] ?? 'API'), $version, $server, implode("\n", $accessors)],
            $body,
        )."\n";
    }

    private function signer(): string
    {
        $body = <<<'PHP'
        namespace Emp\Sdk;

        /**
         * The API's HMAC request-signature scheme.
         *
         * Canonical string, joined with "\n":
         *
         *     METHOD        uppercase HTTP verb
         *     PATH          absolute request path without query, e.g. /api/v1/lists
         *     SORTED-QUERY  RFC 3986 encoded key=value pairs sorted bytewise by
         *                   key then value and joined with "&"; "" when none.
         *                   Nested arrays use PHP bracket notation, so
         *                   page[size]=10 encodes as page%5Bsize%5D=10
         *     BODY-SHA256   lowercase hex SHA-256 of the raw body ("" hashes to
         *                   e3b0c442… — that is the value for a bodyless GET)
         *
         * The signature is the lowercase hex HMAC-SHA-256 of that string keyed
         * with the API secret, sent in X-API-SIGNATURE.
         */
        final class Signer
        {
            public const HEADER = 'X-API-SIGNATURE';

            /**
             * @param array<string, mixed> $query
             */
            public function canonicalString(string $method, string $path, array $query, string $body): string
            {
                return implode("\n", [
                    strtoupper($method),
                    '/' . ltrim($path, '/'),
                    $this->sortedQuery($query),
                    hash('sha256', $body),
                ]);
            }

            /**
             * @param array<string, mixed> $query
             */
            public function sign(string $method, string $path, array $query, string $body, string $secret): string
            {
                return hash_hmac('sha256', $this->canonicalString($method, $path, $query, $body), $secret);
            }

            /**
             * @param array<array-key, mixed> $query
             */
            private function sortedQuery(array $query): string
            {
                $pairs = [];
                $this->flatten($query, '', $pairs);

                usort($pairs, static function (array $a, array $b): int {
                    return $a[0] === $b[0] ? strcmp($a[1], $b[1]) : strcmp($a[0], $b[0]);
                });

                return implode('&', array_map(
                    static fn (array $pair): string => $pair[0] . '=' . $pair[1],
                    $pairs,
                ));
            }

            /**
             * @param array<array-key, mixed> $query
             * @param list<array{0: string, 1: string}> $pairs
             */
            private function flatten(array $query, string $prefix, array &$pairs): void
            {
                foreach ($query as $key => $value) {
                    $name = $prefix === '' ? (string) $key : $prefix . '[' . $key . ']';

                    if (is_array($value)) {
                        $this->flatten($value, $name, $pairs);

                        continue;
                    }

                    $pairs[] = [rawurlencode($name), rawurlencode((string) $value)];
                }
            }
        }
        PHP;

        return $this->banner('Signer', SdkGenerator::GENERATED_MARKER)."\n".$body."\n";
    }

    private function exception(): string
    {
        $body = <<<'PHP'
        namespace Emp\Sdk;

        /**
         * A non-2xx response, unpacked from the API's ErrorEnvelope schema:
         * {"error": {"code": "...", "message": "...", "details": {...}}}.
         *
         * `details` carries per-field validation messages on a 422.
         */
        final class ApiException extends \RuntimeException
        {
            /** @var array<string, mixed> */
            public array $details;

            public int $status;

            public string $errorCode;

            /**
             * @param array<string, mixed> $details
             */
            public function __construct(int $status, string $errorCode, string $message, array $details = [])
            {
                parent::__construct($message, $status);

                $this->status = $status;
                $this->errorCode = $errorCode;
                $this->details = $details;
            }

            /**
             * @param array<string, mixed> $decoded
             */
            public static function fromEnvelope(int $status, array $decoded): self
            {
                $error = (array) ($decoded['error'] ?? []);

                return new self(
                    $status,
                    (string) ($error['code'] ?? 'http_error'),
                    (string) ($error['message'] ?? ('HTTP ' . $status)),
                    (array) ($error['details'] ?? []),
                );
            }
        }
        PHP;

        return $this->banner('ApiException', SdkGenerator::GENERATED_MARKER)."\n".$body."\n";
    }

    private function resource(SdkResource $resource): string
    {
        $methods = [];

        foreach ($resource->operations as $operation) {
            $methods[] = $this->method($operation);

            if ($operation->paginated) {
                $methods[] = $this->paginatedMethod($operation);
            }
        }

        $body = "namespace ".self::NAMESPACE."\\Resources;\n\n"
            ."use ".self::NAMESPACE."\\Client;\n\n"
            ."/**\n * {$resource->tag} — {$resource->description}\n */\n"
            ."final class {$resource->className}\n{\n"
            ."    private Client \$client;\n\n"
            ."    public function __construct(Client \$client)\n    {\n        \$this->client = \$client;\n    }\n"
            .implode('', $methods)
            ."}\n";

        return $this->banner($resource->className.' resource', SdkGenerator::GENERATED_MARKER)."\n".$body;
    }

    private function method(SdkOperation $operation): string
    {
        $args = [];

        foreach ($operation->argNames() as $name) {
            $args[] = 'string $'.$name;
        }

        if ($operation->hasBody) {
            $args[] = 'array $body';
        }

        $args[] = 'array $query = []';

        $call = "\$this->client->request('{$operation->httpMethod}', ".$this->pathExpression($operation).', $query'
            .($operation->hasBody ? ', $body' : '').')';

        return "\n    /**\n     * {$operation->summary}.\n     *\n"
            ."     * {$operation->httpMethod} {$operation->path} (operationId: {$operation->id})\n"
            ."     *\n     * @return array<string, mixed>\n     */\n"
            ."    public function {$operation->camelName()}(".implode(', ', $args)."): array\n"
            ."    {\n        return {$call};\n    }\n";
    }

    private function paginatedMethod(SdkOperation $operation): string
    {
        $args = [];

        foreach ($operation->argNames() as $name) {
            $args[] = 'string $'.$name;
        }

        $args[] = 'array $query = []';
        $args[] = 'int $maxPages = 0';

        return "\n    /**\n     * Every page of {$operation->id}, merged into one list.\n"
            ."     *\n     * @return list<mixed>\n     */\n"
            ."    public function {$operation->camelName()}All(".implode(', ', $args)."): array\n"
            ."    {\n        return \$this->client->paginate(".$this->pathExpression($operation).", \$query, \$maxPages);\n    }\n";
    }

    /** `/lists/{uid}/fields` → `'/lists/' . rawurlencode($uid) . '/fields'`. */
    private function pathExpression(SdkOperation $operation): string
    {
        if ($operation->pathParams === []) {
            return "'".$operation->path."'";
        }

        $expression = $operation->path;

        foreach ($operation->pathParams as $param) {
            $expression = str_replace(
                '{'.$param.'}',
                "' . rawurlencode(\$".lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $param)))).") . '",
                $expression,
            );
        }

        return "'".$expression."'";
    }

    private function composerJson(): string
    {
        return (string) json_encode([
            'name' => 'emp/api-sdk',
            'description' => 'Official PHP client for the API v1 — GENERATED from the OpenAPI document. NOT PUBLISHED to Packagist.',
            'type' => 'library',
            'license' => 'proprietary',
            'require' => ['php' => '>=8.1'],
            'suggest' => ['ext-curl' => 'Needed unless you supply your own transport callable.'],
            'autoload' => ['psr-4' => ['Emp\\Sdk\\' => 'src/']],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<SdkResource>  $resources
     */
    private function readme(array $spec, array $resources): string
    {
        $rows = [];
        $operations = 0;

        foreach ($resources as $resource) {
            $operations += count($resource->operations);
            $rows[] = '| `$client->'.$resource->property.'()` | `Emp\Sdk\Resources\\'.$resource->className.'` | '
                .count($resource->operations).' |';
        }

        $version = (string) ($spec['info']['version'] ?? '1.0.0');
        $server = (string) ($spec['servers'][0]['url'] ?? '/api/v1');
        $banner = SdkReadme::banner('Packagist', 'PHP', $version, count($resources), $operations);

        return <<<MD
        # PHP SDK — {$spec['info']['title']} v1

        {$banner}

        ## Install from source

        There is no package to `composer require`. Point Composer at this
        directory with a path repository:

        ```json
        {
            "repositories": [{ "type": "path", "url": "../sdks/php" }],
            "require": { "emp/api-sdk": "*" }
        }
        ```

        …or just autoload it yourself — the library is PSR-4 under `Emp\\Sdk\\`
        in `src/`, has no runtime dependencies, and needs only `ext-curl`
        (and not even that if you supply your own transport).

        ## Authentication

        The API accepts three credential modes and so does this client:

        | `auth` | Sends | Use when |
        |---|---|---|
        | `pair` (default) | `X-API-KEY` + `X-API-SECRET` | simplest; the secret travels with every call |
        | `bearer` | `Authorization: Bearer {public}:{secret}` | your infrastructure only forwards `Authorization` |
        | `hmac` | `X-API-KEY` + `X-API-SIGNATURE` | the account requires signed requests — the secret never leaves your process |

        The HMAC signature is a lowercase hex HMAC-SHA-256, keyed with your
        secret, over these four lines joined with `\\n`:

        ```
        METHOD
        /absolute/request/path
        sorted&url=encoded&query
        sha256-hex-of-the-raw-body
        ```

        ## Quick start

        ```php
        require __DIR__ . '/src/ApiException.php';
        require __DIR__ . '/src/Signer.php';
        require __DIR__ . '/src/Client.php';
        require __DIR__ . '/src/Resources/Lists.php';

        \$client = new Emp\Sdk\Client([
            'base_url'   => '{$server}',
            'public_key' => getenv('EMP_API_KEY'),
            'secret_key' => getenv('EMP_API_SECRET'),
            'auth'       => Emp\Sdk\Client::AUTH_HMAC,
        ]);

        \$created = \$client->lists()->createList([
            'name'       => 'Newsletter',
            'from_name'  => 'Acme',
            'from_email' => 'news@acme.test',
        ]);

        // Every page of the collection, walked with meta.pagination.
        foreach (\$client->lists()->listListsAll() as \$list) {
            echo \$list['uid'], ' ', \$list['name'], PHP_EOL;
        }
        ```

        ## Errors

        Anything outside 2xx raises `Emp\Sdk\ApiException`, unpacked from the
        API's `ErrorEnvelope`:

        ```php
        try {
            \$client->lists()->createList(['name' => '']);
        } catch (Emp\Sdk\ApiException \$e) {
            \$e->status;     // 422
            \$e->errorCode;  // "validation_failed"
            \$e->getMessage();
            \$e->details;    // per-field messages
        }
        ```

        ## Pagination

        Collection endpoints accept `page[number]` and `page[size]` and answer
        with `meta.pagination`. `\$client->paginate(\$path, \$query, \$maxPages)`
        walks it for you, and every collection operation has an `…All()`
        sibling that does the same thing for that endpoint.

        ## Resources

        | Accessor | Class | Operations |
        |---|---|---|
        {$this->join($rows)}

        MD;
    }

    /** @param list<string> $rows */
    private function join(array $rows): string
    {
        return implode("\n", $rows);
    }

    private function banner(string $what, string $marker): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\n"
            ."/*\n * {$marker}\n *\n"
            ." * {$what}, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the\n"
            ." * OpenAPI 3.1 document served at GET /api/v1/openapi.json.\n"
            ." * Re-generate with: php artisan emp:sdk-generate php\n */\n";
    }
}
