<?php

declare(strict_types=1);

namespace App\Services\Webhooks;

use App\Models\WebhookDelivery;

/**
 * Deletes webhook_deliveries rows older than the configured retention window
 * (config emp-webhooks.retention_days; 0 = keep forever per D-23).
 *
 * Invoked by a 1-in-N lottery from DeliverWebhookJob rather than a scheduled
 * command: D-40 fixed the canonical cron-job list and this WP may not add a
 * name to it (same precedent as PruneApiRequestLogs). Pending rows are never
 * pruned — a delivery still inside its retry schedule must survive.
 */
final class PruneWebhookDeliveries
{
    /** @return int rows deleted */
    public function __invoke(): int
    {
        $days = (int) config('emp-webhooks.retention_days', 30);

        if ($days <= 0) {
            return 0;
        }

        return WebhookDelivery::withoutTenancy()
            ->where('status', '!=', WebhookDelivery::STATUS_PENDING)
            ->where('created_at', '<', now()->subDays($days))
            ->delete();
    }
}
