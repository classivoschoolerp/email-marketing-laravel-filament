{{-- WP-19 §2.14.1 F-2.14.1-006 — read-only per-key request log (latest 50 rows). --}}
<div class="overflow-x-auto text-sm">
    @if ($logs->isEmpty())
        <p class="text-gray-500 dark:text-gray-400">{{ __('api.keys.log_empty') }}</p>
    @else
        <table class="w-full text-left">
            <thead>
                <tr class="border-b text-xs uppercase text-gray-500 dark:text-gray-400">
                    <th class="py-2 pe-3">{{ __('api.keys.log_when') }}</th>
                    <th class="py-2 pe-3">{{ __('api.keys.log_method') }}</th>
                    <th class="py-2 pe-3">{{ __('api.keys.log_path') }}</th>
                    <th class="py-2 pe-3">{{ __('api.keys.log_status') }}</th>
                    <th class="py-2 pe-3">{{ __('api.keys.log_duration') }}</th>
                    <th class="py-2">{{ __('api.keys.log_ip') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($logs as $log)
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <td class="py-1.5 pe-3 whitespace-nowrap">{{ $log->created_at?->toDateTimeString() }}</td>
                        <td class="py-1.5 pe-3 font-mono">{{ $log->method }}</td>
                        <td class="py-1.5 pe-3 font-mono break-all">{{ $log->path }}</td>
                        <td class="py-1.5 pe-3">{{ $log->status }}</td>
                        <td class="py-1.5 pe-3">{{ $log->duration_ms }} ms</td>
                        <td class="py-1.5">{{ $log->ip }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
