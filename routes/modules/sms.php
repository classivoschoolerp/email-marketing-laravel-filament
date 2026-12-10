<?php

declare(strict_types=1);

use App\Console\Commands\SmsSendCommand;
use App\Http\Controllers\Sms\ShortLinkController;
use App\Http\Controllers\Sms\SmsWebhookController;
use App\Sms\SmsGatewayRegistry;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| SMS / multichannel (WP-32 — spec §2.10)
|--------------------------------------------------------------------------
| Auto-registered with the web middleware group by ModulesServiceProvider.
|
| Container + scheduler wiring lives here for the same reason DriverRegistry
| lives in routes/modules/sending.php: bootstrap/providers.php is frozen
| mid-wave (D-41 / D-51). Both are incompatible with `route:cache` and must
| move into a provider before that is enabled.
*/

app()->singleton(SmsGatewayRegistry::class);

/*
 * Scheduled-campaign sweep (F-2.10-004). The primary trigger is a delayed
 * StartSmsCampaignJob queued when the campaign is scheduled; this sweep is
 * the self-heal for a queue that was down. See SmsSendCommand for why it is
 * not a §0.6 RunsAsCronJob (D-40 froze CronSettings::KNOWN_JOBS).
 */
Schedule::command(SmsSendCommand::JOB_NAME)->everyMinute()->withoutOverlapping();

// Link shortener redirect (F-2.10-007). Generous limit: this is a click path.
Route::get(trim((string) config('emp-sms.short_link_prefix', 's'), '/').'/{code}', ShortLinkController::class)
    ->middleware('throttle:120,1')
    ->name('sms.short_link');

/*
 * Inbound gateway webhooks (F-2.10-005 STOP keywords, F-2.10-006 delivery
 * reports). Machine endpoints: no session, therefore no CSRF token — the
 * gateway uid in the path is the addressing secret and resolves the tenant.
 */
Route::prefix('sms/webhook/{gateway_uid}')
    ->middleware('throttle:300,1')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->group(function (): void {
        Route::post('inbound', [SmsWebhookController::class, 'inbound'])->name('sms.webhook.inbound');
        Route::post('delivery', [SmsWebhookController::class, 'delivery'])->name('sms.webhook.delivery');
    });
