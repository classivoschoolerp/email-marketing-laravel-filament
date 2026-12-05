<?php

declare(strict_types=1);

namespace App\Services\Api;

/**
 * Generates per-endpoint request samples (cURL, PHP, JavaScript, Python) from
 * the OpenAPI document for the §2.14.3 docs page (F-2.14.3-002). Sample code
 * is developer documentation content, generated straight from the spec.
 */
final class CodeSampleGenerator
{
    /**
     * @param  array<string, mixed>  $spec  full OpenAPI document
     * @param  array<string, mixed>  $operation
     * @return array<string, string>  language key => snippet
     */
    public function samples(array $spec, string $method, string $path, array $operation): array
    {
        $method = strtoupper($method);
        $url = rtrim((string) ($spec['servers'][0]['url'] ?? '/api/v1'), '/').$path;
        $body = $this->exampleBody($spec, $operation);
        $json = $body === null ? null : json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return [
            'curl' => $this->curl($method, $url, $json),
            'php' => $this->php($method, $url, $json),
            'javascript' => $this->javascript($method, $url, $json),
            'python' => $this->python($method, $url, $body),
        ];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>|null
     */
    private function exampleBody(array $spec, array $operation): ?array
    {
        $schema = $operation['requestBody']['content']['application/json']['schema'] ?? null;

        if ($schema === null) {
            return null;
        }

        if (isset($schema['$ref'])) {
            $schema = $this->resolveRef($spec, (string) $schema['$ref']);
        }

        if (isset($schema['example']) && is_array($schema['example'])) {
            return $schema['example'];
        }

        // Fall back to required properties with type-shaped placeholders.
        $body = [];

        foreach ((array) ($schema['required'] ?? []) as $name) {
            $property = $schema['properties'][$name] ?? [];
            $type = $property['type'] ?? 'string';
            $type = is_array($type) ? ($type[0] ?? 'string') : $type;

            $body[$name] = match ($type) {
                'integer', 'number' => 0,
                'boolean' => true,
                'array' => [],
                'object' => new \stdClass,
                default => 'value',
            };
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    public function resolveRef(array $spec, string $ref): array
    {
        $segments = explode('/', ltrim($ref, '#/'));
        $node = $spec;

        foreach ($segments as $segment) {
            if (! is_array($node) || ! array_key_exists($segment, $node)) {
                return [];
            }

            $node = $node[$segment];
        }

        return is_array($node) ? $node : [];
    }

    private function curl(string $method, string $url, ?string $json): string
    {
        $lines = [
            'curl -X '.$method.' "'.$url.'" \\',
            '  -H "X-API-KEY: YOUR_PUBLIC_KEY" \\',
            '  -H "X-API-SECRET: YOUR_SECRET_KEY" \\',
            '  -H "Accept: application/json"'.($json !== null ? ' \\' : ''),
        ];

        if ($json !== null) {
            $lines[] = '  -H "Content-Type: application/json" \\';
            $lines[] = "  -d '".$json."'";
        }

        return implode("\n", $lines);
    }

    private function php(string $method, string $url, ?string $json): string
    {
        $body = $json !== null
            ? "\ncurl_setopt(\$ch, CURLOPT_POSTFIELDS, '".$json."');"
            : '';

        return <<<PHP
<?php

\$ch = curl_init('{$url}');
curl_setopt(\$ch, CURLOPT_CUSTOMREQUEST, '{$method}');
curl_setopt(\$ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt(\$ch, CURLOPT_HTTPHEADER, [
    'X-API-KEY: YOUR_PUBLIC_KEY',
    'X-API-SECRET: YOUR_SECRET_KEY',
    'Accept: application/json',
    'Content-Type: application/json',
]);{$body}

\$response = json_decode(curl_exec(\$ch), true);
curl_close(\$ch);
PHP;
    }

    private function javascript(string $method, string $url, ?string $json): string
    {
        $body = $json !== null ? ",\n  body: JSON.stringify(".$json.')' : '';

        return <<<JS
const response = await fetch('{$url}', {
  method: '{$method}',
  headers: {
    'X-API-KEY': 'YOUR_PUBLIC_KEY',
    'X-API-SECRET': 'YOUR_SECRET_KEY',
    'Accept': 'application/json',
    'Content-Type': 'application/json',
  }{$body},
});

const payload = await response.json();
JS;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function python(string $method, string $url, ?array $body): string
    {
        $json = $body === null
            ? ''
            : ",\n    json=".$this->pythonLiteral($body);

        return <<<PY
import requests

response = requests.request(
    "{$method}",
    "{$url}",
    headers={
        "X-API-KEY": "YOUR_PUBLIC_KEY",
        "X-API-SECRET": "YOUR_SECRET_KEY",
        "Accept": "application/json",
    }{$json},
)

payload = response.json()
PY;
    }

    private function pythonLiteral(mixed $value): string
    {
        $encoded = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        // JSON literals map onto Python except these three keywords.
        return str_replace(['true', 'false', 'null'], ['True', 'False', 'None'], (string) $encoded);
    }
}
