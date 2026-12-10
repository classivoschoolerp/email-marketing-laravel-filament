<?php

declare(strict_types=1);

/*
 * GENERATED FILE — do not edit by hand.
 *
 * Client, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate php
 */

namespace Emp\Sdk;

/**
 * Transport for the Laravel API v1 REST API.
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
    public const VERSION = '1.0.0';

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
        $this->baseUrl = rtrim((string) ($config['base_url'] ?? 'http://localhost/api/v1'), '/');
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

    /** Lists — Email lists (audiences). */
    public function lists(): Resources\Lists
    {
        return $this->resources['lists'] ??= new Resources\Lists($this);
    }

    /** Subscribers — List subscribers and lifecycle actions. */
    public function subscribers(): Resources\Subscribers
    {
        return $this->resources['subscribers'] ??= new Resources\Subscribers($this);
    }

    /** Fields — Per-list custom fields. */
    public function fields(): Resources\Fields
    {
        return $this->resources['fields'] ??= new Resources\Fields($this);
    }

    /** Segments — Condition-based list segments. */
    public function segments(): Resources\Segments
    {
        return $this->resources['segments'] ??= new Resources\Segments($this);
    }

    /** Campaigns — Campaigns, lifecycle and statistics. */
    public function campaigns(): Resources\Campaigns
    {
        return $this->resources['campaigns'] ??= new Resources\Campaigns($this);
    }

    /** Templates — Email templates. */
    public function templates(): Resources\Templates
    {
        return $this->resources['templates'] ??= new Resources\Templates($this);
    }

    /** SMS — Transactional SMS. */
    public function sms(): Resources\Sms
    {
        return $this->resources['sms'] ??= new Resources\Sms($this);
    }

    /** Delivery servers — Sending (delivery) servers. Secrets are write-only. */
    public function deliveryServers(): Resources\DeliveryServers
    {
        return $this->resources['deliveryServers'] ??= new Resources\DeliveryServers($this);
    }

    /** Automations — Automation enrollment. */
    public function automations(): Resources\Automations
    {
        return $this->resources['automations'] ??= new Resources\Automations($this);
    }

    /** Events — Custom event ingestion for automation triggers. */
    public function events(): Resources\Events
    {
        return $this->resources['events'] ??= new Resources\Events($this);
    }

    /** Suppression — Blacklist and suppression lists. */
    public function suppression(): Resources\Suppression
    {
        return $this->resources['suppression'] ??= new Resources\Suppression($this);
    }

    /** Geo — Countries and zones. */
    public function geo(): Resources\Geo
    {
        return $this->resources['geo'] ??= new Resources\Geo($this);
    }

    /** Meta — API metadata. */
    public function meta(): Resources\Meta
    {
        return $this->resources['meta'] ??= new Resources\Meta($this);
    }
}
