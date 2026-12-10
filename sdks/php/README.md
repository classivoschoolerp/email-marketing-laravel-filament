# PHP SDK — Laravel API v1

> **NOT PUBLISHED to Packagist.** This library is GENERATED from the OpenAPI
> document at version 1.0.0 (13 resources, 59 operations) by
> `php artisan emp:sdk-generate`. There is no published package and no release
> channel — install it from this directory. Do not hand-edit the generated files:
> re-run the generator instead, or the SDK will drift from the API it describes.

This library **is** exercised by the platform's own test suite: it is required from
source, pointed at the application's routes and made to complete a real HMAC-signed
round trip (`tests/Feature/Api/SdkGeneratedClientsTest.php`).

## Install from source

There is no package to `composer require`. Point Composer at this
directory with a path repository:

```json
{
    "repositories": [{ "type": "path", "url": "../sdks/php" }],
    "require": { "emp/api-sdk": "*" }
}
```

…or just autoload it yourself — the library is PSR-4 under `Emp\Sdk\`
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
secret, over these four lines joined with `\n`:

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

$client = new Emp\Sdk\Client([
    'base_url'   => 'http://localhost/api/v1',
    'public_key' => getenv('EMP_API_KEY'),
    'secret_key' => getenv('EMP_API_SECRET'),
    'auth'       => Emp\Sdk\Client::AUTH_HMAC,
]);

$created = $client->lists()->createList([
    'name'       => 'Newsletter',
    'from_name'  => 'Acme',
    'from_email' => 'news@acme.test',
]);

// Every page of the collection, walked with meta.pagination.
foreach ($client->lists()->listListsAll() as $list) {
    echo $list['uid'], ' ', $list['name'], PHP_EOL;
}
```

## Errors

Anything outside 2xx raises `Emp\Sdk\ApiException`, unpacked from the
API's `ErrorEnvelope`:

```php
try {
    $client->lists()->createList(['name' => '']);
} catch (Emp\Sdk\ApiException $e) {
    $e->status;     // 422
    $e->errorCode;  // "validation_failed"
    $e->getMessage();
    $e->details;    // per-field messages
}
```

## Pagination

Collection endpoints accept `page[number]` and `page[size]` and answer
with `meta.pagination`. `$client->paginate($path, $query, $maxPages)`
walks it for you, and every collection operation has an `…All()`
sibling that does the same thing for that endpoint.

## Resources

| Accessor | Class | Operations |
|---|---|---|
| `$client->lists()` | `Emp\Sdk\Resources\Lists` | 5 |
| `$client->subscribers()` | `Emp\Sdk\Resources\Subscribers` | 9 |
| `$client->fields()` | `Emp\Sdk\Resources\Fields` | 5 |
| `$client->segments()` | `Emp\Sdk\Resources\Segments` | 5 |
| `$client->campaigns()` | `Emp\Sdk\Resources\Campaigns` | 12 |
| `$client->templates()` | `Emp\Sdk\Resources\Templates` | 5 |
| `$client->sms()` | `Emp\Sdk\Resources\Sms` | 2 |
| `$client->deliveryServers()` | `Emp\Sdk\Resources\DeliveryServers` | 5 |
| `$client->automations()` | `Emp\Sdk\Resources\Automations` | 1 |
| `$client->events()` | `Emp\Sdk\Resources\Events` | 1 |
| `$client->suppression()` | `Emp\Sdk\Resources\Suppression` | 6 |
| `$client->geo()` | `Emp\Sdk\Resources\Geo` | 2 |
| `$client->meta()` | `Emp\Sdk\Resources\Meta` | 1 |
