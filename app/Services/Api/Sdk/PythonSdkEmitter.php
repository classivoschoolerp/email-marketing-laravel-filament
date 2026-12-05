<?php

declare(strict_types=1);

namespace App\Services\Api\Sdk;

/**
 * Emits the Python client library under `sdks/python`
 * (F-Endpoints-to-impleme-028).
 *
 * Standard library only — `urllib.request`, `hmac`, `hashlib`, `json` — so the
 * package installs from source with no dependency resolution at all. A
 * `transport` callable replaces the HTTP layer for people who would rather use
 * `requests` or `httpx`.
 *
 * THIS OUTPUT IS NEVER EXECUTED HERE. This repository is PHP; there is no
 * Python interpreter in the test path. The generated files are asserted for
 * structure only — see `tests/Feature/Api/SdkGeneratedClientsTest.php` and the
 * manual step in `docs/e2e-checklist.md` (D-114).
 */
final class PythonSdkEmitter
{
    /**
     * @param  array<string, mixed>  $spec
     * @param  list<SdkResource>  $resources
     * @return array<string, string>
     */
    public function files(array $spec, array $resources): array
    {
        $files = [
            'emp_sdk/__init__.py' => $this->init($spec),
            'emp_sdk/errors.py' => $this->errors(),
            'emp_sdk/signer.py' => $this->signer(),
            'emp_sdk/client.py' => $this->client($spec, $resources),
            'emp_sdk/resources/__init__.py' => $this->resourcesInit($resources),
            'pyproject.toml' => $this->pyproject($spec),
            'README.md' => $this->readme($spec, $resources),
        ];

        foreach ($resources as $resource) {
            $files['emp_sdk/resources/'.$resource->module.'.py'] = $this->resource($resource);
        }

        return $files;
    }

    private function banner(string $what): string
    {
        // Backslashes are doubled: a lone \S in a Python docstring is an
        // invalid escape sequence and warns from 3.12 on.
        return '"""'."\n".SdkGenerator::GENERATED_MARKER."\n\n"
            ."{$what}, emitted by App\\\\Services\\\\Api\\\\Sdk\\\\SdkGenerator from the\n"
            ."OpenAPI 3.1 document served at GET /api/v1/openapi.json.\n"
            ."Re-generate with: php artisan emp:sdk-generate python\n".'"""'."\n\n";
    }

    /** @param array<string, mixed> $spec */
    private function init(array $spec): string
    {
        $version = (string) ($spec['info']['version'] ?? '1.0.0');

        return $this->banner('Package entry point')
            ."from .client import Client, AUTH_PAIR, AUTH_BEARER, AUTH_HMAC\n"
            ."from .errors import ApiError\n"
            ."from . import signer\n\n"
            ."__version__ = \"{$version}\"\n"
            ."__all__ = [\"Client\", \"ApiError\", \"signer\", \"AUTH_PAIR\", \"AUTH_BEARER\", \"AUTH_HMAC\"]\n";
    }

    private function errors(): string
    {
        $body = <<<'PY'
        class ApiError(Exception):
            """A non-2xx response, unpacked from the API's ErrorEnvelope schema:

            {"error": {"code": "...", "message": "...", "details": {...}}}
            """

            def __init__(self, status, code, message, details=None):
                super().__init__(message)
                self.status = status
                self.code = code
                self.message = message
                self.details = details or {}

            @classmethod
            def from_envelope(cls, status, decoded):
                error = (decoded or {}).get("error") or {}

                return cls(
                    status,
                    error.get("code", "http_error"),
                    error.get("message", "HTTP {}".format(status)),
                    error.get("details") or {},
                )
        PY;

        return $this->banner('Error type').$body."\n";
    }

