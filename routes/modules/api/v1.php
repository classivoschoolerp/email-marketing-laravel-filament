<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AutomationsController;
use App\Http\Controllers\Api\V1\BlacklistController;
use App\Http\Controllers\Api\V1\CampaignsController;
use App\Http\Controllers\Api\V1\CountriesController;
use App\Http\Controllers\Api\V1\DeliveryServersController;
use App\Http\Controllers\Api\V1\EventsController;
use App\Http\Controllers\Api\V1\ListFieldsController;
use App\Http\Controllers\Api\V1\ListsController;
use App\Http\Controllers\Api\V1\OpenApiController;
use App\Http\Controllers\Api\V1\SegmentsController;
use App\Http\Controllers\Api\V1\SmsController;
use App\Http\Controllers\Api\V1\SubscribersController;
use App\Http\Controllers\Api\V1\SuppressionListsController;
use App\Http\Controllers\Api\V1\TemplatesController;
use App\Http\Middleware\Api\ApiAuthenticate;
use App\Http\Middleware\Api\ApiCors;
use App\Http\Middleware\Api\ApiIpAllowlist;
use App\Http\Middleware\Api\ApiRateLimit;
use App\Http\Middleware\Api\ApiRequestLogger;
use App\Http\Middleware\Api\ApiScope;
use App\Support\Api\ApiEnvelope;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (WP-19 — spec Part 5, §2.14.1, §3.25.7)
|--------------------------------------------------------------------------
| Auto-registered by ModulesServiceProvider under the `api` middleware group
| with the /api prefix, so every route below already runs SubstituteBindings +
| ApiOffline (503 offline switch, WP-05). The v1 chain adds, outermost first:
|
|   ApiCors          D-38 — origins from ApiSettings at request time; wraps
|                    every response (401/429 included) and answers preflights.
|   ApiRequestLogger §3.25.7 logging toggle + retention lottery; outside auth
|                    so failed-auth and rate-limited calls are recorded too.
|   ApiAuthenticate  master switch (503) → key resolution (HMAC / pair /
|                    Bearer) → api.enabled permission → tenant binding.
|   ApiIpAllowlist   global allow/block lists + per-key whitelist.
|   ApiRateLimit     per-key minute/hour windows + X-RateLimit-* headers.
|   ApiScope         F-2.14.1-004 per-key scope selection; innermost so a
|                    scope denial still costs the caller a rate-limit slot.
|
| The trailing catch-all keeps 404s inside the envelope contract.
*/

/*
 * D-38: ApiSettings is the ONLY CORS authority for the API. The framework's
 * bundled cors defaults (no config/cors.php file exists — and it must never be
 * created/edited) would otherwise let the global HandleCors middleware stamp
 * `Access-Control-Allow-Origin: *` on every /api response and hijack
 * preflights. Removing `api/*` from the runtime config at module boot makes
 * HandleCors skip API routes entirely, leaving ApiCors (settings-driven, at
 * request time) in charge. Boot-time wiring from a route file follows the
 * D-41/D-51 precedent.
 */
config(['cors.paths' => array_values(array_diff((array) config('cors.paths', []), ['api/*']))]);

$chain = [ApiCors::class, ApiRequestLogger::class, ApiAuthenticate::class, ApiIpAllowlist::class, ApiRateLimit::class, ApiScope::class];

// Unauthenticated: the OpenAPI document + CORS preflights.
Route::middleware([ApiCors::class])->prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('openapi.json', OpenApiController::class)->name('openapi');
    Route::options('{any?}', static fn () => response()->noContent())
        ->where('any', '.*')
        ->name('preflight');
});

