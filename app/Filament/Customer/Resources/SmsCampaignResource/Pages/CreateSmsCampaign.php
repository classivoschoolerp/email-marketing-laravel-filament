<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\SmsCampaignResource\Pages;

use App\Filament\Customer\Resources\SmsCampaignResource;
use Filament\Resources\Pages\CreateRecord;

/** §2.10 F-2.10-001 — create an SMS campaign (draft). */
class CreateSmsCampaign extends CreateRecord
{
    protected static string $resource = SmsCampaignResource::class;
}
