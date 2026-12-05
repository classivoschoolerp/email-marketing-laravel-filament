# E2E verification checklist — items needing a real environment

Everything below is implemented and covered by feature tests using fakes; the listed
external dependency is required to close the loop end-to-end.

| Area | Needs | How to verify |
|---|---|---|
| SMTP/API delivery drivers (§2.9.2) | Real ESP credentials | Send a campaign to a seed inbox per driver |
| Local MTA drivers: sendmail/postfix/exim/qmail (§2.9.2, WP-14) | Linux host with the MTA installed | Configure binary path (defaults: `/usr/sbin/sendmail`, `/usr/sbin/exim`, `/var/qmail/bin/qmail-inject`), validate server, confirm delivery + mode `-bs` vs `-t` |
| PHP mail() driver (WP-14) | Host with a configured sendmail_path | Validate server; check the local mail log |
| Pickup directory driver (WP-14) | An MTA watching the spool dir (IIS SMTP pickup/msmtp) | Point `pickup_path` at the MTA spool, validate server, confirm the .eml is collected and delivered |
| Gmail OAuth driver consent flow (§2.9.2 F-2.9.2-017) | Google Cloud OAuth client + a mailbox | Run the consent flow for scope `https://mail.google.com/`, paste refresh token, validate server (XOAUTH2 exchange is fake-tested) |
| PowerMTA VMTA routing (F-2.9.2-012) | PowerMTA listener | Send with `virtual_mta` set; check PMTA accounting for the X-VirtualMTA/X-Job values |
| Blastengine driver (F-2.9.2-018) | Blastengine account (JP) | Validate server; transaction API auth token derivation is fake-tested |
| SpamAssassin pre-send check (D-08) | `spamd` reachable | Configure host/port in admin settings, send test |
| Bounce/FBL polling (§2.9.4–5) | Real POP3/IMAP mailbox | Point bounce server at a mailbox seeded with DSN/ARF messages |
| DKIM/SPF/DMARC verification (§2.9.7) | Public DNS + a domain | Add sending domain, publish records, click Verify |
| Tracking domains (§2.9.8) | DNS CNAME + TLS | Add domain, verify, send campaign, click a link |
| GeoIP enrichment (D-10) | MaxMind DB or ip-api key | Upload mmdb in admin → open tracking shows geo |
| Email verification providers (D-12) | Provider API keys | Run list verification with a real key |
| MySQL partitioning (D-03) | MySQL 8 host | `php artisan migrate && php artisan db:partition` |
| 1M+/hour throughput (§4.6 F-4.6-009) | Multi-node infra | `php artisan emp:benchmark-send --subscribers=100000 --workers=N` gives the SINGLE-worker rate on one box against a null sink; the 1M/hour claim needs the real cluster — run the same command on each node with Redis queues and a dummy SMTP sink (smtp4dev/mailpit cluster) and sum the observed rates. The command's `extrapolated_per_hour` is arithmetic, not evidence (D-14) |
| Index plans on MySQL (§4.6 F-4.6-006) | MySQL 8 host | `EXPLAIN` the queries listed in docs/performance-indexes.md; the same plans are asserted on SQLite by tests/Feature/Performance/QueryIndexesTest.php |
| License check (D-09) | User decision on license backend | — |

## Builder and exports

| Area | Needs | How to verify |
|---|---|---|
| Stripo editor (§2.5.3 F-2.5.3-003) | A **Stripo account**: plugin id + secret key | Set `EMP_STRIPO_PLUGIN_ID`/`EMP_STRIPO_SECRET_KEY`, open a template with builder=stripo; the real token exchange, the editor loading and `StripoApi.compileEmail` returning HTML are unverified here — the token exchange and init payload are contract-tested with `Http::fake` |
| XLSX exports in Excel (§2.3.8 F-2.3.8-018) | Microsoft Excel / LibreOffice | Export a report and a subscriber list as XLSX and open both. Tests assert real workbook bytes (PK signature) and read values back through openspout's reader |

## WP-24 — operations, deployment, location services

