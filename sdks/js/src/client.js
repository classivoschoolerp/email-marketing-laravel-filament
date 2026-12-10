/*
 * GENERATED FILE — do not edit by hand.
 *
 * Client, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

const { EmpApiError } = require('./errors');
const signer = require('./signer');
const Lists = require('./resources/lists');
const Subscribers = require('./resources/subscribers');
const Fields = require('./resources/fields');
const Segments = require('./resources/segments');
const Campaigns = require('./resources/campaigns');
const Templates = require('./resources/templates');
const Sms = require('./resources/sms');
const DeliveryServers = require('./resources/delivery_servers');
const Automations = require('./resources/automations');
const Events = require('./resources/events');
const Suppression = require('./resources/suppression');
const Geo = require('./resources/geo');
const Meta = require('./resources/meta');

const AUTH_PAIR = 'pair';
const AUTH_BEARER = 'bearer';
const AUTH_HMAC = 'hmac';

/**
 * Transport for the Laravel API v1 REST API.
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
        this.baseUrl = String(config.baseUrl || 'http://localhost/api/v1').replace(/\/+$/, '');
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

        this.lists = new Lists(this);
        this.subscribers = new Subscribers(this);
        this.fields = new Fields(this);
        this.segments = new Segments(this);
        this.campaigns = new Campaigns(this);
        this.templates = new Templates(this);
        this.sms = new Sms(this);
        this.deliveryServers = new DeliveryServers(this);
        this.automations = new Automations(this);
        this.events = new Events(this);
        this.suppression = new Suppression(this);
        this.geo = new Geo(this);
        this.meta = new Meta(this);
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
