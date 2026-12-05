<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * POST /api/v1/events (F-Endpoints-to-impleme-021) — custom event ingestion
 * for automation triggers. `event` is a free-form name; D-92 decides what it
 * is allowed to become on the bus (see EventsController).
 */
final class StoreEventRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'event' => ['required', 'string', 'max:120'],
            'subscriber_uid' => ['required_without:email', 'nullable', 'string', 'max:64'],
            'email' => ['required_without:subscriber_uid', 'nullable', 'email', 'max:255'],
            'list_uid' => ['nullable', 'string', 'max:64'],
            'properties' => ['nullable', 'array'],
        ];
    }
}
