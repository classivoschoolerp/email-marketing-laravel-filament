{{-- WP-19 §2.14.3 — self-contained API docs rendered from the OpenAPI 3.1 document (no CDN assets). --}}
<x-filament-panels::page>
    @php
        $methodColors = [
            'GET' => 'bg-info-100 text-info-800 dark:bg-info-500/20 dark:text-info-300',
            'POST' => 'bg-success-100 text-success-800 dark:bg-success-500/20 dark:text-success-300',
            'PUT' => 'bg-warning-100 text-warning-800 dark:bg-warning-500/20 dark:text-warning-300',
            'DELETE' => 'bg-danger-100 text-danger-800 dark:bg-danger-500/20 dark:text-danger-300',
        ];
        $typeLabel = function ($schema): string {
            $type = $schema['type'] ?? '';
            if (is_array($type)) { $type = implode('|', array_filter($type, fn ($t) => $t !== null)); }
            if (isset($schema['enum'])) { $type .= ' ('.implode(', ', array_map(fn ($v) => (string) $v, array_filter($schema['enum'], fn ($v) => $v !== null))).')'; }
            return $type === '' ? 'object' : $type;
        };
    @endphp

    <div class="space-y-8">
        {{-- Overview / authentication --}}
        <x-filament::section :heading="__('api.docs.authentication')">
            <div class="space-y-2 text-sm">
                <p>{{ __('api.docs.intro') }}</p>
                <p><span class="font-medium">{{ __('api.docs.base_url') }}:</span> <code class="font-mono">{{ $baseUrl }}</code></p>
                <p>{{ __('api.docs.auth_intro') }}</p>
                <ul class="list-disc space-y-1 ps-5">
                    <li>{{ __('api.docs.auth_headers') }}</li>
                    <li>{{ __('api.docs.auth_bearer') }}</li>
                    <li>{{ __('api.docs.auth_signature') }}</li>
                </ul>
                <p>{{ __('api.docs.pagination_help') }}</p>
                <p>{{ __('api.docs.coverage_note') }}</p>
                <p>
                    <a href="{{ $openApiUrl }}" target="_blank" rel="noopener"
                        class="font-medium text-primary-600 hover:underline dark:text-primary-400">
                        {{ __('api.docs.openapi_link') }}
                    </a>
                </p>
            </div>
        </x-filament::section>

        {{-- Endpoint groups --}}
        @foreach ($groups as $tag => $endpoints)
            <x-filament::section :heading="$tag" collapsible collapsed>
                <div class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach ($endpoints as $endpoint)
                        <div class="space-y-4 py-6 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded px-2 py-0.5 text-xs font-bold {{ $methodColors[$endpoint['method']] ?? 'bg-gray-100 text-gray-800' }}">
                                    {{ $endpoint['method'] }}
                                </span>
                                <code class="font-mono text-sm">{{ $endpoint['path'] }}</code>
                            </div>

                            <p class="text-sm font-medium">{{ $endpoint['operation']['summary'] ?? '' }}</p>
                            @if (! empty($endpoint['operation']['description']))
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $endpoint['operation']['description'] }}</p>
                            @endif

                            {{-- Parameters --}}
                            <div>
                                <h4 class="mb-1 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">{{ __('api.docs.parameters') }}</h4>
                                @if ($endpoint['parameters'] === [])
                                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('api.docs.no_parameters') }}</p>
                                @else
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left text-sm">
                                            <thead>
                                                <tr class="border-b text-xs uppercase text-gray-500 dark:text-gray-400">
                                                    <th class="py-1.5 pe-3">{{ __('api.docs.name') }}</th>
                                                    <th class="py-1.5 pe-3">{{ __('api.docs.located_in') }}</th>
                                                    <th class="py-1.5 pe-3">{{ __('api.docs.type') }}</th>
                                                    <th class="py-1.5 pe-3">{{ __('api.docs.required') }}</th>
                                                    <th class="py-1.5">{{ __('api.docs.description') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($endpoint['parameters'] as $parameter)
                                                    <tr class="border-b border-gray-100 dark:border-gray-800">
                                                        <td class="py-1.5 pe-3 font-mono">{{ $parameter['name'] ?? '' }}</td>
                                                        <td class="py-1.5 pe-3">{{ $parameter['in'] ?? '' }}</td>
                                                        <td class="py-1.5 pe-3">{{ $typeLabel($parameter['schema'] ?? []) }}</td>
                                                        <td class="py-1.5 pe-3">{{ ($parameter['required'] ?? false) ? '✓' : '—' }}</td>
                                                        <td class="py-1.5">{{ $parameter['description'] ?? '' }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>

                            {{-- Request body --}}
                            @if ($endpoint['body'] !== null && ! empty($endpoint['body']['properties']))
                                <div>
                                    <h4 class="mb-1 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">{{ __('api.docs.request_body') }}</h4>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left text-sm">
                                            <thead>
                                                <tr class="border-b text-xs uppercase text-gray-500 dark:text-gray-400">
                                                    <th class="py-1.5 pe-3">{{ __('api.docs.name') }}</th>
                                                    <th class="py-1.5 pe-3">{{ __('api.docs.type') }}</th>
                                                    <th class="py-1.5 pe-3">{{ __('api.docs.required') }}</th>
                                                    <th class="py-1.5">{{ __('api.docs.description') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($endpoint['body']['properties'] as $name => $property)
                                                    <tr class="border-b border-gray-100 dark:border-gray-800">
                                                        <td class="py-1.5 pe-3 font-mono">{{ $name }}</td>
                                                        <td class="py-1.5 pe-3">{{ $typeLabel($property) }}</td>
                                                        <td class="py-1.5 pe-3">{{ in_array($name, $endpoint['body']['required'] ?? [], true) ? '✓' : '—' }}</td>
                                                        <td class="py-1.5">{{ $property['description'] ?? '' }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif

                            {{-- Responses --}}
                            <div>
                                <h4 class="mb-1 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">{{ __('api.docs.responses') }}</h4>
                                <div class="flex flex-wrap gap-2 text-sm">
                                    @foreach ($endpoint['operation']['responses'] ?? [] as $status => $response)
                                        <span class="rounded bg-gray-100 px-2 py-0.5 dark:bg-gray-800">
                                            <span class="font-mono font-semibold">{{ $status }}</span>
                                            <span class="text-gray-500 dark:text-gray-400">{{ $response['description'] ?? '' }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Code samples (F-2.14.3-002) --}}
                            <div>
                                <h4 class="mb-1 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">{{ __('api.docs.samples') }}</h4>
                                <div class="space-y-1">
                                    @foreach (['curl' => 'cURL', 'php' => 'PHP', 'javascript' => 'JavaScript', 'python' => 'Python'] as $key => $label)
                                        <details class="group rounded border border-gray-200 dark:border-gray-700">
                                            <summary class="cursor-pointer select-none px-3 py-1.5 text-sm font-medium">{{ $label }}</summary>
                                            <pre class="overflow-x-auto border-t border-gray-200 bg-gray-50 p-3 text-xs dark:border-gray-700 dark:bg-gray-900"><code>{{ $endpoint['samples'][$key] }}</code></pre>
                                        </details>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
