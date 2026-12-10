<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\SmsGatewayResource\Pages;

use App\Filament\Customer\Resources\SmsGatewayResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

/** §2.10 F-2.10-002 SMS gateway index (WP-32). */
class ListSmsGateways extends ListRecords
{
    protected static string $resource = SmsGatewayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label(__('sms.gateways.create')),
        ];
    }
}
