<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\SmsLog;
use Illuminate\Http\Request;

/**
 * API shape of one SMS (Part 5 — §2.10 F-2.10-008). `id` is the log uid.
 */
final class SmsMessageResource extends ApiResource
{
    protected function resourceAttributes(Request $request): array
    {
        /** @var SmsLog $log */
        $log = $this->resource;

        return [
            'id' => $log->uid,
            'to' => $log->to_number,
            'body' => $log->body,
            'status' => $log->status,
            'sender_id' => $log->sender_id,
            'driver' => $log->driver,
            'gateway_message_id' => $log->gateway_message_id,
            'error' => $log->error,
            'segments' => (int) $log->segments,
            'encoding' => $log->encoding,
            'credits' => (int) $log->credits,
            'clicks' => (int) $log->clicks_count,
            'sent_at' => $log->sent_at?->toIso8601String(),
            'delivered_at' => $log->delivered_at?->toIso8601String(),
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }
}
