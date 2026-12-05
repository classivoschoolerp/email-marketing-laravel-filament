<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Api\Sdk\SdkGenerator;
use Illuminate\Console\Command;

/**
 * Regenerate the official client libraries from the OpenAPI document
 * (spec Part 5 F-Endpoints-to-impleme-028).
 *
 *     php artisan emp:sdk-generate            # all three languages
 *     php artisan emp:sdk-generate php        # one of php|js|python
 *
 * The output lands in `sdks/{language}` and NOWHERE else — never in `app/`,
 * `public/` or `vendor/`. Nothing else in the application reads those files at
 * runtime; they are a shipped artifact for API consumers.
 */
class SdkGenerateCommand extends Command
{
    protected $signature = 'emp:sdk-generate
        {language? : php, js or python — omit for all three}
        {--root= : Write under this directory instead of the application base path}';

    protected $description = 'Generate the official PHP / JS / Python SDKs from the OpenAPI document';

    public function handle(SdkGenerator $generator): int
    {
        $language = $this->argument('language');
        $languages = $language === null ? SdkGenerator::LANGUAGES : [(string) $language];

        foreach ($languages as $candidate) {
            if (! in_array($candidate, SdkGenerator::LANGUAGES, true)) {
                $this->error(__('api.sdk.unknown_language', [
                    'language' => $candidate,
                    'languages' => implode(', ', SdkGenerator::LANGUAGES),
                ]));

                return self::FAILURE;
            }
        }

        $root = (string) ($this->option('root') ?: base_path());
        $total = 0;

        foreach ($languages as $candidate) {
            $written = $generator->write($candidate, $root);
            $total += count($written);

            $this->line(__('api.sdk.written', [
                'language' => $candidate,
                'count' => count($written),
                'directory' => SdkGenerator::directory($candidate),
            ]));

            foreach ($written as $path) {
                $this->line('  '.$path);
            }
        }

        $this->newLine();
        $this->info(__('api.sdk.done', ['count' => $total]));
        $this->line(__('api.sdk.not_published'));

        return self::SUCCESS;
    }
}
