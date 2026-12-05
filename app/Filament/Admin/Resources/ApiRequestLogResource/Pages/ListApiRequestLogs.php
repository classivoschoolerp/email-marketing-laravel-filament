<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ApiRequestLogResource\Pages;

use App\Filament\Admin\Resources\ApiRequestLogResource;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListApiRequestLogs extends ListRecords
{
    protected static string $resource = ApiRequestLogResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('reports.admin.api_requests.tabs.all')),
            'errors' => Tab::make(__('reports.admin.api_requests.tabs.errors'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', '>=', 400)),
            'slow' => Tab::make(__('reports.admin.api_requests.tabs.slow', ['ms' => ApiRequestLogResource::SLOW_MS]))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->where('duration_ms', '>=', ApiRequestLogResource::SLOW_MS)),
        ];
    }
}
