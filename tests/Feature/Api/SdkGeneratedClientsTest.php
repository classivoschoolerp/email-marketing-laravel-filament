<?php

declare(strict_types=1);

/*
 * Part 5 F-Endpoints-to-impleme-028 — the official PHP / JS / Python SDKs.
 *
 * These libraries are GENERATED FROM the OpenAPI document, so the thing worth
 * testing is not "does a method exist" for its own sake, it is that the chain
 *
 *     router  ⇄  OpenApiSpec  ⇄  sdks/{php,js,python}
 *
 * cannot break silently. ApiOpenApiTest and ApiSpecHonestyTest already pin the
 * first link in both directions; this file pins the second, the same way:
 * EVERY operationId in the document must have a method in EVERY language.
 *
 * The PHP library is additionally EXERCISED — required from source, pointed at
 * this application's own routes and made to complete a real HMAC-signed round
 * trip. JavaScript and Python cannot be executed by a PHP test runner, which
 * is stated in their READMEs and carried into docs/e2e-checklist.md (D-114).
 */

use App\Services\Api\HmacSigner;
use App\Services\Api\OpenApiSpec;
use App\Services\Api\Sdk\SdkGenerator;
use App\Services\Api\Sdk\SdkReadme;
use App\Support\Tenancy\CurrentCustomer;
use Tests\Support\ApiTestHelpers;

beforeEach(fn () => sdkPhpRequire());

afterEach(fn () => app(CurrentCustomer::class)->set(null));

/** Every operationId the document declares, in document order. */
function sdkOperationIds(): array
{
    $ids = [];

    foreach (app(OpenApiSpec::class)->build()['paths'] as $operations) {
        foreach ($operations as $operation) {
            if (isset($operation['operationId'])) {
                $ids[] = (string) $operation['operationId'];
            }
        }
    }

    return $ids;
}

/** camelCase → snake_case, written out here so the check is not the generator's own. */
function sdkSnake(string $name): string
{
    return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
}

/**
 * Generate one language into a scratch directory and return path => contents,
 * read back FROM DISK — the point is to prove the command writes files, not
 * merely that a builder returns strings. Memoised: the document is large and
 * every example below would otherwise rebuild it.
 */
function sdkGenerate(string $language): array
{
    static $cache = [];

    if (isset($cache[$language])) {
        return $cache[$language];
    }

    $root = sys_get_temp_dir().'/emp-sdk-'.$language.'-'.bin2hex(random_bytes(4));
    $generator = app(SdkGenerator::class);
    $written = $generator->write($language, $root);

    expect($written)->not->toBeEmpty();

    $files = [];

    foreach ($generator->files($language) as $relative => $ignored) {
        $path = $root.'/'.SdkGenerator::directory($language).'/'.$relative;

        expect(is_file($path))->toBeTrue();

        $files[$relative] = (string) file_get_contents($path);
    }

    return $cache[$language] = $files;
}

it('generates a complete client library for all three languages (F-Endpoints-to-impleme-028)', function (): void {
    expect(SdkGenerator::LANGUAGES)->toBe(['php', 'js', 'python']);

    $expected = [
        'php' => ['src/Client.php', 'src/Signer.php', 'src/ApiException.php', 'src/Resources/Lists.php', 'composer.json', 'README.md'],
        'js' => ['src/client.js', 'src/signer.js', 'src/errors.js', 'src/resources/lists.js', 'index.js', 'package.json', 'README.md'],
        'python' => ['emp_sdk/client.py', 'emp_sdk/signer.py', 'emp_sdk/errors.py', 'emp_sdk/resources/lists.py', 'emp_sdk/__init__.py', 'pyproject.toml', 'README.md'],
    ];

    foreach ($expected as $language => $paths) {
        $files = sdkGenerate($language);

        foreach ($paths as $path) {
            expect($files)->toHaveKey($path);
        }

        // One resource file per OpenAPI tag that carries operations, plus the
        // fixed client files. The tag count grows with the installed modules.
        expect(count($files))->toBeGreaterThan(count(app(OpenApiSpec::class)->build()['tags']));
    }
});

