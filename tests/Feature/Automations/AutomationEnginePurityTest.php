<?php

declare(strict_types=1);

use App\Jobs\Automations\AdvanceAutomationRunJob;
use App\Jobs\Automations\AutomationSendJob;
use App\Jobs\Automations\AutomationWebhookJob;
use App\Jobs\Automations\EnrollSubscribersJob;
use App\Jobs\Automations\ProcessAutomationEventJob;
use App\Support\Queue\Queues;
use Illuminate\Support\Facades\File;

/*
 * §H engine purity (WP-21, mirrors the WP-13 SendPathPurityTest): the
 * automation engine is plain Laravel — no Filament, no Livewire, no HTTP
 * controllers in the tick/advancement path. Plus the queue contract:
 * advancement rides Queues::AUTOMATION (docs/ARCHITECTURE.md rule 5).
 */

it('keeps the automation engine free of Filament, Livewire and HTTP controllers', function (): void {
    $paths = [
        app_path('Services/Automations'),
        app_path('Jobs/Automations'),
    ];

    $forbidden = [
        'use Filament\\',
        'use App\\Filament',
        'use Livewire\\',
        'use App\\Http\\Controllers',
        'use Illuminate\\Http\\Request',
    ];

    $offenders = [];

    foreach ($paths as $path) {
        foreach (File::allFiles($path) as $file) {
            $contents = $file->getContents();

            foreach ($forbidden as $import) {
                if (str_contains($contents, $import)) {
                    $offenders[] = $file->getRelativePathname().' → '.$import;
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('runs automation jobs on the automation queue', function (): void {
    expect((new AdvanceAutomationRunJob(1, 1, 0))->queue)->toBe(Queues::AUTOMATION)
        ->and((new AutomationSendJob(1, 1))->queue)->toBe(Queues::AUTOMATION)
        ->and((new ProcessAutomationEventJob(1, 'subscribed', 1))->queue)->toBe(Queues::AUTOMATION)
        ->and((new EnrollSubscribersJob(1, null, null, [], 'op'))->queue)->toBe(Queues::AUTOMATION)
        ->and((new AutomationWebhookJob(1))->queue)->toBe(Queues::WEBHOOKS);
});

it('exposes the idempotency key contracts', function (): void {
    expect((new AutomationSendJob(7, 9))->idempotencyKey())->toBe('automation-send:7:9')
        ->and((new AdvanceAutomationRunJob(7, 9, 123))->idempotencyKey())->toBe('automation-advance:7:9:123');
});
