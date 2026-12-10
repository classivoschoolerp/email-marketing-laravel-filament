# Python SDK — Laravel API v1

> **NOT PUBLISHED to PyPI.** This library is GENERATED from the OpenAPI
> document at version 1.0.0 (13 resources, 59 operations) by
> `php artisan emp:sdk-generate`. There is no published package and no release
> channel — install it from this directory. Do not hand-edit the generated files:
> re-run the generator instead, or the SDK will drift from the API it describes.

> **NOT AUTOMATICALLY TESTED** — this repository is PHP and cannot execute
> Python. The generator's output is asserted for STRUCTURE only (every
> `operationId` has a method, all three auth modes are present, the file parses as
> plausible Python). Running the Python test suite is a manual step in
> `docs/e2e-checklist.md`.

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
    base_url="http://localhost/api/v1",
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
| `client.lists` | `emp_sdk/resources/lists.py` | 5 |
| `client.subscribers` | `emp_sdk/resources/subscribers.py` | 9 |
| `client.fields` | `emp_sdk/resources/fields.py` | 5 |
| `client.segments` | `emp_sdk/resources/segments.py` | 5 |
| `client.campaigns` | `emp_sdk/resources/campaigns.py` | 12 |
| `client.templates` | `emp_sdk/resources/templates.py` | 5 |
| `client.sms` | `emp_sdk/resources/sms.py` | 2 |
| `client.deliveryServers` | `emp_sdk/resources/delivery_servers.py` | 5 |
| `client.automations` | `emp_sdk/resources/automations.py` | 1 |
| `client.events` | `emp_sdk/resources/events.py` | 1 |
| `client.suppression` | `emp_sdk/resources/suppression.py` | 6 |
| `client.geo` | `emp_sdk/resources/geo.py` | 2 |
| `client.meta` | `emp_sdk/resources/meta.py` | 1 |
