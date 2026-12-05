/*
 * GENERATED FILE — do not edit by hand.
 *
 * HMAC request signer, emitted by App\Services\Api\Sdk\SdkGenerator from the
 * OpenAPI 3.1 document served at GET /api/v1/openapi.json.
 * Re-generate with: php artisan emp:sdk-generate js
 */

'use strict';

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
