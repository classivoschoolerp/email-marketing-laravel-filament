<?php

declare(strict_types=1);

namespace App\Services\Api\Sdk;

/**
 * Emits the JavaScript / Node client library under `sdks/js`
 * (F-Endpoints-to-impleme-028).
 *
 * CommonJS and stdlib only: `node:crypto` for the signature and the runtime's
 * own `fetch` (Node 18+) for transport, which is overridable. No dependency
 * means no lockfile, no install step and nothing to audit.
 *
 * THIS OUTPUT IS NEVER EXECUTED HERE. This repository is PHP; there is no Node
 * in it. The generated files are asserted for structure only — see
 * `tests/Feature/Api/SdkGeneratedClientsTest.php` and the manual step in
 * `docs/e2e-checklist.md` (D-114).
 */
final class JsSdkEmitter
{
    /**
     * @param  array<string, mixed>  $spec
     * @param  list<SdkResource>  $resources
     * @return array<string, string>
     */
    public function files(array $spec, array $resources): array
    {
        $files = [
            'src/errors.js' => $this->errors(),
            'src/signer.js' => $this->signer(),
            'src/client.js' => $this->client($spec, $resources),
            'index.js' => $this->index($resources),
            'package.json' => $this->packageJson($spec),
            'README.md' => $this->readme($spec, $resources),
        ];

        foreach ($resources as $resource) {
            $files['src/resources/'.$resource->module.'.js'] = $this->resource($resource);
        }

        return $files;
    }

    private function banner(string $what): string
    {
        return "/*\n * ".SdkGenerator::GENERATED_MARKER."\n *\n"
            ." * {$what}, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the\n"
            ." * OpenAPI 3.1 document served at GET /api/v1/openapi.json.\n"
            ." * Re-generate with: php artisan emp:sdk-generate js\n */\n\n'use strict';\n\n";
    }

    private function errors(): string
    {
        $body = <<<'JS'
        /**
         * A non-2xx response, unpacked from the API's ErrorEnvelope schema:
         * {"error": {"code": "...", "message": "...", "details": {...}}}.
         */
        class EmpApiError extends Error {
            constructor(status, code, message, details) {
                super(message);
                this.name = 'EmpApiError';
                this.status = status;
                this.code = code;
                this.details = details || {};
            }

            static fromEnvelope(status, decoded) {
                const error = (decoded && decoded.error) || {};

                return new EmpApiError(
                    status,
                    error.code || 'http_error',
                    error.message || ('HTTP ' + status),
                    error.details || {}
                );
            }
        }

        module.exports = { EmpApiError };
        JS;

        return $this->banner('Error type').$body."\n";
    }

