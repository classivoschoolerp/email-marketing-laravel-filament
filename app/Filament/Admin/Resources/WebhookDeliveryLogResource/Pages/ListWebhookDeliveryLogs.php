<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WebhookDeliveryLogResource\Pages;

use App\Filament\Admin\Resources\WebhookDeliveryLogResource;
use App\Models\WebhookDelivery;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListWebhookDeliveryLogs extends ListRecords
{
    protected static string $resource = WebhookDeliveryLogResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('reports.admin.webhook_deliveries.tabs.all')),
            'failed' => Tab::make(__('reports.admin.webhook_deliveries.tabs.failed'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('status', WebhookDelivery::STATUS_FAILED)),
            'pending' => Tab::make(__('reports.admin.webhook_deliveries.tabs.pending'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('status', WebhookDelivery::STATUS_PENDING)),
        ];
    }
}
