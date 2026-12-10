<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Resources\SmsGatewayResource\Pages;
use App\Models\Customer;
use App\Models\SmsGatewayConfig;
use App\Sms\SmsGatewayRegistry;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * SMS gateway configuration (spec §2.10 F-2.10-002).
 *
 * The per-driver fields are NOT hardcoded here: each adapter declares them
 * through SmsGateway::formSchema() and this resource maps those specs to
 * Filament components — exactly the DeliveryServerResource ↔ SendingDriver
 * arrangement, so a plugin vendor gets a working config form with no UI code
 * (docs/ARCHITECTURE.md rule 2).
 */
class SmsGatewayResource extends Resource
{
    protected static ?string $model = SmsGatewayConfig::class;

    protected static ?string $navigationIcon = 'heroicon-o-signal';

    protected static ?string $slug = 'sms-gateways';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('sms.gateways.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sms.gateways.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('sms.gateways.navigation_label');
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
            $query->where('sms_gateways.customer_id', $user->id);
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->label(__('sms.gateways.name'))
                ->required()
                ->maxLength(191),

            Forms\Components\Select::make('driver')
                ->label(__('sms.gateways.driver'))
                ->options(fn (): array => app(SmsGatewayRegistry::class)->options())
                ->required()
                ->live(),

            Forms\Components\Section::make(__('sms.gateways.credentials_section'))
                ->schema(fn (Get $get): array => static::driverFields((string) $get('driver')))
                ->visible(fn (Get $get): bool => (string) $get('driver') !== '')
                ->columns(2),

            Forms\Components\Toggle::make('is_default')
                ->label(__('sms.gateways.is_default')),

            Forms\Components\Toggle::make('is_active')
                ->label(__('sms.gateways.is_active'))
                ->default(true),
        ]);
    }

    /**
     * Map the driver's declarative field specs to Filament components.
     *
     * @return list<Forms\Components\Component>
     */
    public static function driverFields(string $driver): array
    {
        $registry = app(SmsGatewayRegistry::class);

        if ($driver === '' || ! $registry->has($driver)) {
            return [];
        }

        $components = [];

        foreach ($registry->driver($driver)->formSchema() as $field) {
            $name = (string) $field['name'];
            $label = __((string) $field['label']);
            $required = (bool) ($field['required'] ?? false);
            $help = isset($field['help']) ? __((string) $field['help']) : null;

            $component = match ((string) ($field['type'] ?? 'text')) {
                'password' => Forms\Components\TextInput::make($name)->password()->revealable(),
                'number' => Forms\Components\TextInput::make($name)->numeric(),
                'toggle' => Forms\Components\Toggle::make($name),
                'textarea' => Forms\Components\Textarea::make($name)->rows(4)->columnSpanFull(),
                'select' => Forms\Components\Select::make($name)->options((array) ($field['options'] ?? [])),
                default => Forms\Components\TextInput::make($name)->maxLength(255),
            };

            $component = $component->label($label)->required($required);

            if ($help !== null) {
                $component = $component->helperText($help);
            }

            if (array_key_exists('default', $field) && $field['default'] !== null) {
                $component = $component->default($field['default']);
            }

            $components[] = $component;
        }

        return $components;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('sms.gateways.name'))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('driver')
                    ->label(__('sms.gateways.driver'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => app(SmsGatewayRegistry::class)->options()[$state] ?? $state),
                Tables\Columns\TextColumn::make('sender_id')
                    ->label(__('sms.gateway.sender_id'))
                    ->placeholder('—'),
                Tables\Columns\IconColumn::make('is_default')
                    ->label(__('sms.gateways.is_default'))
                    ->boolean(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label(__('sms.gateways.is_active'))
                    ->boolean(),
            ])
            ->actions([
                Tables\Actions\Action::make('webhookUrls')
                    ->label(__('sms.gateways.webhooks_section'))
                    ->icon('heroicon-o-link')
                    ->modalHeading(__('sms.gateways.webhooks_section'))
                    ->modalContent(fn (SmsGatewayConfig $record): View => view('filament.customer.sms.gateway-webhooks', [
                        'inbound' => route('sms.webhook.inbound', ['gateway_uid' => $record->uid]),
                        'delivery' => route('sms.webhook.delivery', ['gateway_uid' => $record->uid]),
                    ]))
                    ->modalSubmitAction(false),

                Tables\Actions\Action::make('validateConfig')
                    ->label(__('sms.gateways.validate'))
                    ->icon('heroicon-o-check-badge')
                    ->action(function (SmsGatewayConfig $record): void {
                        $registry = app(SmsGatewayRegistry::class);

                        if (! $registry->has((string) $record->driver)) {
                            return;
                        }

                        $errors = $registry->forGateway($record)->validateConfig($record);

                        $errors === []
                            ? Notification::make()->title(__('sms.gateways.valid'))->success()->send()
                            : Notification::make()
                                ->title(__('sms.gateways.invalid', ['errors' => implode(' ', $errors)]))
                                ->danger()
                                ->send();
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
                            ->filter(fn (SmsGatewayConfig $record): bool => $user instanceof Customer
                                && $record->customer_id === $user->id)
                            ->each(fn (SmsGatewayConfig $record) => $record->delete());
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSmsGateways::route('/'),
            'create' => Pages\CreateSmsGateway::route('/create'),
            'edit' => Pages\EditSmsGateway::route('/{record}/edit'),
        ];
    }
}
