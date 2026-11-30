<?php

declare(strict_types=1);

/*
 * Outgoing webhooks (WP-32 — spec §2.14.2).
 *
 * Retry maths (F-2.14.2-003): attempt N fails → the next attempt is scheduled
 * `backoff_seconds * 2^(N-1)` seconds later, capped at `max_backoff_seconds`,
 * until `max_attempts` attempts have been made. With the defaults below that
 * is 30s, 60s, 2m, 4m, 8m — roughly a 15-minute window before a delivery is
 * marked failed and left for manual replay.
 */
return [
    'max_attempts' => 5,

    'backoff_seconds' => 30,

    'max_backoff_seconds' => 3600,

    'timeout_seconds' => 10,

    // Response body characters kept in the delivery log.
    'response_log_bytes' => 2000,

    // Probability (1 in N deliveries) that the delivery job also prunes
    // webhook_deliveries rows older than `retention_days`. Piggybacked
    // pruning — D-40 froze the canonical cron-job list, so no new cron name
    // is introduced (same precedent as PruneApiRequestLogs).
    'prune_lottery' => 200,

    // 0 = keep forever (D-23 convention).
    'retention_days' => 30,
];