| Area | Needs | How to verify |
|---|---|---|
| MaxMind .mmdb reading (§3.23 F-3.23-002) | A real GeoLite2-City/Country database | Upload it under Settings → Location services, then use the test-lookup tool on a public IP. The reader is implemented from the MaxMind DB spec and unit-tested against a database this repo builds byte-by-byte in `tests/Support/MaxMindDbFixture`; a vendor file confirms the real-world 28-bit-record + pointer-heavy layout |
| MaxMind auto-update (§3.23 F-3.23-002) | A MaxMind account + license key | Enable auto-update, run `php artisan geo:update-database --force`; the download endpoint is contract-tested with `Http::fake` |
| ip-api / ipinfo live lookups (§3.23 F-3.23-001, D-10) | Network + an ipinfo token | Select the provider, run the test-lookup tool. Both adapters are fake-tested against their documented response shapes |
| MySQL index health: unused indexes (§6.6 F-6.6-004) | MySQL 8 with `performance_schema` on | `php artisan ops:index-health`. On SQLite the missing/duplicate checks run and unused-index detection reports "requires MySQL" honestly (D-03) |
| Cache hit rate (§6.6 F-6.6-003) | Redis or Memcached cache driver | Admin → Performance. On array/file/database drivers the panel reports "driver exposes no counters" instead of a fabricated percentage |
| System memory percentage (§6.6 F-6.6-005) | Linux host (`/proc/meminfo`) | Admin → Operations. Elsewhere the widget shows the PHP **process** usage against `memory_limit` and says so |
| `mysqldump` backups (§6.6 F-6.6-006) | `mysqldump` on PATH | Admin → Backups → *Run backup now*; verify the `.sql` and `uploads-*.zip` artefacts |
| Uploads archive (§6.6 F-6.6-006) | `ext-zip` | Same as above. Without ext-zip the DB backup still succeeds and the page shows a warning |
| Worker registry across nodes (§6.6 F-6.6-008) | ≥2 hosts sharing MySQL/Redis | Start workers with distinct `EMP_NODE_NAME`; Admin → Worker nodes must list each node/pid with its current job |
| Graceful restart/drain (§6.6 F-6.6-009) | Supervisor/systemd-managed workers | Raise the drain flag, confirm `queue:heartbeat` exits and Supervisor cycles the group; then *Restart workers* and confirm `queue:restart` is honoured mid-campaign without duplicate sends |
| Installer against MySQL (§6.9 F-6.9-001) | Fresh MySQL database | Browse `/install`; the flow is end-to-end tested against an injected scratch `.env` + SQLite, never the real environment |
| `open_basedir` handling (§6.9 F-6.9-004) | A cPanel/Plesk account with `open_basedir` set | Open `/install`; the requirements screen must list the prefixes and label blocked paths. See docs/install-cpanel.md |
| Docker one-command deploy (§6.9 F-6.9-005) | Docker + compose | `cp .env.docker .env && docker compose up -d && ./docker/bootstrap.sh`, then `curl localhost:8080/health` |
| Horizon (§0.1 F-0.1-005, D-04) | Linux host with ext-pcntl/posix + Redis | `composer require laravel/horizon`; `/admin/horizon` must be gated by `logs.view`. Config + gate ship in the repo; **not installable on the build machine** |
| Octane (§0.1 F-0.1-006) | FrankenPHP/Swoole host | `php artisan octane:start`; re-run the state-safety audit in docs/tech-stack.md after any new singleton |
| Reverb/Pusher broadcast (§0.1 F-0.1-007) | A Reverb or Pusher instance | Wire the one-line dispatch documented in docs/tech-stack.md, start `reverb:start`, watch the customer campaign page update live. The event payload/channel shape is unit-tested |
| S3-compatible storage (§0.1 F-0.1-009) | A bucket + `league/flysystem-aws-s3-v3` | `php artisan ops:storage-check --disk=s3`. The smoke test itself is covered with the local driver |

## WP-27B — campaign/report/template completion rows

