<?php

declare(strict_types=1);

namespace App\Services\Api\Sdk;

/**
 * The honesty banner every generated SDK README carries (D-114).
 *
 * D-114 is the standing rule for shipped artifacts: they are asserted for
 * STRUCTURE and for binding to endpoints that really exist, never for vendor
 * acceptance. These libraries are not on Packagist, npm or PyPI, and only the
 * PHP one is executed by this repository's test suite. Saying so in the file a
 * developer opens first is the difference between an artifact and a claim.
 */
final class SdkReadme
{
    /** The sentence a test greps for; changing it changes the test. */
    public const NOT_PUBLISHED = 'NOT PUBLISHED';

    /** The sentence the JS and Python READMEs must additionally carry. */
    public const NOT_EXECUTED = 'NOT AUTOMATICALLY TESTED';

    public static function banner(
        string $registry,
        string $language,
        string $specVersion,
        int $resources,
        int $operations,
    ): string {
        $executed = $language === 'PHP'
            ? "This library **is** exercised by the platform's own test suite: it is required from\n"
                ."source, pointed at the application's routes and made to complete a real HMAC-signed\n"
                ."round trip (`tests/Feature/Api/SdkGeneratedClientsTest.php`)."
            : "> **".self::NOT_AUTOMATICALLY_TESTED."** — this repository is PHP and cannot execute\n"
                ."> {$language}. The generator's output is asserted for STRUCTURE only (every\n"
                ."> `operationId` has a method, all three auth modes are present, the file parses as\n"
                ."> plausible {$language}). Running the {$language} test suite is a manual step in\n"
                .'> `docs/e2e-checklist.md`.';

        return "> **".self::NOT_PUBLISHED." to {$registry}.** This library is GENERATED from the OpenAPI\n"
            ."> document at version {$specVersion} ({$resources} resources, {$operations} operations) by\n"
            ."> `php artisan emp:sdk-generate`. There is no published package and no release\n"
            ."> channel — install it from this directory. Do not hand-edit the generated files:\n"
            ."> re-run the generator instead, or the SDK will drift from the API it describes.\n\n"
            .$executed;
    }

    /** Alias kept as a constant reference so both spellings stay in step. */
    public const NOT_AUTOMATICALLY_TESTED = self::NOT_EXECUTED;
}
