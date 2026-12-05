<?php

declare(strict_types=1);

/*
 * API module configuration (WP-19, spec Part 5 + §2.14.1).
 *
 * Runtime behaviour (enabled flag, signature requirement, IP lists, rate
 * limits, page-size cap, CORS origins, request logging) lives in ApiSettings
 * (§3.25.7) — these values are structural knobs only.
 */
return [
    // POST /lists/{uid}/subscribers/bulk payloads larger than this are queued;
    // smaller payloads run synchronously.
    'bulk_sync_threshold' => 500,

    // Chunk size for queued bulk subscriber imports.
    'bulk_chunk_size' => 250,

    // Hard ceiling for a single bulk payload (queued or not).
    'bulk_max_items' => 10000,

    // Default page size when the client sends no page[size]. Always additionally
    // capped by ApiSettings::max_records_per_page.
    'default_page_size' => 25,

    // Probability (1 in N requests) that the request logger also prunes expired
    // api_request_logs rows (retention from ApiSettings). Piggybacked pruning —
    // no dedicated cron name is introduced (see WP-19 notes).
    'log_prune_lottery' => 100,
];
