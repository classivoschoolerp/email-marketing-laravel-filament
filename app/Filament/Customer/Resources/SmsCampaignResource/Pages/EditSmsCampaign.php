<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\SmsCampaignResource\Pages;

use App\Filament\Customer\Resources\SmsCampaignResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

/** §2.10 F-2.10-001 — edit an SMS campaign while it is still editable. */
class EditSmsCampaign extends EditRecord
{
    protected static string $resource = SmsCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
