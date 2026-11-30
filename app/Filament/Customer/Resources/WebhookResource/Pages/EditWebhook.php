<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\WebhookResource\Pages;

use App\Filament\Customer\Resources\WebhookResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

/** §2.14.2 F-2.14.2-002/005 — edit subscriptions and the enabled flag. */
class EditWebhook extends EditRecord
{
    protected static string $resource = WebhookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
