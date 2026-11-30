<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\Concerns\ExportsAdminLogs;
use App\Filament\Admin\Resources\WebhookDeliveryLogResource\Pages;
use App\Models\Customer;
use App\Models\Scopes\CustomerScope;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * §3.27 F-3.27-010 — the webhook delivery log viewer (WP-40).
 *
 * Cross-tenant read-only view of `webhook_deliveries`, reusing the WP-32
 * customer detail partial verbatim so the operator and the customer read the
 * exact same request/response bodies.
 *
 * No replay action: re-delivering a payload to a tenant's endpoint is a
 * customer action with customer consequences (WebhookDeliveryPolicy::replay
 * denies the admin guard outright).
 */
class WebhookDeliveryLogResource extends Resource
{
    use ExportsAdminLogs;

    protected static ?string $model = WebhookDelivery::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-path-rounded-square';
    protected static ?string $navigationGroup = 'Deliverability';

    protected static ?string $slug = 'logs/webhook-deliveries';

    protected static ?int $navigationSort = 120;

    public static function getNavigationGroup(): ?string
    {
        return __('blacklist.admin_nav_group');
    }

    public static function getNavigationLabel(): string
    {
        return __('reports.admin.webhook_deliveries.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('reports.admin.webhook_deliveries.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('reports.admin.webhook_deliveries.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScope(CustomerScope::class)
            ->with(['customer', 'webhook']);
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

                Tables\Columns\TextColumn::make('customer.email')
                    ->label(__('reports.overviews.columns.customer'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('event')
                    ->label(__('reports.admin.webhook_deliveries.event'))
                    ->badge()
                    ->searchable(),

                Tables\Columns\TextColumn::make('url')
                    ->label(__('reports.admin.webhook_deliveries.url'))
                    ->searchable()
                    ->limit(50)
                    ->tooltip(fn (WebhookDelivery $record): ?string => $record->url),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('reports.columns.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('webhooks.status.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        WebhookDelivery::STATUS_SUCCESS => 'success',
                        WebhookDelivery::STATUS_FAILED => 'danger',
                        default => 'warning',
                    }),

                Tables\Columns\TextColumn::make('response_status')
                    ->label(__('reports.admin.webhook_deliveries.response_status'))
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('attempts')
                    ->label(__('reports.admin.webhook_deliveries.attempts'))
                    ->sortable(),

                Tables\Columns\TextColumn::make('duration_ms')
                    ->label(__('reports.admin.webhook_deliveries.duration'))
                    ->formatStateUsing(fn (?int $state): string => $state === null
                        ? '—'
                        : __('reports.admin.api_requests.duration_ms', ['ms' => $state]))
                    ->toggleable(),

                Tables\Columns\IconColumn::make('replay_of_id')
                    ->label(__('reports.admin.webhook_deliveries.is_replay'))
                    ->boolean()
                    ->getStateUsing(fn (WebhookDelivery $record): bool => $record->replay_of_id !== null)
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('error')
                    ->label(__('reports.admin.webhook_deliveries.error'))
                    ->limit(40)
                    ->placeholder('—')
                    ->tooltip(fn (WebhookDelivery $record): ?string => $record->error)
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->label(__('reports.overviews.filters.customer'))
                    ->options(fn (): array => Customer::query()->orderBy('email')->pluck('email', 'id')->all())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('webhook_id')
                    ->label(__('reports.admin.webhook_deliveries.webhook'))
                    ->options(fn (): array => Webhook::withoutTenancy()
                        ->orderBy('url')
                        ->pluck('url', 'id')
                        ->all())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('status')
                    ->label(__('reports.columns.status'))
                    ->options(fn (): array => [
                        WebhookDelivery::STATUS_PENDING => __('webhooks.status.pending'),
                        WebhookDelivery::STATUS_SUCCESS => __('webhooks.status.success'),
                        WebhookDelivery::STATUS_FAILED => __('webhooks.status.failed'),
                    ]),

                Tables\Filters\Filter::make('created')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label(__('reports.overviews.filters.created_from')),
                        Forms\Components\DatePicker::make('until')->label(__('reports.overviews.filters.created_until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->actions([
                Tables\Actions\Action::make('inspect')
                    ->label(__('reports.admin.webhook_deliveries.view'))
                    ->icon('heroicon-m-eye')
                    ->modalSubmitAction(false)
                    ->visible(fn (WebhookDelivery $record): bool => auth('admin')->user()?->can('view', $record) ?? false)
                    // The WP-32 customer partial, unchanged: one renderer, so
                    // the two audiences can never see different bodies.
                    ->modalContent(fn (WebhookDelivery $record): View => view(
                        'filament.customer.webhooks.delivery-detail',
                        ['delivery' => $record],
                    )),
            ])
            ->headerActions([static::logExportAction('webhook_deliveries')])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWebhookDeliveryLogs::route('/'),
        ];
    }
}
