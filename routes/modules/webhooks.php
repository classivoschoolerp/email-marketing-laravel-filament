<?php

declare(strict_types=1);

use App\Services\Webhooks\WebhookEventBindings;

/*
|--------------------------------------------------------------------------
| Outgoing webhooks (WP-32 — spec §2.14.2)
|--------------------------------------------------------------------------
| This module registers NO HTTP routes: webhooks are outbound only. The file
| exists because ModulesServiceProvider is the boot hook available to a work
| package while bootstrap/providers.php is frozen mid-wave — the same D-41 /
| D-51 precedent as routes/modules/sending.php (DriverRegistry) and
| routes/modules/billing.php (GatewayRegistry).
|
| WebhookEventBindings attaches model-event listeners for every §2.14.2 event
| whose producer already exists, so no existing model or job file has to be
| edited to emit them. It is idempotent and self-guards on a missing table
| (installer boot) — see the class docblock for the full guard chain and for
| the one documented, deliberately-unbound event (`form.submitted`, owned by
| the §2.7 forms module).
|
| Like every other route-file binding this is incompatible with
| `route:cache` and must move into a provider before that is enabled (D-41).
*/

WebhookEventBindings::register();