Route::middleware($chain)->prefix('v1')->name('api.v1.')->group(function (): void {
    // Lists (F-Endpoints-to-impleme-001/002)
    Route::get('lists', [ListsController::class, 'index'])->name('lists.index');
    Route::post('lists', [ListsController::class, 'store'])->name('lists.store');

    // Fixed segment before /lists/{uid} (F-Endpoints-to-impleme-007)
    Route::post('lists/subscribers/unsubscribe-by-email-from-all-lists', [SubscribersController::class, 'unsubscribeByEmailFromAllLists'])
        ->name('lists.subscribers.unsubscribe-everywhere');

    Route::get('lists/{uid}', [ListsController::class, 'show'])->name('lists.show');
    Route::put('lists/{uid}', [ListsController::class, 'update'])->name('lists.update');
    Route::delete('lists/{uid}', [ListsController::class, 'destroy'])->name('lists.destroy');

    // Subscribers (F-Endpoints-to-impleme-003..006)
    Route::get('lists/{uid}/subscribers', [SubscribersController::class, 'index'])->name('lists.subscribers.index');
    Route::post('lists/{uid}/subscribers', [SubscribersController::class, 'store'])->name('lists.subscribers.store');
    Route::post('lists/{uid}/subscribers/bulk', [SubscribersController::class, 'bulk'])->name('lists.subscribers.bulk');
    Route::get('lists/{uid}/subscribers/search-by-email', [SubscribersController::class, 'searchByEmail'])->name('lists.subscribers.search');
    Route::get('lists/{uid}/subscribers/{subscriberUid}', [SubscribersController::class, 'show'])->name('lists.subscribers.show');
    Route::put('lists/{uid}/subscribers/{subscriberUid}', [SubscribersController::class, 'update'])->name('lists.subscribers.update');
    Route::delete('lists/{uid}/subscribers/{subscriberUid}', [SubscribersController::class, 'destroy'])->name('lists.subscribers.destroy');
    Route::put('lists/{uid}/subscribers/{subscriberUid}/unsubscribe', [SubscribersController::class, 'unsubscribe'])->name('lists.subscribers.unsubscribe');

    // Custom fields (F-Endpoints-to-impleme-008)
    Route::get('lists/{uid}/fields', [ListFieldsController::class, 'index'])->name('lists.fields.index');
    Route::post('lists/{uid}/fields', [ListFieldsController::class, 'store'])->name('lists.fields.store');
    Route::get('lists/{uid}/fields/{fieldId}', [ListFieldsController::class, 'show'])->whereNumber('fieldId')->name('lists.fields.show');
    Route::put('lists/{uid}/fields/{fieldId}', [ListFieldsController::class, 'update'])->whereNumber('fieldId')->name('lists.fields.update');
    Route::delete('lists/{uid}/fields/{fieldId}', [ListFieldsController::class, 'destroy'])->whereNumber('fieldId')->name('lists.fields.destroy');

    // Segments (F-Endpoints-to-impleme-009)
    Route::get('lists/{uid}/segments', [SegmentsController::class, 'index'])->name('lists.segments.index');
    Route::post('lists/{uid}/segments', [SegmentsController::class, 'store'])->name('lists.segments.store');
    Route::get('lists/{uid}/segments/{segmentUid}', [SegmentsController::class, 'show'])->name('lists.segments.show');
    Route::put('lists/{uid}/segments/{segmentUid}', [SegmentsController::class, 'update'])->name('lists.segments.update');
    Route::delete('lists/{uid}/segments/{segmentUid}', [SegmentsController::class, 'destroy'])->name('lists.segments.destroy');

    // Campaigns (F-Endpoints-to-impleme-010..013)
    Route::get('campaigns', [CampaignsController::class, 'index'])->name('campaigns.index');
    Route::post('campaigns', [CampaignsController::class, 'store'])->name('campaigns.store');
    Route::get('campaigns/{uid}', [CampaignsController::class, 'show'])->name('campaigns.show');
    Route::put('campaigns/{uid}', [CampaignsController::class, 'update'])->name('campaigns.update');
    Route::delete('campaigns/{uid}', [CampaignsController::class, 'destroy'])->name('campaigns.destroy');
    Route::put('campaigns/{uid}/pause-unpause', [CampaignsController::class, 'pauseUnpause'])->name('campaigns.pause-unpause');
    Route::get('campaigns/{uid}/stats', [CampaignsController::class, 'stats'])->name('campaigns.stats');
    Route::get('campaigns/{uid}/bounces', [CampaignsController::class, 'bounces'])->name('campaigns.bounces');
    Route::get('campaigns/{uid}/opens', [CampaignsController::class, 'opens'])->name('campaigns.opens');
    Route::get('campaigns/{uid}/clicks', [CampaignsController::class, 'clicks'])->name('campaigns.clicks');
    Route::get('campaigns/{uid}/unsubscribes', [CampaignsController::class, 'unsubscribes'])->name('campaigns.unsubscribes');
    Route::get('campaigns/{uid}/delivery-logs', [CampaignsController::class, 'deliveryLogs'])->name('campaigns.delivery-logs');

    // Templates (F-Endpoints-to-impleme-014)
    Route::get('templates', [TemplatesController::class, 'index'])->name('templates.index');
    Route::post('templates', [TemplatesController::class, 'store'])->name('templates.store');
    Route::get('templates/{uid}', [TemplatesController::class, 'show'])->name('templates.show');
    Route::put('templates/{uid}', [TemplatesController::class, 'update'])->name('templates.update');
    Route::delete('templates/{uid}', [TemplatesController::class, 'destroy'])->name('templates.destroy');

    // Delivery servers (F-Endpoints-to-impleme-015). Reads include the system
    // rows assigned to the tenant's group; writes on those answer 403 (D-53).
    Route::get('delivery-servers', [DeliveryServersController::class, 'index'])->name('delivery-servers.index');
    Route::post('delivery-servers', [DeliveryServersController::class, 'store'])->name('delivery-servers.store');
    Route::get('delivery-servers/{uid}', [DeliveryServersController::class, 'show'])->name('delivery-servers.show');
    Route::put('delivery-servers/{uid}', [DeliveryServersController::class, 'update'])->name('delivery-servers.update');
    Route::delete('delivery-servers/{uid}', [DeliveryServersController::class, 'destroy'])->name('delivery-servers.destroy');

    // Automations (F-Endpoints-to-impleme-020) — reuses the WP-21 Enroller.
    Route::post('automations/{uid}/enroll', [AutomationsController::class, 'enroll'])->name('automations.enroll');

    // Custom events (F-Endpoints-to-impleme-021) — D-92 namespacing applies.
    Route::post('events', [EventsController::class, 'store'])->name('events.store');

    // Blacklist + suppression (F-Endpoints-to-impleme-018/019)
    Route::get('blacklist', [BlacklistController::class, 'index'])->name('blacklist.index');
    Route::post('blacklist', [BlacklistController::class, 'store'])->name('blacklist.store');
    Route::delete('blacklist/{email}', [BlacklistController::class, 'destroy'])->name('blacklist.destroy');
    Route::get('suppression-lists', [SuppressionListsController::class, 'index'])->name('suppression-lists.index');
    Route::post('suppression-lists', [SuppressionListsController::class, 'store'])->name('suppression-lists.store');
    Route::post('suppression-lists/{uid}/emails', [SuppressionListsController::class, 'addEmails'])->name('suppression-lists.emails');

    // Transactional SMS (WP-32 — §2.10 F-2.10-008).
    Route::post('sms/send', [SmsController::class, 'send'])->name('sms.send');
    Route::get('sms/{id}', [SmsController::class, 'show'])->name('sms.show');

    // Geo (F-Endpoints-to-impleme-023)
    Route::get('countries', [CountriesController::class, 'countries'])->name('countries');
    Route::get('zones', [CountriesController::class, 'zones'])->name('zones');

    // Envelope-shaped 404 for anything else under /api/v1.
    Route::any('{any}', static fn () => ApiEnvelope::error('not_found', __('api.errors.not_found'), 404))
        ->where('any', '.*')
        ->name('fallback');
});
