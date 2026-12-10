<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\SmsGatewayResource\Pages;

use App\Filament\Customer\Resources\SmsGatewayResource;
use Filament\Resources\Pages\CreateRecord;

/** §2.10 F-2.10-002 — add a gateway. */
class CreateSmsGateway extends CreateRecord
{
    protected static string $resource = SmsGatewayResource::class;
}
