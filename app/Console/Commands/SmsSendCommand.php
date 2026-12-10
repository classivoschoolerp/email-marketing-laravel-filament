<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Sms\StartSmsCampaignJob;
use App\Services\Sms\SmsCampaignScheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * `sms:send` — picks up due scheduled SMS campaigns (spec §2.10 F-2.10-004).
 *
 * Deliberately NOT wrapped in RunsAsCronJob: that trait writes a cron_runs
 * row and consults the §3.25.11 per-job enable toggle, both keyed on
 * CronSettings::KNOWN_JOBS — a list D-40 froze, and which this work package
 * may not extend. The command is therefore a plain scheduled sweep, and the
 * §3.25.11 UI does not list it. Recorded in docs/sms.md; adding the name to
 * KNOWN_JOBS later is a one-line change that would make it a first-class
 * §0.6 job.
 *
 * The sweep is a SAFETY NET, not the primary mechanism: scheduling a campaign
 * also dispatches a delayed StartSmsCampaignJob. Running both is safe because
 * that job claims the campaign with a conditional scheduled → sending update.
 */
class SmsSendCommand extends Command
{
    public const JOB_NAME = 'sms:send';

    protected $signature = 'sms:send';

    protected $description = 'Dispatch SMS campaigns whose scheduled send time has arrived.';

    public function handle(SmsCampaignScheduler $scheduler): int
    {
        if (! Schema::hasTable('sms_campaigns')) {
            return self::SUCCESS;
        }

        $started = 0;

        foreach ($scheduler->due() as $campaign) {
            StartSmsCampaignJob::dispatch(
                (int) $campaign->id,
                $campaign->scheduled_at?->getTimestamp(),
            );

            $started++;
        }

        $this->info(__('sms.console.dispatched', ['count' => $started]));

        return self::SUCCESS;
    }
}