    private function signer(): string
    {
        $body = <<<'PY'
        import hashlib
        import hmac
        from urllib.parse import quote

        HEADER = "X-API-SIGNATURE"


        def rfc3986(value):
            """Percent-encode everything outside the unreserved set, which is what
            the server's encoder does."""
            return quote(str(value), safe="")


        def _flatten(query, prefix, pairs):
            """Nested dicts use bracket notation: page[size]=10."""
            for key, value in (query or {}).items():
                name = str(key) if prefix == "" else "{}[{}]".format(prefix, key)

                if isinstance(value, dict):
                    _flatten(value, name, pairs)
                    continue

                pairs.append((rfc3986(name), rfc3986("" if value is None else value)))


        def sorted_query(query):
            """Pairs sorted bytewise by key then value.

            Every pair is already percent-encoded to ASCII, so Python's ordering
            is the same one the server's bytewise comparison produces.
            """
            pairs = []
            _flatten(query or {}, "", pairs)
            pairs.sort()

            return "&".join("{}={}".format(key, value) for key, value in pairs)


        def canonical_string(method, path, query, body):
            """METHOD \\n PATH \\n SORTED-QUERY \\n BODY-SHA256, exactly as the
            server rebuilds it before comparing signatures."""
            raw = body.encode("utf-8") if isinstance(body, str) else (body or b"")

            return "\n".join([
                str(method).upper(),
                "/" + str(path).lstrip("/"),
                sorted_query(query),
                hashlib.sha256(raw).hexdigest(),
            ])


        def sign(method, path, query, body, secret):
            return hmac.new(
                secret.encode("utf-8"),
                canonical_string(method, path, query, body).encode("utf-8"),
                hashlib.sha256,
            ).hexdigest()
        PY;

        return $this->banner('HMAC request signer').$body."\n";
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<SdkResource>  $resources
     */
    private function client(array $spec, array $resources): string
    {
        $imports = [];
        $assignments = [];

        foreach ($resources as $resource) {
            $imports[] = "from .resources.{$resource->module} import {$resource->className}";
            $assignments[] = "        self.{$resource->property} = {$resource->className}(self)";
        }

        $body = <<<'PY'
        import json
        from urllib.error import HTTPError
        from urllib.parse import urlparse
        from urllib.request import Request, urlopen

        from . import signer
        from .errors import ApiError
        {{IMPORTS}}

        AUTH_PAIR = "pair"
        AUTH_BEARER = "bearer"
        AUTH_HMAC = "hmac"


        class Client:
            """Transport for the {{TITLE}} v1 REST API.

            Three credential modes, all three of which the server accepts:

                "pair"    X-API-KEY + X-API-SECRET
                "bearer"  Authorization: Bearer {public}:{secret}
                "hmac"    X-API-KEY + X-API-SIGNATURE — the secret never leaves
                          this process

            Every method returns the decoded envelope ({"data": ..., "meta": ...})
            and raises ApiError outside 2xx.

            Pass ``transport`` to replace the HTTP layer; it receives
            (method, url, headers, body) and must return (status, text).
            """

            def __init__(
                self,
                base_url="{{SERVER}}",
                public_key="",
                secret_key="",
                auth=AUTH_PAIR,
                timeout=30,
                transport=None,
            ):
                if auth not in (AUTH_PAIR, AUTH_BEARER, AUTH_HMAC):
                    raise ValueError("Unknown auth mode: {}".format(auth))

                self.base_url = str(base_url).rstrip("/")
                self.public_key = public_key or ""
                self.secret_key = secret_key or ""
                self.auth = auth
                self.timeout = timeout
                self.transport = transport

        {{ASSIGNMENTS}}

            def query_string(self, query):
                pairs = []
                _append_pair(pairs, "", query or {})

                return "&".join(pairs)

            def auth_headers(self, method, path, query, body):
                if self.auth == AUTH_BEARER:
                    return {"Authorization": "Bearer {}:{}".format(self.public_key, self.secret_key)}

                if self.auth == AUTH_HMAC:
                    # The server signs its ABSOLUTE path, so the base URL's own
                    # prefix (/api/v1) belongs in the canonical string.
                    prefix = urlparse(self.base_url).path.rstrip("/")

                    return {
                        "X-API-KEY": self.public_key,
                        signer.HEADER: signer.sign(
                            method, prefix + path, query, body, self.secret_key
                        ),
                    }

                return {"X-API-KEY": self.public_key, "X-API-SECRET": self.secret_key}

            def request(self, method, path, query=None, body=None):
                verb = str(method).upper()
                route = "/" + str(path).lstrip("/")
                payload = None if body is None else json.dumps(body)
                encoded = self.query_string(query or {})
                url = self.base_url + route + ("" if encoded == "" else "?" + encoded)

                headers = {"Accept": "application/json", "User-Agent": "emp-python-sdk"}

                if payload is not None:
                    headers["Content-Type"] = "application/json"

                headers.update(self.auth_headers(verb, route, query or {}, payload or ""))

                status, text = self._send(verb, url, headers, payload)

                try:
                    decoded = json.loads(text) if text else {}
                except ValueError:
                    decoded = {}

                if not isinstance(decoded, dict):
                    decoded = {"data": decoded}

                if status < 200 or status >= 300:
                    raise ApiError.from_envelope(status, decoded)

                return decoded

            def paginate(self, path, query=None, max_pages=0):
                """Walk every page of a collection endpoint and return the merged
                ``data`` items.

                The stop condition is the server's own PaginationMeta:
                ``meta.pagination.total_pages``.
                """
                query = dict(query or {})
                items = []
                page = max(1, int((query.get("page") or {}).get("number", 1)))
                walked = 0

                while True:
                    scoped = dict(query)
                    scoped["page"] = dict(scoped.get("page") or {})
                    scoped["page"]["number"] = page

                    response = self.request("GET", path, scoped)
                    items.extend(response.get("data") or [])

                    walked += 1
                    pagination = (response.get("meta") or {}).get("pagination") or {}
                    total_pages = int(pagination.get("total_pages") or 0)

                    if total_pages <= page or (max_pages > 0 and walked >= max_pages):
                        return items

                    page += 1

            def _send(self, method, url, headers, body):
                if self.transport is not None:
                    return self.transport(method, url, headers, body)

                request = Request(
                    url,
                    data=None if body is None else body.encode("utf-8"),
                    headers=headers,
                    method=method,
                )

                try:
                    with urlopen(request, timeout=self.timeout) as response:
                        return response.getcode(), response.read().decode("utf-8")
                except HTTPError as error:
                    # A 4xx/5xx is a normal API answer, not a transport failure.
                    return error.code, error.read().decode("utf-8")


        def _append_pair(pairs, name, value):
            """Bracket notation for nested query dicts, RFC 3986 encoded."""
            if isinstance(value, dict):
                for key, nested in value.items():
                    child = str(key) if name == "" else "{}[{}]".format(name, key)
                    _append_pair(pairs, child, nested)
                return

            if value is None:
                return

            pairs.append("{}={}".format(signer.rfc3986(name), signer.rfc3986(value)))
        PY;

        return $this->banner('Client').str_replace(
            ['{{IMPORTS}}', '{{ASSIGNMENTS}}', '{{TITLE}}', '{{SERVER}}'],
            [
                implode("\n", $imports),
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
            $args = array_map(
                static fn (string $name): string => self::snakeArg($name),
                $operation->argNames(),
            );

            $signature = array_merge(['self'], $args);

            if ($operation->hasBody) {
                $signature[] = 'body';
            }

            $signature[] = 'query=None';

            $call = "self.client.request(\"{$operation->httpMethod}\", ".$this->pathExpression($operation).', query'
                .($operation->hasBody ? ', body' : '').')';

            $methods[] = "\n    def {$operation->snakeName()}(".implode(', ', $signature)."):\n"
                ."        \"\"\"{$operation->summary}.\n\n"
                ."        {$operation->httpMethod} {$operation->path} (operationId: {$operation->id})\n"
                ."        \"\"\"\n"
                ."        return {$call}\n";

            if ($operation->paginated) {
                $pagedSignature = array_merge(['self'], $args, ['query=None', 'max_pages=0']);

                $methods[] = "\n    def {$operation->snakeName()}_all(".implode(', ', $pagedSignature)."):\n"
                    ."        \"\"\"Every page of {$operation->id}, merged into one list.\"\"\"\n"
                    ."        return self.client.paginate(".$this->pathExpression($operation).", query, max_pages)\n";
            }
        }

        // Only imported when a path actually interpolates a parameter, so a
        // resource without one does not ship an unused import.
        $needsQuote = false;

        foreach ($resource->operations as $operation) {
            $needsQuote = $needsQuote || $operation->pathParams !== [];
        }

        return $this->banner($resource->className.' resource')
            .($needsQuote ? "from urllib.parse import quote\n\n\n" : "\n")
            ."class {$resource->className}:\n"
            ."    \"\"\"{$resource->tag} — {$resource->description}\"\"\"\n\n"
            ."    def __init__(self, client):\n        self.client = client\n"
            .implode('', $methods);
    }

    /**
     * `/lists/{uid}/fields` → an f-string with quote().
     *
     * The inner quotes are SINGLE on purpose: re-using the f-string's own
     * double quote inside the expression is a syntax error before Python 3.12,
     * and this package claims 3.8+.
     */
    private function pathExpression(SdkOperation $operation): string
    {
        if ($operation->pathParams === []) {
            return '"'.$operation->path.'"';
        }

        $expression = $operation->path;

        foreach ($operation->pathParams as $index => $param) {
            $expression = str_replace(
                '{'.$param.'}',
                "{quote(str(".self::snakeArg($operation->argNames()[$index])."), safe='')}",
                $expression,
            );
        }

        return 'f"'.$expression.'"';
    }

    /** @param list<SdkResource> $resources */
    private function resourcesInit(array $resources): string
    {
        $lines = [];
        $names = [];

        foreach ($resources as $resource) {
            $lines[] = "from .{$resource->module} import {$resource->className}";
            $names[] = '"'.$resource->className.'"';
        }

        return $this->banner('Resource package')
            .implode("\n", $lines)."\n\n__all__ = [".implode(', ', $names)."]\n";
    }

    /** @param array<string, mixed> $spec */
    private function pyproject(array $spec): string
    {
        $version = (string) ($spec['info']['version'] ?? '1.0.0');

        return <<<TOML
        # {$this->markerLine()}
        [build-system]
        requires = ["setuptools>=61"]
        build-backend = "setuptools.build_meta"

        [project]
        name = "emp-api-sdk"
        version = "{$version}"
        description = "Official Python client for the API v1 — GENERATED from the OpenAPI document. NOT PUBLISHED to PyPI."
        requires-python = ">=3.8"
        dependencies = []

        [tool.setuptools.packages.find]
        include = ["emp_sdk*"]

        TOML;
    }

    private function markerLine(): string
    {
        return SdkGenerator::GENERATED_MARKER.' Re-generate with: php artisan emp:sdk-generate python';
    }

    /** Path placeholders are camelCase in the document, snake_case in Python. */
    private static function snakeArg(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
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
            $rows[] = '| `client.'.$resource->property.'` | `emp_sdk/resources/'.$resource->module.'.py` | '
                .count($resource->operations).' |';
        }

        $version = (string) ($spec['info']['version'] ?? '1.0.0');
        $server = (string) ($spec['servers'][0]['url'] ?? '/api/v1');
        $banner = SdkReadme::banner('PyPI', 'Python', $version, count($resources), $operations);
        $table = implode("\n", $rows);

        return <<<MD
        # Python SDK — {$spec['info']['title']} v1

        {$banner}

        ## Install from source

        There is nothing to `pip install` from an index. Install this directory:

        ```bash
        pip install ./sdks/python          # or: pip install -e ./sdks/python
        ```

        …or simply put `sdks/python` on `PYTHONPATH`. The package uses only the
        standard library and supports Python 3.8+.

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

        ```python
        import os
        from emp_sdk import Client

        client = Client(
            base_url="{$server}",
            public_key=os.environ["EMP_API_KEY"],
            secret_key=os.environ["EMP_API_SECRET"],
            auth="hmac",
        )

        created = client.lists.create_list({
            "name": "Newsletter",
            "from_name": "Acme",
            "from_email": "news@acme.test",
        })

        # Every page, walked with meta.pagination.
        for row in client.lists.list_lists_all():
            print(row["uid"], row["name"])
        ```

        Method names are the document's `operationId` in snake_case:
        `listLists` → `list_lists`, `createSubscriber` → `create_subscriber`.

        ## Errors

        ```python
        from emp_sdk import ApiError

        try:
            client.lists.create_list({"name": ""})
        except ApiError as error:
            error.status    # 422
            error.code      # "validation_failed"
            error.message
            error.details   # per-field messages
        ```

        ## Pagination

        Collections accept `page[number]` / `page[size]` and answer with
        `meta.pagination`. `client.paginate(path, query, max_pages)` walks it,
        and every collection operation has a `…_all()` sibling.

        ## Resources

        | Accessor | Module | Operations |
        |---|---|---|
        {$table}

        MD;
    }
}
