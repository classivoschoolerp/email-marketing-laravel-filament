# JavaScript / Node SDK — Laravel API v1

> **NOT PUBLISHED to npm.** This library is GENERATED from the OpenAPI
> document at version 1.0.0 (13 resources, 59 operations) by
> `php artisan emp:sdk-generate`. There is no published package and no release
> channel — install it from this directory. Do not hand-edit the generated files:
> re-run the generator instead, or the SDK will drift from the API it describes.

> **NOT AUTOMATICALLY TESTED** — this repository is PHP and cannot execute
> JavaScript. The generator's output is asserted for STRUCTURE only (every
> `operationId` has a method, all three auth modes are present, the file parses as
> plausible JavaScript). Running the JavaScript test suite is a manual step in
> `docs/e2e-checklist.md`.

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
  baseUrl: 'http://localhost/api/v1',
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
| `client.lists` | `src/resources/lists.js` | 5 |
| `client.subscribers` | `src/resources/subscribers.js` | 9 |
| `client.fields` | `src/resources/fields.js` | 5 |
| `client.segments` | `src/resources/segments.js` | 5 |
| `client.campaigns` | `src/resources/campaigns.js` | 12 |
| `client.templates` | `src/resources/templates.js` | 5 |
| `client.sms` | `src/resources/sms.js` | 2 |
| `client.deliveryServers` | `src/resources/delivery_servers.js` | 5 |
| `client.automations` | `src/resources/automations.js` | 1 |
| `client.events` | `src/resources/events.js` | 1 |
| `client.suppression` | `src/resources/suppression.js` | 6 |
| `client.geo` | `src/resources/geo.js` | 2 |
| `client.meta` | `src/resources/meta.js` | 1 |
