<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\SubscriberStatus;
use App\Support\Api\ApiEnvelope;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/lists/{uid}/subscribers/bulk (F-Endpoints-to-impleme-004).
 * Payloads above emp-api.bulk_sync_threshold are queued in chunks; the hard
 * ceiling is emp-api.bulk_max_items.
 */
final class BulkSubscribersRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'subscribers' => ['required', 'array', 'min:1'],
            // Format is checked per row by ApiSubscriberWriter so one bad
            // address fails as an item instead of rejecting the whole batch.
            'subscribers.*.email' => ['required', 'string', 'max:255'],
            'subscribers.*.status' => ['nullable', Rule::enum(SubscriberStatus::class)],
            'subscribers.*.fields' => ['nullable', 'array'],
            'on_duplicate' => ['nullable', Rule::in(['update', 'skip'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $max = (int) config('emp-api.bulk_max_items', 10000);
        $subscribers = $this->input('subscribers');

        if (is_array($subscribers) && count($subscribers) > $max) {
            throw new HttpResponseException(ApiEnvelope::error(
                'bulk_too_large',
                __('api.errors.bulk_too_large', ['max' => $max]),
                422,
            ));
        }
    }
}