    private function signer(): string
    {
        $body = <<<'JS'
        const crypto = require('node:crypto');

        const HEADER = 'X-API-SIGNATURE';

        /**
         * RFC 3986 percent-encoding — encodeURIComponent leaves !'()* alone,
         * the server's encoder does not, and a signature that differs by one
         * byte is simply wrong.
         */
        function rfc3986(value) {
            return encodeURIComponent(String(value)).replace(
                /[!'()*]/g,
                (c) => '%' + c.charCodeAt(0).toString(16).toUpperCase()
            );
        }

        /** Nested objects use bracket notation: page[size]=10. */
        function flatten(query, prefix, pairs) {
            Object.keys(query || {}).forEach((key) => {
                const name = prefix === '' ? String(key) : prefix + '[' + key + ']';
                const value = query[key];

                if (value !== null && typeof value === 'object') {
                    flatten(value, name, pairs);
                    return;
                }

                pairs.push([rfc3986(name), rfc3986(value === null || value === undefined ? '' : value)]);
            });
        }

        /**
         * Pairs sorted bytewise by key then value. Every pair is already
         * percent-encoded to ASCII, so comparing UTF-16 code units here is the
         * same ordering the server's bytewise comparison produces.
         */
        function sortedQuery(query) {
            const pairs = [];
            flatten(query || {}, '', pairs);

            pairs.sort((a, b) => {
                if (a[0] === b[0]) {
                    return a[1] < b[1] ? -1 : (a[1] > b[1] ? 1 : 0);
                }
                return a[0] < b[0] ? -1 : 1;
            });

            return pairs.map((pair) => pair[0] + '=' + pair[1]).join('&');
        }

        /**
         * METHOD \n PATH \n SORTED-QUERY \n BODY-SHA256, exactly as the server
         * rebuilds it before comparing signatures.
         */
        function canonicalString(method, path, query, body) {
            return [
                String(method).toUpperCase(),
                '/' + String(path).replace(/^\/+/, ''),
                sortedQuery(query),
                crypto.createHash('sha256').update(body || '', 'utf8').digest('hex'),
            ].join('\n');
        }

        function sign(method, path, query, body, secret) {
            return crypto
                .createHmac('sha256', secret)
                .update(canonicalString(method, path, query, body), 'utf8')
                .digest('hex');
        }

        module.exports = { HEADER, rfc3986, sortedQuery, canonicalString, sign };
        JS;

        return $this->banner('HMAC request signer').$body."\n";
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<SdkResource>  $resources
     */
    private function client(array $spec, array $resources): string
    {
        $requires = [];
        $assignments = [];

        foreach ($resources as $resource) {
            $requires[] = "const {$resource->className} = require('./resources/{$resource->module}');";
            $assignments[] = "        this.{$resource->property} = new {$resource->className}(this);";
        }

        $body = <<<'JS'
        const { EmpApiError } = require('./errors');
        const signer = require('./signer');
        {{REQUIRES}}

        const AUTH_PAIR = 'pair';
        const AUTH_BEARER = 'bearer';
        const AUTH_HMAC = 'hmac';

        /**
         * Transport for the {{TITLE}} v1 REST API.
         *
         * Three credential modes, all three of which the server accepts:
         *
         *   'pair'   X-API-KEY + X-API-SECRET
         *   'bearer' Authorization: Bearer {public}:{secret}
         *   'hmac'   X-API-KEY + X-API-SIGNATURE — the secret never leaves
         *            this process
         *
         * Every method resolves to the decoded envelope ({ data, meta }) and
         * rejects with an EmpApiError outside 2xx.
         */
        class Client {
            constructor(config = {}) {
                this.baseUrl = String(config.baseUrl || '{{SERVER}}').replace(/\/+$/, '');
                this.publicKey = String(config.publicKey || '');
                this.secretKey = String(config.secretKey || '');
                this.auth = String(config.auth || AUTH_PAIR);
                this.timeout = Number(config.timeout || 30000);
                this.fetchImpl = config.fetch || globalThis.fetch;

                if ([AUTH_PAIR, AUTH_BEARER, AUTH_HMAC].indexOf(this.auth) === -1) {
                    throw new Error('Unknown auth mode: ' + this.auth);
                }

                if (typeof this.fetchImpl !== 'function') {
                    throw new Error('No fetch available — Node 18+, or pass { fetch }.');
                }

        {{ASSIGNMENTS}}
            }

            queryString(query) {
                const pairs = [];
                Object.keys(query || {}).forEach((key) => appendPair(pairs, String(key), query[key]));
                return pairs.join('&');
            }

            authHeaders(method, path, query, body) {
                if (this.auth === AUTH_BEARER) {
                    return { Authorization: 'Bearer ' + this.publicKey + ':' + this.secretKey };
                }

                if (this.auth === AUTH_HMAC) {
                    // The server signs its ABSOLUTE path, so the base URL's own
                    // prefix (/api/v1) belongs in the canonical string.
                    const prefix = new URL(this.baseUrl, 'http://localhost').pathname.replace(/\/+$/, '');
                    const headers = { 'X-API-KEY': this.publicKey };
                    headers[signer.HEADER] = signer.sign(method, prefix + path, query, body, this.secretKey);
                    return headers;
                }

                return { 'X-API-KEY': this.publicKey, 'X-API-SECRET': this.secretKey };
            }

            async request(method, path, query = {}, body = null) {
                const verb = String(method).toUpperCase();
                const route = '/' + String(path).replace(/^\/+/, '');
                const payload = body === null || body === undefined ? null : JSON.stringify(body);
                const qs = this.queryString(query);
                const url = this.baseUrl + route + (qs === '' ? '' : '?' + qs);

                const headers = Object.assign(
                    { Accept: 'application/json', 'User-Agent': 'emp-js-sdk' },
                    payload === null ? {} : { 'Content-Type': 'application/json' },
                    this.authHeaders(verb, route, query, payload || '')
                );

                const response = await this.fetchImpl(url, {
                    method: verb,
                    headers,
                    body: payload === null ? undefined : payload,
                });

                const text = await response.text();
                let decoded = {};

                try {
                    decoded = text === '' ? {} : JSON.parse(text);
                } catch (e) {
                    decoded = {};
                }

                if (response.status < 200 || response.status >= 300) {
                    throw EmpApiError.fromEnvelope(response.status, decoded);
                }

                return decoded;
            }

            /**
             * Walk every page of a collection endpoint and resolve to the
             * merged `data` items. The stop condition is the server's own
             * PaginationMeta: meta.pagination.total_pages.
             */
            async paginate(path, query = {}, maxPages = 0) {
                const items = [];
                let page = Math.max(1, Number((query.page && query.page.number) || 1));
                let walked = 0;

                for (;;) {
                    const scoped = Object.assign({}, query, {
                        page: Object.assign({}, query.page || {}, { number: page }),
                    });
                    const response = await this.request('GET', path, scoped);

                    (response.data || []).forEach((item) => items.push(item));

                    walked += 1;
                    const totalPages = Number(
                        (response.meta && response.meta.pagination && response.meta.pagination.total_pages) || 0
                    );

                    if (totalPages <= page || (maxPages > 0 && walked >= maxPages)) {
                        return items;
                    }

                    page += 1;
                }
            }
        }

        /** Bracket notation for nested query objects, RFC 3986 encoded. */
        function appendPair(pairs, name, value) {
            if (value === null || value === undefined) {
                return;
            }

            if (typeof value === 'object') {
                Object.keys(value).forEach((key) => appendPair(pairs, name + '[' + key + ']', value[key]));
                return;
            }

            pairs.push(signer.rfc3986(name) + '=' + signer.rfc3986(value));
        }

        module.exports = { Client, AUTH_PAIR, AUTH_BEARER, AUTH_HMAC };
        JS;

        return $this->banner('Client').str_replace(
            ['{{REQUIRES}}', '{{ASSIGNMENTS}}', '{{TITLE}}', '{{SERVER}}'],
            [
                implode("\n", $requires),
                implode("\n", $assignments),
                (string) ($spec['info']['title'] ?? 'API'),
                (string) ($spec['servers'][0]['url'] ?? '/api/v1'),
            ],
            $body,
        )."\n";
    }

    private function resource(SdkResource $resource): string
    {
        $methods = [];

        foreach ($resource->operations as $operation) {
            $args = $operation->argNames();
            $signature = $args;

            if ($operation->hasBody) {
                $signature[] = 'body';
            }

            $signature[] = 'query = {}';

            $call = "this.client.request('{$operation->httpMethod}', ".$this->pathExpression($operation).', query'
                .($operation->hasBody ? ', body' : '').')';

            $methods[] = "\n    /**\n     * {$operation->summary}.\n     *\n"
                ."     * {$operation->httpMethod} {$operation->path} (operationId: {$operation->id})\n     */\n"
                ."    async {$operation->camelName()}(".implode(', ', $signature).") {\n"
                ."        return {$call};\n    }\n";

            if ($operation->paginated) {
                $pagedArgs = array_merge($args, ['query = {}', 'maxPages = 0']);

                $methods[] = "\n    /** Every page of {$operation->id}, merged into one array. */\n"
                    ."    async {$operation->camelName()}All(".implode(', ', $pagedArgs).") {\n"
                    ."        return this.client.paginate(".$this->pathExpression($operation).", query, maxPages);\n    }\n";
            }
        }

        return $this->banner($resource->className.' resource')
            ."/** {$resource->tag} — {$resource->description} */\n"
            ."class {$resource->className} {\n"
            ."    constructor(client) {\n        this.client = client;\n    }\n"
            .implode('', $methods)
            ."}\n\nmodule.exports = {$resource->className};\n";
    }

    /** `/lists/{uid}/fields` → a template literal with encodeURIComponent. */
    private function pathExpression(SdkOperation $operation): string
    {
        if ($operation->pathParams === []) {
            return "'".$operation->path."'";
        }

        $expression = $operation->path;

        foreach ($operation->pathParams as $index => $param) {
            $expression = str_replace(
                '{'.$param.'}',
                '${encodeURIComponent('.$operation->argNames()[$index].')}',
                $expression,
            );
        }

        return '`'.$expression.'`';
    }

    /** @param list<SdkResource> $resources */
    private function index(array $resources): string
    {
        $lines = ["const { Client, AUTH_PAIR, AUTH_BEARER, AUTH_HMAC } = require('./src/client');",
            "const { EmpApiError } = require('./src/errors');",
            "const signer = require('./src/signer');",
            '',
            'module.exports = { Client, EmpApiError, signer, AUTH_PAIR, AUTH_BEARER, AUTH_HMAC };'];

        return $this->banner('Package entry point').implode("\n", $lines)."\n";
    }

    /** @param array<string, mixed> $spec */
    private function packageJson(array $spec): string
    {
        return (string) json_encode([
            'name' => '@emp/api-sdk',
            'version' => (string) ($spec['info']['version'] ?? '1.0.0'),
            'description' => 'Official JavaScript/Node client for the API v1 — GENERATED from the OpenAPI document. NOT PUBLISHED to npm.',
            'private' => true,
            'main' => 'index.js',
            'engines' => ['node' => '>=18'],
            'dependencies' => new \stdClass,
            'license' => 'UNLICENSED',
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
            $rows[] = '| `client.'.$resource->property.'` | `src/resources/'.$resource->module.'.js` | '
                .count($resource->operations).' |';
        }

        $version = (string) ($spec['info']['version'] ?? '1.0.0');
        $server = (string) ($spec['servers'][0]['url'] ?? '/api/v1');
        $banner = SdkReadme::banner('npm', 'JavaScript', $version, count($resources), $operations);
        $table = implode("\n", $rows);

        return <<<MD
        # JavaScript / Node SDK — {$spec['info']['title']} v1

        {$banner}

        ## Install from source

        No `npm install` — there is nothing to fetch. Copy this directory into
        your project (or add it as a workspace / `file:` dependency) and require
        it. It has zero dependencies and needs Node 18 or newer for the global
        `fetch`; pass your own `fetch` if you are on something older.

        ```json
        { "dependencies": { "@emp/api-sdk": "file:../sdks/js" } }
        ```

        ## Authentication

        | `auth` | Sends | Use when |
        |---|---|---|
        | `pair` (default) | `X-API-KEY` + `X-API-SECRET` | simplest |
        | `bearer` | `Authorization: Bearer {public}:{secret}` | only `Authorization` survives your proxy |
        | `hmac` | `X-API-KEY` + `X-API-SIGNATURE` | the account requires signed requests |

        The signature is a lowercase hex HMAC-SHA-256, keyed with your secret,
        over four lines joined with a newline: the upper-cased method, the
        absolute request path, the RFC 3986 encoded query sorted bytewise, and
        the hex SHA-256 of the raw body.

        ## Quick start

        ```js
        const { Client } = require('@emp/api-sdk');

        const client = new Client({
          baseUrl: '{$server}',
          publicKey: process.env.EMP_API_KEY,
          secretKey: process.env.EMP_API_SECRET,
          auth: 'hmac',
        });

        const created = await client.lists.createList({
          name: 'Newsletter',
          from_name: 'Acme',
          from_email: 'news@acme.test',
        });

        // Every page, walked with meta.pagination.
        for (const list of await client.lists.listListsAll()) {
          console.log(list.uid, list.name);
        }
        ```

        ## Errors

        ```js
        const { EmpApiError } = require('@emp/api-sdk');

        try {
          await client.lists.createList({ name: '' });
        } catch (e) {
          if (e instanceof EmpApiError) {
            e.status;   // 422
            e.code;     // "validation_failed"
            e.message;
            e.details;  // per-field messages
          }
        }
        ```

        ## Pagination

        Collections accept `page[number]` / `page[size]` and answer with
        `meta.pagination`. `client.paginate(path, query, maxPages)` walks it,
        and every collection operation has an `…All()` sibling.

        ## Resources

        | Accessor | File | Operations |
        |---|---|---|
        {$table}

        MD;
    }
}
