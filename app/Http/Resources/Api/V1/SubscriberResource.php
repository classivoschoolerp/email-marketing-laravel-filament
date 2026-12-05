<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Subscriber;
use App\Services\Lists\FieldValueService;
use Illuminate\Http\Request;

/**
 * API shape of a subscriber (Part 5). Custom field values are exposed as a
 * TAG => value map ("fields") via FieldValueService, mirroring merge tags.
 */
final class SubscriberResource extends ApiResource
{
    protected function resourceAttributes(Request $request): array
    {
        /** @var Subscriber $subscriber */
        $subscriber = $this->resource;

        return [
            'uid' => $subscriber->uid,
            'email' => $subscriber->email,
            'status' => $subscriber->status?->value,
            'source' => $subscriber->source?->value,
            'ip' => $subscriber->ip,
            'subscribed_at' => $subscriber->subscribed_at?->toIso8601String(),
            'confirmed_at' => $subscriber->confirmed_at?->toIso8601String(),
            'unsubscribed_at' => $subscriber->unsubscribed_at?->toIso8601String(),
            'created_at' => $subscriber->created_at?->toIso8601String(),
            'updated_at' => $subscriber->updated_at?->toIso8601String(),
            'fields' => app(FieldValueService::class)->byTag($subscriber),
        ];
    }
}
