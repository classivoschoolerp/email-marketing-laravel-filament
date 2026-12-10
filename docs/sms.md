# SMS / multichannel (spec §2.10)

Built by WP-32. Customer panel: **SMS → Campaigns / Delivery reports /
Gateways / Opt-outs**. P3 rows (WhatsApp, web push, in-app) are out of scope
and untouched.

## Gateways (F-2.10-002)

`App\Sms\SmsGateway` is the contract; `SmsGatewayRegistry` is the registry —
the same shape as `SendingDriver` + `DriverRegistry` in the email stack, so a
plugin adds a vendor with one config entry and no core change (§6.1):

```php
config(['emp-sms.gateways' => array_merge(config('emp-sms.gateways'), [
    'acme' => \Acme\Sms\AcmeGateway::class,
])]);
```

Shipped adapters: **Twilio, Vonage (Nexmo), MSG91, Plivo, Textlocal, generic
HTTP**. Each is tested against `Http::fake` for request shape and for its
success / permanent / transient classification. Credentials live in the
encrypted `api_key` / `api_secret` columns; anything vendor-specific goes in
the `config` json (D-48).

Per-driver config forms are **declarative** (`SmsGateway::formSchema()`), and
`SmsGatewayResource` maps those specs to Filament components — the module
itself stays UI-free (docs/ARCHITECTURE.md rule 1).

The generic HTTP adapter covers any vendor from the panel: URL, method, body
template, encoding, auth style, a success JSON path and a message-id path,
with `{to} {from} {text} {reference} {callback}` placeholders.

## Character / segment counting (F-2.10-001)

`App\Sms\SegmentCounter` implements the GSM 03.38 rules, not an approximation:

* GSM-7: 160 septets single / 153 concatenated; extension-table characters
  (`^{}\[~]|€`) cost **two** septets.
* One character outside the GSM alphabet switches the **whole message** to
  UCS-2: 70 units single / 67 concatenated, counted in UTF-16 code units, so
  an astral-plane emoji costs two.

The same class powers the live counter in the campaign form and stamps
`segments` / `encoding` / `credits` on every `sms_logs` row, so the number the
user sees is the number that is billed.

## Credits (F-2.10-003)

Balance = the customer's own `customer_limits` row under the flat key
`sms_credits` (D-73; dotted LIMIT keys break the §3.5 matrix form). Missing row
→ the group/config allotment. `null` / `-1` = unlimited.

Credits are **reserved at accept time** so a caller learns immediately that
they are out of credit, and **refunded** when a message never reaches a gateway
(gateway disabled/removed, permanent failure before dispatch).

### Purchase hook — what exists and what does not

`SmsCredits::add()` is the single writer a top-up path calls. Selling credits
is a billing concern and billing already owns the mechanism
(`BillingCredits::topUp()` + the `credit_transactions` ledger), but `CreditType`
currently has only `sending` and `verification` cases and that enum is
billing-owned. Wiring purchases is therefore exactly:

1. add `CreditType::Sms` with `limitKey()` → `sms_credits`;
2. add a credit-pack price plan for it.

That change belongs to the billing work package. Until it lands, operators
grant credits through the §3.5 matrix or a per-customer override. Nothing here
pretends a purchase flow exists.

## Opt-in / opt-out and STOP keywords (F-2.10-005)

`sms_opt_outs` is the register; `SmsOptOutService` is the only writer. Numbers
are normalised to E.164 (`App\Sms\PhoneNumber`), so every formatting of the
same MSISDN collapses to one row.

Inbound endpoints, one pair per gateway, addressed by the gateway uid (which
resolves the tenant — these are CSRF-exempt machine endpoints, same treatment
as the RFC 8058 one-click unsubscribe):

```
POST /sms/webhook/{gateway_uid}/inbound     STOP / START keywords
POST /sms/webhook/{gateway_uid}/delivery    delivery receipts
```

Keyword lists are in `config/emp-sms.php`. Matching is case-insensitive on the
**first word**, which is what carriers require. The register is consulted
before every send — campaign, automation and transactional alike — so an
opt-out cannot be bypassed by choosing a different send path.

## Link shortener (F-2.10-007)

SMS has no markup to rewrite, so shortening *is* the tracking: every URL is
replaced with `/s/{code}` before sending, and the redirect counts the hit on
both the `short_links` row and the owning `sms_logs` row (per-recipient click
attribution for the delivery report). Shortening happens **before** segment
counting, so a long URL cannot silently push a message into another segment.

## Scheduling (F-2.10-004)

A campaign stores wall-clock + `timezone`; `scheduled_at` is UTC (D-56).
Two independent starters, safe together because `StartSmsCampaignJob` claims
the campaign with a conditional `scheduled → sending` update:

1. a **delayed** `StartSmsCampaignJob` queued when the campaign is scheduled
   (precise, no cron). *Note: the `sync` queue driver ignores delays — this
   path only behaves correctly on a real queue driver.*
2. the **`sms:send` sweep**, registered every minute from
   `routes/modules/sms.php`, which picks up anything still `scheduled` past its
   time (self-heal for a queue that was down).

`sms:send` is deliberately **not** a `RunsAsCronJob`: that trait keys on
`CronSettings::KNOWN_JOBS`, a list D-40 froze and this work package may not
extend. It therefore does not appear in the §3.25.11 toggles. Adding the name
to `KNOWN_JOBS` later would make it a first-class §0.6 job with one line.

## Transactional SMS API (F-2.10-008)

| Method | Path |
|---|---|
| POST | `/api/v1/sms/send` |
| GET | `/api/v1/sms/{id}` |

Both are in the OpenAPI document and on the panel docs page. The response
reports `segments`, `encoding` and `credits` so a caller can reconcile billing.

## Multichannel journey node (F-2.10-012)

`AutomationNodeType::ActionSms` (`action.sms`) is a first-class action node in
the existing automations engine, so "email → wait → SMS if unopened" is built
from stock nodes. `SmsExecutor` queues `AutomationSmsJob`
(`Queues::AUTOMATION`, idempotency key `automation-sms:{run}:{node}`) and the
journey continues immediately — a gateway outage can never wedge a run.

The recipient's number comes from a `phone` list field: the node names one, or
the list's first phone field is used. A missing number, an opt-out or a credit
shortfall is logged on the run's error trail and the flow carries on.

Engine purity is preserved: nothing under `app/Services/Automations` or
`app/Jobs/Automations` imports Filament, Livewire, a controller or a Request.

## Wiring notes

`routes/modules/sms.php` binds `SmsGatewayRegistry` as a singleton and
registers the `sms:send` schedule — the D-41/D-51 boot-time precedent, since
`bootstrap/providers.php` and `routes/console.php` are frozen mid-wave. Both
are **incompatible with `route:cache`** until they move into a provider.