it('gives every operationId a method in every SDK — the anti-drift check', function (): void {
    $ids = sdkOperationIds();

    expect($ids)->not->toBeEmpty()
        ->and(count($ids))->toBe(count(array_unique($ids)));

    $php = implode("\n", sdkGenerate('php'));
    $js = implode("\n", sdkGenerate('js'));
    $python = implode("\n", sdkGenerate('python'));

    $missing = [];

    foreach ($ids as $id) {
        if (! str_contains($php, 'public function '.$id.'(')) {
            $missing[] = 'php: '.$id;
        }

        if (! str_contains($js, 'async '.$id.'(')) {
            $missing[] = 'js: '.$id;
        }

        if (! str_contains($python, 'def '.sdkSnake($id).'(')) {
            $missing[] = 'python: '.$id;
        }
    }

    expect($missing)->toBe([]);
});

it('implements all three credential modes in every SDK', function (): void {
    $php = sdkGenerate('php');
    $js = sdkGenerate('js');
    $python = sdkGenerate('python');

    // Transport + signer + error type together: that trio IS the SDK core.
    $clients = [
        'php' => $php['src/Client.php'].$php['src/Signer.php'].$php['src/ApiException.php'],
        'js' => $js['src/client.js'].$js['src/signer.js'].$js['src/errors.js'],
        'python' => $python['emp_sdk/client.py'].$python['emp_sdk/signer.py'].$python['emp_sdk/errors.py'],
    ];

    foreach ($clients as $source) {
        expect($source)->toContain(
            'X-API-KEY',            // mode 1 — key pair
            'X-API-SECRET',
            'Bearer ',              // mode 2 — bearer token
            'X-API-SIGNATURE',      // mode 3 — HMAC signature
            'hmac',
            'total_pages',          // pagination, from the server's PaginationMeta
            'details',              // the ErrorEnvelope, unpacked rather than swallowed
        );
    }

    // The JS and Python signers must be self-contained: stdlib crypto only.
    expect($js['src/signer.js'])->toContain("require('node:crypto')")
        ->and($python['emp_sdk/signer.py'])->toContain('import hmac');
});

it('emits syntactically valid PHP, and syntax-plausible JS and Python', function (): void {
    // PHP we can actually compile.
    foreach (sdkGenerate('php') as $path => $contents) {
        if (! str_ends_with($path, '.php')) {
            continue;
        }

        $file = tempnam(sys_get_temp_dir(), 'sdk').'.php';
        file_put_contents($file, $contents);

        exec('php -l '.escapeshellarg($file).' 2>&1', $output, $status);
        @unlink($file);

        expect($status)->toBe(0, $path.': '.implode(' ', $output));
    }

    // JS and Python cannot be executed here (D-114): assert balance and shape.
    $js = sdkGenerate('js')['src/client.js'];
    expect(substr_count($js, '{'))->toBe(substr_count($js, '}'))
        ->and($js)->toContain('module.exports = { Client')
        ->and($js)->not->toContain('<?php');

    $python = sdkGenerate('python')['emp_sdk/client.py'];
    expect($python)->toContain('class Client:')
        ->and($python)->toContain('def request(self, method, path, query=None, body=None):')
        // The f-strings must not nest the same quote — that is a syntax error
        // before Python 3.12 and this package claims 3.8+.
        ->and(sdkGenerate('python')['emp_sdk/resources/lists.py'])->toContain("safe=''")
        ->and(sdkGenerate('python')['emp_sdk/resources/lists.py'])->not->toContain('safe=""');
});

