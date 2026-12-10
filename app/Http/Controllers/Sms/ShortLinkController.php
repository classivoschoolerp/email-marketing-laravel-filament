<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sms;

use App\Http\Controllers\Controller;
use App\Models\ShortLink;
use App\Models\SmsLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;

/**
 * Short-link redirect with click tracking (spec §2.10 F-2.10-007).
 *
 * Same design rule as the campaign tracking endpoints: the counter increment
 * is a direct indexed update, not a queue round-trip, so the redirect is not
 * delayed. The code is the access secret — there is no tenant segment in the
 * URL, and a code belonging to another customer is simply a different row.
 */
class ShortLinkController extends Controller
{
    public function __invoke(string $code): RedirectResponse
    {
        /** @var ShortLink|null $link */
        $link = ShortLink::withoutTenancy()->where('code', $code)->first();

        abort_if($link === null, 404);

        $link->forceFill([
            'clicks_count' => (int) $link->clicks_count + 1,
            'last_clicked_at' => Carbon::now(),
        ])->save();

        // Per-recipient attribution for the delivery report (F-2.10-006).
        if ($link->sms_log_id !== null) {
            SmsLog::withoutTenancy()->whereKey($link->sms_log_id)->increment('clicks_count');
        }

        return redirect()->away((string) $link->target_url, 302);
    }
}
