# Outgoing webhooks (spec §2.14.2)

Built by WP-32. Customer panel: **API → Webhooks**.

## What a delivery looks like

Every subscribed event produces one HTTP `POST` per enabled endpoint, queued on
`Queues::WEBHOOKS` (never inline — docs/ARCHITECTURE.md rule 5).

```
POST https://your-endpoint.example/hook
Content-Type: application/json
User-Agent: EMP-Webhooks/1.0
X-EMP-Event: subscriber.created
X-EMP-Delivery: 6f0f9c2e-…            # stable per attempt-series → use as an idempotency key
X-EMP-Timestamp: 1786000000
X-EMP-Signature: sha256=9f2b…

{"event":"subscriber.created","created_at":"2026-08-13T10:00:00+00:00","data":{…}}
```

### Verifying the signature

The MAC covers `"{timestamp}.{raw body}"`, so a captured delivery cannot be
replayed later against a receiver that enforces a freshness window.

```php
$expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

if (! hash_equals($expected, $signatureHeader)) {
    abort(401);
}
```

The secret is generated when the endpoint is registered, is stored encrypted
(not hashed — the platform must sign with it), can be revealed again from the
panel, and can be rotated. Rotation takes effect on the next delivery.

## Retries

`config/emp-webhooks.php`. A delivery is one attempt-series row; a failed
attempt stamps `attempts` + `next_attempt_at` and releases the job with an
exponential delay, so the schedule is visible in the log and survives a worker
restart.

| Attempt | Delay before the next one (defaults) |
|---|---|
| 1 | 30s |
| 2 | 60s |
| 3 | 2m |
| 4 | 4m |
| 5 | give up → `failed` |

Non-2xx responses and transport errors both count. Any 2xx is a success and
resets `consecutive_failures`. A webhook is **never auto-disabled** — only the
customer disables it (F-2.14.2-005).

Finished deliveries are pruned after `retention_days` (default 30) by a
1-in-N lottery inside the delivery job; pending rows are never pruned. No new
cron name is introduced (D-40 froze `CronSettings::KNOWN_JOBS`).

## Manual replay

The delivery log stores the byte-exact signed body. **Replay** creates a NEW
delivery row carrying the same body (so the signature the receiver validates is
identical) and links it back via `replay_of_id`. The original stays as history.

## Event catalogue

Declared in `App\Services\Webhooks\WebhookEvents`.

| Event | Producer |
|---|---|
| `subscriber.created` | `Subscriber` created |
| `subscriber.updated` | `Subscriber` updated |
| `subscriber.unsubscribed` | status → `unsubscribed` |
| `subscriber.bounced` | `campaign_bounce_logs` row (WP-15 bounce pipeline) |
| `subscriber.complained` | `campaign_complaint_logs` row (WP-15 FBL pipeline) |
| `campaign.sent` | campaign status → `sent` |
| `campaign.opened` | open-pixel hit |
| `campaign.clicked` | tracked click |
| `automation.completed` | automation run → `completed` |
| `order.placed` | `Order` created |
| `transactional.*` | §2.11 module (delivered/opened/clicked/bounced/complained/unsubscribed/deferred) |
| `form.submitted` | **not emitted yet — see below** |

### `form.submitted` — declared, not faked

The §2.7 forms module owns its submit handler. The event name, its checkbox and
its documentation ship here; the emission is one line in that module:

```php
app(\App\Services\Webhooks\WebhookDispatcher::class)->dispatch(
    (int) $form->customer_id,
    \App\Services\Webhooks\WebhookEvents::FORM_SUBMITTED,
    [
        'form_uid'   => $form->uid,
        'form_name'  => $form->name,
        'list_id'    => $form->list_id,
        'subscriber' => ['uid' => $subscriber->uid, 'email' => $subscriber->email],
        'fields'     => $submittedValues,   // tag => value
        'submitted_at' => now()->toIso8601String(),
    ],
);
```

`WebhookEvents::pending()` returns exactly the events in this state, and the
subscription UI names them in its helper text rather than pretending they fire.

## Wiring notes

`WebhookEventBindings::register()` is called from `routes/modules/webhooks.php`
(the D-41/D-51 boot-time precedent — `bootstrap/providers.php` is frozen
mid-wave). It attaches model-event listeners, so no existing model or job file
had to be edited. **Incompatible with `route:cache`** until it moves into a
service provider, like the other route-file bindings.

The binding keys itself on the Eloquent event-dispatcher instance, not a
boolean, so a rebuilt application container (tests, queue workers) rebinds
correctly.