it('signs exactly like the server: canonical string byte for byte', function (): void {
    $signer = new Emp\Sdk\Signer;
    $server = app(HmacSigner::class);

    $cases = [
        ['GET', '/api/v1/lists', [], ''],
        ['POST', '/api/v1/lists', [], '{"name":"Newsletter"}'],
        ['GET', '/api/v1/lists', ['page' => ['number' => 2, 'size' => 10], 'sort' => '-created_at'], ''],
        ['DELETE', '/api/v1/lists/abc', ['filter' => ['status' => 'active'], 'a' => 'z', 'A' => 'z'], ''],
        ['PUT', '/api/v1/lists/x', ['q' => 'a b/c?d&e=f', 'emoji' => '都市🏙'], '{"x":"都市"}'],
    ];

    foreach ($cases as [$method, $path, $query, $body]) {
        expect($signer->canonicalString($method, $path, $query, $body))
            ->toBe($server->canonicalString($method, $path, $query, $body));

        expect($signer->sign($method, $path, $query, $body, 's3cret'))
            ->toBe($server->sign($method, $path, $query, $body, 's3cret'));
    }

    expect(Emp\Sdk\Signer::HEADER)->toBe(HmacSigner::HEADER);
});

it('completes a real HMAC-signed round trip against this application (PHP SDK)', function (): void {
    $ctx = ApiTestHelpers::key();

    $client = sdkPhpClient($this, [
        'public_key' => $ctx['key']->public_key,
        'secret_key' => $ctx['secret'],
        'auth' => Emp\Sdk\Client::AUTH_HMAC,
    ]);

    $created = $client->lists()->createList([
        'name' => 'SDK list 都市 🏙️',
        'from_name' => 'Acme',
        'from_email' => 'news@acme.test',
        'opt_in' => 'double',
    ]);

    expect($created['data']['name'])->toBe('SDK list 都市 🏙️')
        ->and($created['data']['opt_in'])->toBe('double');

    $uid = (string) $created['data']['uid'];

    // Signed GET with a query string — the part a wrong canonical string breaks.
    $index = $client->lists()->listLists(['page' => ['number' => 1, 'size' => 25], 'sort' => '-created_at']);

    expect(collect($index['data'])->pluck('uid')->all())->toContain($uid)
        ->and($index['meta']['pagination']['total'])->toBe(1);

    // Pagination walks meta.pagination rather than guessing.
    expect($client->lists()->listListsAll(['page' => ['size' => 25]]))->toHaveCount(1);

    expect($client->lists()->getList($uid)['data']['uid'])->toBe($uid);
    expect($client->lists()->deleteList($uid)['data']['deleted'])->toBeTrue();
});

it('raises the ErrorEnvelope as a typed exception (PHP SDK)', function (): void {
    $ctx = ApiTestHelpers::key();

    $client = sdkPhpClient($this, [
        'public_key' => $ctx['key']->public_key,
        'secret_key' => $ctx['secret'],
        'auth' => Emp\Sdk\Client::AUTH_HMAC,
    ]);

    try {
        $client->lists()->createList(['name' => '']);
        $this->fail('A 422 should have raised ApiException.');
    } catch (Emp\Sdk\ApiException $exception) {
        expect($exception->status)->toBe(422)
            ->and($exception->errorCode)->not->toBe('')
            ->and($exception->details)->toHaveKey('name');
    }

    // A wrong secret is rejected by the signature check, not by chance.
    $bad = sdkPhpClient($this, [
        'public_key' => $ctx['key']->public_key,
        'secret_key' => 'not-the-secret',
        'auth' => Emp\Sdk\Client::AUTH_HMAC,
    ]);

    try {
        $bad->lists()->listLists();
        $this->fail('A forged signature should have raised ApiException.');
    } catch (Emp\Sdk\ApiException $exception) {
        expect($exception->status)->toBe(401)
            ->and($exception->errorCode)->toBe('signature_invalid');
    }
});

it('authenticates with the key pair and the bearer token too (PHP SDK)', function (): void {
    $ctx = ApiTestHelpers::key();

    foreach ([Emp\Sdk\Client::AUTH_PAIR, Emp\Sdk\Client::AUTH_BEARER] as $mode) {
        $client = sdkPhpClient($this, [
            'public_key' => $ctx['key']->public_key,
            'secret_key' => $ctx['secret'],
            'auth' => $mode,
        ]);

        expect($client->lists()->listLists()['data'])->toBeArray();
    }
});