| Area | Needs | How to verify |
|---|---|---|
| **Template screenshot thumbnails (§2.5.5 F-2.5.5-003)** | **Headless Chrome/Chromium** (e.g. `spatie/browsershot` + a Chrome binary, or a Playwright/Puppeteer sidecar) — deliberately NOT installed on this machine | A real screenshot means rasterising the template in a browser engine. `TemplateThumbnails` does **not** do that and never claims to: it extracts the first content image, and where there is none it renders a deterministic **derived** SVG preview from the markup itself (dominant declared colours, first heading, an image marker, one bar per real text block). To close the row properly: install a Chrome binary, add a queued `RenderTemplateScreenshotJob` that loads `TemplateExporter::html()` at 600×800, stores the PNG under the template's asset directory and calls `TemplateThumbnails::setUploaded()`. The derived preview then becomes the pre-render fallback |
| From-domain pre-flight gate (§2.3.5 F-2.3.5-008, D-66) | Public DNS for a sending domain (DKIM + SPF + DMARC published and verified) | Set `EMP_CAMPAIGNS_REQUIRE_AUTH_FROM_DOMAIN=true`, add + verify the domain, then schedule a campaign whose From address is on it (passes) and one that is not (blocked). Ships **off by default** — with no verified domain the gate would block every schedule. Logic is fully feature-tested against `sending_domains` rows |
| Hide-on-mobile rendering (§2.5.4 F-2.5.4-006) | Real mail clients (iOS Mail, Gmail app, Outlook 2016+ for Windows) | Mark a block "Hide on mobile", send a test. Expect: hidden on iOS/Gmail app/Apple Mail, **visible** in Outlook for Windows (Word engine ignores media queries — the documented, safe failure mode). The emitted class + media query are asserted in tests; only the client behaviour needs real inboxes |
| Geo world map (§2.3.8 F-2.3.8-013) | A GeoIP provider populating `campaign_track_opens.country`, plus — for a true geographic choropleth — a country-boundary dataset (Natural Earth / world-atlas), which cannot be vendored here | The shipped map is an **equal-area tile cartogram**: one tile per ISO-3166 country, placed by binning the country's real centroid latitude/longitude onto a grid. It is a genuine, labelled map form and is honest about being one; it is **not** a boundary choropleth. Verify against real data by configuring GeoIP and comparing the tile shading with the country table underneath |

## Live upgrade manager

| Area | Needs | How to verify |
|---|---|---|
| **Live upgrade against a real release (§6.2 F-6.2-002)** | A published release feed + a signed release archive of this application | The whole runner is tested against a fake release archive applied to an injected temp directory (`tests/Feature/Upgrade/UpgradeRunnerTest.php`) — download, checksum, backup, maintenance mode, apply, migrate, rollback and the protected-path guarantee all included. What a real release adds is the only thing a temp directory cannot prove: that a genuine artefact of THIS application, applied over itself, produces a working install. Set `EMP_UPGRADE_ENDPOINT`, publish a `1.0.1` archive, run `php artisan upgrade:apply --dry-run`, read the file plan, then apply with `--confirm=UPGRADE`. Confirm `/admin` and `/customer` still load styled (D-87), plugins and themes still boot, and `.env` is byte-identical. Recovery procedure: docs/upgrades.md §7 |
| Maintenance mode during upgrade (§6.2 F-6.2-005) | A second browser / curl session | Tests use a recording double for `MaintenanceMode` — calling `artisan down` inside the suite would take the test process offline. On a real box, start an upgrade and confirm an anonymous request gets 503 while it runs, and that `php artisan up` is not needed afterwards |
| Post-upgrade cache commands (§6.2 F-6.2-002, D-87) | A real install | Tests override `emp-upgrade.post_upgrade_commands` so a test run never publishes assets into the developer's checkout. Verify on a real box that `filament:assets` ran: both panels must be styled after an upgrade |

## Forms and the official SDKs

