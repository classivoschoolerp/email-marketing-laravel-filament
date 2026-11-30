{{-- WP-32 §2.14.2 F-2.14.2-004 — verbatim request/response for one delivery. --}}
@php
    $pretty = static function (?string $raw): string {
        if ($raw === null || trim($raw) === '') {
            return '';
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded)
            ? (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : $raw;
    };
@endphp

<div class="space-y-4 text-sm">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
            <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('webhooks.deliveries.status') }}</div>
            <div class="mt-1">{{ __('webhooks.status.' . $delivery->status) }}</div>
        </div>
        <div>
            <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('webhooks.deliveries.attempts') }}</div>
            <div class="mt-1">{{ $delivery->attempts }}</div>
        </div>
    </div>

    @if ($delivery->error)
        <div>
            <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('webhooks.deliveries.error') }}</div>
            <div class="mt-1 text-danger-600">{{ $delivery->error }}</div>
        </div>
    @endif

    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('webhooks.deliveries.request_headers') }}</div>
        <pre class="mt-1 max-h-40 overflow-auto rounded bg-gray-100 p-2 font-mono text-xs dark:bg-gray-800"
            data-testid="delivery-request-headers">{{ json_encode($delivery->request_headers ?? [], JSON_PRETTY_PRINT) }}</pre>
    </div>

    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('webhooks.deliveries.request_body') }}</div>
        <pre class="mt-1 max-h-64 overflow-auto rounded bg-gray-100 p-2 font-mono text-xs dark:bg-gray-800"
            data-testid="delivery-request-body">{{ $pretty($delivery->request_body) }}</pre>
    </div>

    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('webhooks.deliveries.response_body') }}</div>
        <pre class="mt-1 max-h-64 overflow-auto rounded bg-gray-100 p-2 font-mono text-xs dark:bg-gray-800"
            data-testid="delivery-response-body">{{ $pretty($delivery->response_body) }}</pre>
    </div>
</div>
