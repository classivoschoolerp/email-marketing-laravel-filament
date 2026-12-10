<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\SmsLogResource\Pages;

use App\Filament\Customer\Resources\SmsLogResource;
use Filament\Resources\Pages\ListRecords;

/** §2.10 F-2.10-006 SMS delivery reports (WP-32). */
class ListSmsLogs extends ListRecords
{
    protected static string $resource = SmsLogResource::class;
}
