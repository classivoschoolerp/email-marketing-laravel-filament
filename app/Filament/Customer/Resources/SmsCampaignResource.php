<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources;

use App\Enums\ListFieldType;
use App\Filament\Customer\Resources\SmsCampaignResource\Pages;
use App\Models\Customer;
use App\Models\EmailList;
use App\Models\ListField;
use App\Models\ListSegment;
use App\Models\SmsCampaign;
use App\Models\SmsGatewayConfig;
use App\Services\Sms\SmsCampaignScheduler;
use App\Sms\SegmentCounter;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * SMS campaigns (spec §2.10 F-2.10-001/004/006): index + create with sender
 * id, merge-tag body, a live character/segment counter with unicode
 * detection, list/segment audience, scheduling with a timezone, and the
 * delivery counters. Gated by SmsCampaignPolicy (`sms.enabled`, D-42).
 *
 * The counter is computed by App\Sms\SegmentCounter — the same class the send
 * path bills with — so what the user sees is what the gateway charges.
 */
class SmsCampaignResource extends Resource
{
    protected static ?string $model = SmsCampaign::class;

    protected static ?string $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?string $slug = 'sms-campaigns';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('sms.campaigns.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sms.campaigns.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('sms.campaigns.navigation_label');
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
            $query->where('sms_campaigns.customer_id', $user->id);
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->label(__('sms.campaigns.name'))
                ->required()
                ->maxLength(191),

            Forms\Components\Section::make(__('sms.campaigns.audience_section'))->schema([
                Forms\Components\Select::make('list_id')
                    ->label(__('sms.campaigns.list'))
                    ->options(fn (): array => EmailList::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->required()
                    ->live(),

                Forms\Components\Select::make('segment_id')
                    ->label(__('sms.campaigns.segment'))
                    ->options(fn (Get $get): array => $get('list_id') === null
                        ? []
                        : ListSegment::query()->where('list_id', $get('list_id'))->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder('—'),

                Forms\Components\Select::make('phone_field_id')
                    ->label(__('sms.campaigns.phone_field'))
                    ->helperText(__('sms.campaigns.phone_field_help'))
                    ->options(fn (Get $get): array => $get('list_id') === null
                        ? []
                        : ListField::query()
                            ->where('list_id', $get('list_id'))
                            ->where('type', ListFieldType::Phone)
                            ->pluck('label', 'id')
                            ->all())
                    ->placeholder('—'),
            ])->columns(3),

            Forms\Components\Section::make(__('sms.campaigns.content_section'))->schema([
                Forms\Components\Select::make('sms_gateway_id')
                    ->label(__('sms.campaigns.gateway'))
                    ->helperText(__('sms.campaigns.gateway_help'))
                    ->options(fn (): array => SmsGatewayConfig::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->placeholder('—'),

                Forms\Components\TextInput::make('sender_id')
                    ->label(__('sms.campaigns.sender_id'))
                    ->maxLength(32),

                Forms\Components\Textarea::make('body')
                    ->label(__('sms.campaigns.body'))
                    ->helperText(__('sms.campaigns.body_help'))
                    ->rows(5)
                    ->required()
                    ->live(onBlur: true)
                    ->columnSpanFull(),

                Forms\Components\Placeholder::make('counter')
                    ->label('')
                    ->content(fn (Get $get): string => static::counterText((string) $get('body')))
                    ->hint(__('sms.campaigns.counter_hint'))
                    ->columnSpanFull(),

                Forms\Components\Toggle::make('shorten_links')
                    ->label(__('sms.campaigns.shorten_links'))
                    ->helperText(__('sms.campaigns.shorten_links_help'))
                    ->default(true)
                    ->columnSpanFull(),
            ])->columns(2),

            Forms\Components\Section::make(__('sms.campaigns.schedule_section'))->schema([
                Forms\Components\DateTimePicker::make('scheduled_at')
                    ->label(__('sms.campaigns.scheduled_at'))
                    ->seconds(false),

                Forms\Components\Select::make('timezone')
                    ->label(__('sms.campaigns.timezone'))
                    ->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                    ->searchable()
                    ->default(fn (): string => (string) (Filament::auth()->user()?->timezone ?: config('app.timezone'))),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('sms.campaigns.name'))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('sms.campaigns.status'))
                    ->badge()
                    ->color(fn (SmsCampaign $record): string => $record->statusColor())
                    ->formatStateUsing(fn (SmsCampaign $record): string => $record->statusLabel()),
                Tables\Columns\TextColumn::make('list.name')
                    ->label(__('sms.campaigns.list'))
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('recipients_total')
                    ->label(__('sms.campaigns.recipients_total'))
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('sent_count')
                    ->label(__('sms.campaigns.sent_count'))
                    ->numeric(),
                Tables\Columns\TextColumn::make('delivered_count')
                    ->label(__('sms.campaigns.delivered_count'))
                    ->numeric(),
                Tables\Columns\TextColumn::make('failed_count')
                    ->label(__('sms.campaigns.failed_count'))
                    ->numeric(),
                Tables\Columns\TextColumn::make('scheduled_at')
                    ->label(__('sms.campaigns.scheduled_at'))
                    ->dateTime()
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('sms.campaigns.status'))
                    ->options(collect(SmsCampaign::STATUSES)
                        ->mapWithKeys(fn (string $status): array => [$status => __('sms.status.'.$status)])
                        ->all()),
            ])
            ->actions([
                Tables\Actions\Action::make('sendNow')
                    ->label(__('sms.campaigns.send_now'))
                    ->icon('heroicon-o-paper-airplane')
                    ->requiresConfirmation()
                    ->modalDescription(__('sms.campaigns.send_now_confirm'))
                    ->authorize(fn (SmsCampaign $record): bool => Filament::auth()->user()?->can('send', $record) ?? false)
                    ->action(function (SmsCampaign $record): void {
                        app(SmsCampaignScheduler::class)->sendNow($record);

                        Notification::make()->title(__('sms.campaigns.queued'))->success()->send();
                    }),

                Tables\Actions\Action::make('schedule')
                    ->label(__('sms.campaigns.schedule'))
                    ->icon('heroicon-o-clock')
                    ->form([
                        Forms\Components\DateTimePicker::make('scheduled_at')
                            ->label(__('sms.campaigns.scheduled_at'))
                            ->seconds(false)
                            ->required(),
                        Forms\Components\Select::make('timezone')
                            ->label(__('sms.campaigns.timezone'))
                            ->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                            ->searchable()
                            ->required(),
                    ])
                    ->authorize(fn (SmsCampaign $record): bool => Filament::auth()->user()?->can('send', $record) ?? false)
                    ->action(function (SmsCampaign $record, array $data): void {
                        $scheduler = app(SmsCampaignScheduler::class);

                        $scheduler->schedule(
                            $record,
                            $scheduler->toUtc((string) $data['scheduled_at'], (string) $data['timezone']),
                            (string) $data['timezone'],
                        );

                        Notification::make()->title(__('sms.campaigns.scheduled'))->success()->send();
                    }),

                Tables\Actions\Action::make('cancel')
                    ->label(__('sms.campaigns.cancel'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (SmsCampaign $record): bool => $record->status === SmsCampaign::STATUS_SCHEDULED)
                    ->authorize(fn (SmsCampaign $record): bool => Filament::auth()->user()?->can('update', $record) ?? false)
                    ->action(function (SmsCampaign $record): void {
                        $record->forceFill(['status' => SmsCampaign::STATUS_CANCELLED])->save();

                        Notification::make()->title(__('sms.campaigns.cancelled'))->success()->send();
                    }),

                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                // D-28 — re-filter to the acting tenant inside the bulk action.
                Tables\Actions\DeleteBulkAction::make()
                    ->using(function (Collection $records): void {
                        $user = Filament::auth()->user();

                        $records
                            ->filter(fn (SmsCampaign $record): bool => $user instanceof Customer
                                && $record->customer_id === $user->id)
                            ->each(fn (SmsCampaign $record) => $record->delete());
                    }),
            ]);
    }

    /** F-2.10-001 — the live character/segment counter with unicode detection. */
    public static function counterText(string $body): string
    {
        $count = app(SegmentCounter::class)->count($body);

        return __('sms.campaigns.counter', [
            'characters' => $count['characters'],
            'segments' => $count['segments'],
            'encoding' => strtoupper($count['encoding']),
            'remaining' => $count['remaining'],
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSmsCampaigns::route('/'),
            'create' => Pages\CreateSmsCampaign::route('/create'),
            'edit' => Pages\EditSmsCampaign::route('/{record}/edit'),
        ];
    }
}
