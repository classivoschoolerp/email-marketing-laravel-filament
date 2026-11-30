<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\WebhookResource\Pages;

use App\Filament\Customer\Resources\WebhookResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

/** §2.14.2 outgoing webhooks index (WP-32). */
class ListWebhooks extends ListRecords
{
    protected static string $resource = WebhookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label(__('webhooks.resource.create')),
        ];
    }
}
