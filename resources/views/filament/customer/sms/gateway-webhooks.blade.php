{{-- WP-32 §2.10 F-2.10-005/006 — the URLs to paste into the provider dashboard. --}}
<div class="space-y-4 text-sm">
    <p class="text-gray-500 dark:text-gray-400">{{ __('sms.gateways.webhook_help') }}</p>

    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('sms.gateways.inbound_url') }}</div>
        <code class="mt-1 block select-all break-all rounded bg-gray-100 p-2 font-mono dark:bg-gray-800"
            data-testid="sms-inbound-url">{{ $inbound }}</code>
    </div>

    <div>
        <div class="font-medium text-gray-500 dark:text-gray-400">{{ __('sms.gateways.delivery_url') }}</div>
        <code class="mt-1 block select-all break-all rounded bg-gray-100 p-2 font-mono dark:bg-gray-800"
            data-testid="sms-delivery-url">{{ $delivery }}</code>
    </div>
</div>