| Area | Needs | How to verify |
|---|---|---|
| **JavaScript SDK test suite (F-Endpoints-to-impleme-028)** | Node 18+ | `sdks/js` is GENERATED from the OpenAPI document and has **never been executed** — this repository is PHP and has no Node in it. The in-repo proof is structural: every `operationId` has an `async` method, all three auth modes are present, and the braces balance (`tests/Feature/Api/SdkGeneratedClientsTest.php`). To close it: `cd sdks/js && node -e "require('./index.js')"` to prove it loads, then run a real call against a live install with a key pair — `new Client({ baseUrl, publicKey, secretKey, auth: 'hmac' }).lists.listLists()`. A 401 `signature_invalid` means the canonical string differs; compare it against `App\Services\Api\HmacSigner` |
| **Python SDK test suite (F-Endpoints-to-impleme-028)** | Python 3.8+ | Same: `sdks/python` is generated and never executed here. To close it: `python -m compileall sdks/python` (proves every module parses — the f-string quoting in particular), `pip install ./sdks/python`, then `Client(base_url=…, auth="hmac").lists.list_lists()` against a live install. Also walk a paginated endpoint (`list_subscribers_all`) on a list with more than one page and confirm the item count matches `meta.pagination.total` |
| **SDK regeneration after an API change** | — | Adding an `/api/v1` route without documenting it already fails `ApiOpenApiTest`. Documenting it without regenerating fails `SdkGeneratedClientsTest`. The fix is always `php artisan emp:sdk-generate`, never a hand edit — every generated file says so in its header |
| **Multi-step form with scripting disabled (F-2.7-004)** | A browser with JavaScript turned off | The degrade is feature-tested (all steps rendered visible, `[data-emp-nav] hidden`, one submit button). What a real browser adds is the visual judgement: open the hosted page with scripting off and confirm you get ONE long form that submits and validates in a single POST, then turn scripting on and confirm the same document pages into steps with a working progress bar |
| **Multi-step form inside a third-party page (F-2.7-004)** | A site on another domain | Paste the JS snippet into an external page and step through the form. The per-step call is a CORS POST to `/forms/{uid}/step` with `credentials: "omit"`; confirm the browser does not block it and that a bad value on step 1 is reported before step 2 appears |
| **A/B assignment stickiness across sessions (F-2.7-013)** | Two browsers, one with third-party cookies blocked | Assignment is a first-party cookie on the platform domain, which is a THIRD-party cookie when the form is embedded elsewhere. With cookies allowed, confirm the same arm is served across reloads and days. With third-party cookies blocked, stickiness degrades to per-page-load — the submission is still credited correctly, because the arm also travels in the posted `emp_variant` field. Confirm the per-arm view/submission counts in Forms → Analytics move as expected |

## Reporting read replica

| Area | Needs | How to verify |
|---|---|---|
| **Reporting read replica (§4.6 F-4.6-007)** | A **real MySQL 8 primary with at least one replica** — none exists on the development machine (D-03) | The routing MECHANISM is proven end to end in `tests/Feature/Performance/ReadReplicaTest.php` against **two real SQLite files**: a select inside `ReadReplica::run()` is shown to hit the replica file and a write inside the same wrapper is shown to land in the primary file. Laravel's read/write split is driver-generic, so that exercises the same code path a MySQL pair would. What a real pair adds: (a) that `SHOW REPLICA STATUS` actually answers on your replica — it needs `REPLICATION CLIENT` on the reporting user, and a missing grant reads as *lag unknown*, which correctly routes everything back to the primary and looks like the feature doing nothing; (b) that a heavy report genuinely lands on the replica — check `SHOW PROCESSLIST` on both hosts while a campaign-report export runs; (c) that the lag guard trips — `STOP REPLICA` on the replica, run an export, and confirm it is served from the primary rather than from stale data. Setup, grants and the crontab line are in `docs/deploy-mysql.md` |
| **Replication heartbeat** | The same pair, plus cron on the primary | `routes/console.php` is owned by another work package, so `replica:heartbeat` ships as a standalone crontab line rather than a scheduler entry. Add it, wait two minutes, then confirm `SELECT beat_at FROM replica_heartbeat` **on the replica** trails `time()` by only a second or two. Clock skew between the two hosts distorts this measurement, which is why the `status` probe is tried first |
| **What is NOT routed** | — | Every queued reporting job is wrapped (`RunCampaignReportExportJob`, `RunReportBuilderExportJob`, `RunAdminLogExportJob`, `AdminOverviewExportJob`, `SendScheduledReportJob`). The **interactive Filament report and analytics pages are deliberately not** — a page render is a few aggregates in front of a waiting human, and it is the path most likely to be opened straight after a write. Extending the seam is a one-line change at the call site and needs no edit inside the reporting services; measure on a real pair before doing it |
