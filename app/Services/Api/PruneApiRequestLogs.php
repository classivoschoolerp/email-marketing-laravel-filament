<?php

declare(strict_types=1);

namespace App\Services\Api;

use App\Models\ApiRequestLog;
use App\Services\Settings\SettingsReader;

/**
 * Deletes api_request_logs rows older than the §3.25.7 retention window.
 *
 * Deliberately NOT a scheduled command: D-40 fixed the canonical cron-job list
 * and WP-19 may not add names to it. Instead the ApiRequestLogger middleware
 * invokes this with a 1-in-N lottery (config emp-api.log_prune_lottery), so a
 * busy API prunes itself and an idle API has nothing to prune. If the
 * coordinator later prefers scheduler wiring, this invokable drops straight
 * into a closure command.
 */
final class PruneApiRequestLogs
{
    /** @return int rows deleted */
    public function __invoke(): int
    {
        $days = SettingsReader::api()->requestLogRetentionDays();

        if ($days <= 0) {
            return 0; // 0 = keep forever (F-3.25.7-007).
        }

        return ApiRequestLog::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();
    }
}
