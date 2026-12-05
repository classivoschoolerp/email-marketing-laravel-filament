{{-- WP-19 §2.14.1 — reveal-once secret modal. Rendered exactly once, right after create/regenerate. --}}
<div class="space-y-4 text-sm">
    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('api.keys.name') }}</div>
        <div class="mt-1">{{ $name }}</div>
    </div>

    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('api.keys.public_key') }}</div>
        <code class="mt-1 block select-all break-all rounded bg-gray-100 p-2 font-mono dark:bg-gray-800"
            data-testid="api-key-public">{{ $publicKey }}</code>
    </div>

    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('api.keys.secret') }}</div>
        <code class="mt-1 block select-all break-all rounded bg-warning-50 p-2 font-mono ring-1 ring-warning-300 dark:bg-warning-500/10"
            data-testid="api-key-secret">{{ $secret }}</code>
    </div>
</div>
