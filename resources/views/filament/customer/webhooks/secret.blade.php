{{-- WP-32 §2.14.2 F-2.14.2-001 — HMAC signing secret. --}}
<div class="space-y-3 text-sm">
    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('webhooks.fields.secret') }}</div>
        <code class="mt-1 block select-all break-all rounded bg-warning-50 p-2 font-mono ring-1 ring-warning-300 dark:bg-warning-500/10"
            data-testid="webhook-secret">{{ $secret }}</code>
    </div>

    <p class="text-gray-500 dark:text-gray-400">{{ __('webhooks.fields.secret_help') }}</p>
</div>
