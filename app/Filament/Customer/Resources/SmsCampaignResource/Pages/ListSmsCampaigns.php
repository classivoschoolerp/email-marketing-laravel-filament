<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\SmsCampaignResource\Pages;

use App\Filament\Customer\Resources\SmsCampaignResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

/** §2.10 F-2.10-001 SMS campaign index (WP-32). */
class ListSmsCampaigns extends ListRecords
{
    protected static string $resource = SmsCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label(__('sms.campaigns.create')),
        ];
    }
}