it('carries the D-114 honesty banner in every README', function (): void {
    $expectations = [
        'php' => ['Packagist', false],
        'js' => ['npm', true],
        'python' => ['PyPI', true],
    ];

    foreach ($expectations as $language => [$registry, $unexecuted]) {
        $readme = sdkGenerate($language)['README.md'];

        expect($readme)->toContain(SdkReadme::NOT_PUBLISHED)
            ->and($readme)->toContain($registry)
            ->and($readme)->toContain('GENERATED from the OpenAPI')
            ->and($readme)->toContain('emp:sdk-generate')
            // Install from source, auth, quick start — the four required sections.
            ->and($readme)->toContain('## Install from source')
            ->and($readme)->toContain('## Authentication')
            ->and($readme)->toContain('## Quick start')
            ->and($readme)->toContain('## Errors');

        // Nothing may claim a published package.
        expect($readme)->not->toContain('composer require emp/api-sdk')
            ->and($readme)->not->toContain('npm install @emp/api-sdk')
            ->and($readme)->not->toContain('pip install emp-api-sdk');

        if ($unexecuted) {
            expect($readme)->toContain(SdkReadme::NOT_EXECUTED)
                ->and($readme)->toContain('docs/e2e-checklist.md');
        }
    }

    // Every generated source file says so too, so nobody hand-edits one.
    foreach (sdkGenerate('php') as $path => $contents) {
        if (str_ends_with($path, '.md')) {
            continue;
        }

        expect($contents)->toContain('GENERATED');
    }

    // …and the manual step is actually written down (D-114).
    $checklist = (string) file_get_contents(base_path('docs/e2e-checklist.md'));

    expect($checklist)->toContain('sdks/js')
        ->and($checklist)->toContain('sdks/python');
});

it('writes nothing outside sdks/ and refuses to be pointed elsewhere', function (): void {
    foreach (SdkGenerator::LANGUAGES as $language) {
        expect(SdkGenerator::directory($language))->toBe('sdks/'.$language);

        foreach (array_keys(app(SdkGenerator::class)->files($language)) as $relative) {
            expect($relative)->not->toStartWith('/')
                ->and($relative)->not->toContain('..');
        }
    }
});

/** Absolute path to a file of the repository's checked-in PHP SDK. */
function sdkPhpPath(string $relative): string
{
    return base_path(SdkGenerator::directory('php').'/'.$relative);
}

/**
 * Load the CHECKED-IN PHP SDK from source.
 *
 * `sdks/` is deliberately outside Composer's autoload map — it is a shipped
 * artifact, not part of the application — so the test requires it exactly the
 * way a consumer without Composer would.
 */
function sdkPhpRequire(): void
{
    require_once sdkPhpPath('src/ApiException.php');
    require_once sdkPhpPath('src/Signer.php');
    require_once sdkPhpPath('src/Client.php');
    require_once sdkPhpPath('src/Resources/Lists.php');
}

/**
 * The generated PHP client, wired to this application's own HTTP kernel — a
 * real request/response cycle through the real middleware stack (auth,
 * signature verification, scopes, rate limiting), only without a socket.
 */
function sdkPhpClient(object $test, array $config): Emp\Sdk\Client
{
    $transport = static function (string $method, string $url, array $headers, ?string $body) use ($test): array {
        $parts = parse_url($url);
        $uri = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        $server = [];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;

            if (strcasecmp($name, 'Content-Type') === 0) {
                $server['CONTENT_TYPE'] = $value;
            }
        }

        $response = $test->call($method, $uri, [], [], [], $server, $body);

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent()];
    };

    return new Emp\Sdk\Client(array_merge([
        'base_url' => rtrim((string) config('app.url'), '/').'/api/v1',
        'transport' => $transport,
    ], $config));
}
