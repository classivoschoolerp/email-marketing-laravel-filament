<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\GlobalBlacklistEmail;
use Illuminate\Http\Request;

/**
 * API shape of a blacklist entry (Part 5, F-Endpoints-to-impleme-018).
 * `scope` distinguishes install-wide rows from rows the customer owns (D-74).
 */
final class BlacklistEntryResource extends ApiResource
{
    protected function resourceAttributes(Request $request): array
    {
        /** @var GlobalBlacklistEmail $entry */
        $entry = $this->resource;

        return [
            'email' => $entry->email,
            'reason' => $entry->reason,
            'source' => $entry->source,
            'is_domain' => (bool) $entry->is_domain,
            'scope' => $entry->customer_id === null ? 'global' : 'customer',
            'created_at' => $entry->created_at?->toIso8601String(),
        ];
    }
}
