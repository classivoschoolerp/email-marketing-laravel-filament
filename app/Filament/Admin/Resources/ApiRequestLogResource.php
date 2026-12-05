<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\ApiRequestLogResource\Pages;
use App\Filament\Admin\Resources\Concerns\ExportsAdminLogs;
use App\Models\ApiRequestLog;
use App\Models\Customer;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * §3.27 F-3.27-009 — the API request log viewer (WP-40).
 *
 * Reads the WP-19 `api_request_logs` table, which the ApiRequestLogger
 * middleware fills for every /api/v1 call (including unauthenticated ones —
 * that is the point of an audit trail). Strictly read-only: rows are pruned
 * by WP-19's own lottery against the §3.25.7 retention setting, never from
 * this screen.
 */
class ApiRequestLogResource extends Resource
{
    use ExportsAdminLogs;

    protected static ?string $model = ApiRequestLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-code-bracket-square';

    protected static ?string $navigationGroup = 'System Health';

    protected static ?string $slug = 'logs/api-requests';

    protected static ?int $navigationSort = 119;

    /** Requests at or above this duration are "slow" on the tabs. */
    public const SLOW_MS = 1000;

    public static function getNavigationGroup(): ?string
    {
        return __('reports.admin.nav_group');
    }

    public static function getNavigationLabel(): string
    {
        return __('reports.admin.api_requests.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('reports.admin.api_requests.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('reports.admin.api_requests.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        // api_request_logs is a global table (WP-19): a row may belong to no
        // customer at all, which is why it carries no tenant scope.
        return parent::getEloquentQuery()->with('apiKey');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('reports.columns.date'))
                    ->dateTime()
                    ->sortable(),

                Tables\Columns\TextColumn::make('method')
                    ->label(__('reports.admin.api_requests.method'))
                    ->badge()
                    ->color(fn (string $state): string => match (strtoupper($state)) {
                        'GET' => 'gray',
                        'POST' => 'success',
                        'PUT', 'PATCH' => 'warning',
                        'DELETE' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('path')
                    ->label(__('reports.admin.api_requests.path'))
                    ->searchable()
                    ->limit(60)
                    ->tooltip(fn (ApiRequestLog $record): ?string => $record->path),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('reports.columns.status'))
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state >= 500 => 'danger',
                        $state >= 400 => 'warning',
                        default => 'success',
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('apiKey.name')
                    ->label(__('reports.admin.api_requests.key'))
                    ->placeholder(__('reports.admin.api_requests.no_key'))
                    ->searchable(),

                Tables\Columns\TextColumn::make('duration_ms')
                    ->label(__('reports.admin.api_requests.duration'))
                    ->formatStateUsing(fn (int $state): string => __('reports.admin.api_requests.duration_ms', ['ms' => $state]))
                    ->color(fn (int $state): string => $state >= self::SLOW_MS ? 'warning' : 'gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('ip')
                    ->label(__('reports.columns.ip'))
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->label(__('reports.overviews.filters.customer'))
                    ->options(fn (): array => Customer::query()->orderBy('email')->pluck('email', 'id')->all())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('method')
                    ->label(__('reports.admin.api_requests.method'))
                    ->options(fn (): array => collect(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'])
                        ->mapWithKeys(fn (string $method): array => [$method => $method])
                        ->all()),

                Tables\Filters\SelectFilter::make('status_class')
                    ->label(__('reports.admin.api_requests.status_class'))
                    ->options(fn (): array => [
                        'success' => __('reports.admin.api_requests.classes.success'),
                        'client_error' => __('reports.admin.api_requests.classes.client_error'),
                        'server_error' => __('reports.admin.api_requests.classes.server_error'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'success' => $query->where('status', '<', 400),
                        'client_error' => $query->whereBetween('status', [400, 499]),
                        'server_error' => $query->where('status', '>=', 500),
                        default => $query,
                    }),

                Tables\Filters\Filter::make('created')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label(__('reports.overviews.filters.created_from')),
                        Forms\Components\DatePicker::make('until')->label(__('reports.overviews.filters.created_until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->headerActions([static::logExportAction('api_requests')])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApiRequestLogs::route('/'),
        ];
    }
}
