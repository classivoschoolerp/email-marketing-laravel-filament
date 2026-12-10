<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\SmsGatewayResource\Pages;

use App\Filament\Customer\Resources\SmsGatewayResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

/** §2.10 F-2.10-002 — edit a gateway. */
class EditSmsGateway extends EditRecord
{
    protected static string $resource = SmsGatewayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
