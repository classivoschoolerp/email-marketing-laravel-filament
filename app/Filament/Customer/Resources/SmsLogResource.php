<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Resources\SmsLogResource\Pages;
use App\Models\Customer;
use App\Models\SmsCampaign;
use App\Models\SmsLog;
use Filament\Facades\Filament;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * SMS delivery reports (spec §2.10 F-2.10-006): sent, delivered, failed and
 * clicks on short links, per message. Read-only by policy — rows are written
 * by the send path and updated by the gateway's delivery-report webhook.
 */
class SmsLogResource extends Resource
{
    protected static ?string $model = SmsLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $slug = 'sms-logs';

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('sms.logs.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sms.logs.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('sms.logs.navigation_label');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('sms.nav_group');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Filament::auth()->user();

        if ($user instanceof Customer) {
            $query->where('sms_logs.customer_id', $user->id);
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]); // read-only resource
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->searchPlaceholder(__('sms.logs.search_placeholder'))
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('sms.logs.created_at'))
                    ->dateTime()
                    ->sortable(),
                Tables\Columns\TextColumn::make('to_number')
                    ->label(__('sms.logs.to_number'))
                    ->searchable(),
                Tables\Columns\TextColumn::make('body')
                    ->label(__('sms.logs.body'))
                    ->limit(40),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('sms.logs.status'))
                    ->badge()
                    ->color(fn (SmsLog $record): string => $record->statusColor())
                    ->formatStateUsing(fn (SmsLog $record): string => $record->statusLabel()),
                Tables\Columns\TextColumn::make('campaign.name')
                    ->label(__('sms.logs.campaign'))
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('source')
                    ->label(__('sms.logs.source'))
                    ->formatStateUsing(fn (string $state): string => __('sms.source.'.$state)),
                Tables\Columns\TextColumn::make('segments')
                    ->label(__('sms.logs.segments'))
                    ->numeric(),
                Tables\Columns\TextColumn::make('encoding')
                    ->label(__('sms.logs.encoding'))
                    ->formatStateUsing(fn (string $state): string => strtoupper($state)),
                Tables\Columns\TextColumn::make('clicks_count')
                    ->label(__('sms.logs.clicks'))
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('gateway_message_id')
                    ->label(__('sms.logs.gateway_message_id'))
                    ->limit(24)
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('error')
                    ->label(__('sms.logs.error'))
                    ->limit(40)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('delivered_at')
                    ->label(__('sms.logs.delivered_at'))
                    ->dateTime()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('sms.logs.filter_status'))
                    ->options(collect(SmsLog::STATUSES)
                        ->mapWithKeys(fn (string $status): array => [$status => __('sms.log_status.'.$status)])
                        ->all()),
                Tables\Filters\SelectFilter::make('source')
                    ->label(__('sms.logs.filter_source'))
                    ->options([
                        SmsLog::SOURCE_CAMPAIGN => __('sms.source.campaign'),
                        SmsLog::SOURCE_TRANSACTIONAL => __('sms.source.transactional'),
                        SmsLog::SOURCE_AUTOMATION => __('sms.source.automation'),
                    ]),
                Tables\Filters\SelectFilter::make('sms_campaign_id')
                    ->label(__('sms.logs.campaign'))
                    ->options(fn (): array => SmsCampaign::query()->pluck('name', 'id')->all()),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSmsLogs::route('/'),
        ];
    }
}
