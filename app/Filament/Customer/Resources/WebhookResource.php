<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Resources\WebhookResource\Pages;
use App\Models\Customer;
use App\Models\Webhook;
use App\Services\Webhooks\WebhookEvents;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Outgoing webhooks (spec §2.14.2, WP-32): endpoint URL + HMAC secret
 * (F-2.14.2-001), event subscription checkboxes (F-2.14.2-002), enable/disable
 * per webhook (F-2.14.2-005) and a link into the delivery log with manual
 * replay (F-2.14.2-004). Gated by WebhookPolicy (`api.enabled`, D-42).
 *
 * The signing secret is generated on create and revealed on demand rather
 * than once: unlike an API key it must be re-readable to configure a receiver,
 * and it is stored encrypted (not hashed) precisely because the platform has
 * to sign with it on every delivery.
 */
class WebhookResource extends Resource
{
    protected static ?string $model = Webhook::class;

    protected static ?string $navigationIcon = 'heroicon-o-bolt';

    protected static ?string $slug = 'webhooks';

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('webhooks.resource.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('webhooks.resource.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('webhooks.resource.navigation_label');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('webhooks.nav_group');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = Filament::auth()->user();

        if ($user instanceof Customer) {
            $query->where('webhooks.customer_id', $user->id);
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->label(__('webhooks.fields.name'))
                ->required()
                ->maxLength(191),

            Forms\Components\TextInput::make('url')
                ->label(__('webhooks.fields.url'))
                ->helperText(__('webhooks.fields.url_help'))
                ->url()
                ->required()
                ->maxLength(2048),

            Forms\Components\Toggle::make('is_active')
                ->label(__('webhooks.fields.is_active'))
                ->default(true),

            Forms\Components\CheckboxList::make('events')
                ->label(__('webhooks.fields.events'))
                ->helperText(static::eventsHelp())
                ->options(static::eventOptions())
                ->columns(2)
                ->bulkToggleable()
                ->required()
                ->minItems(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('webhooks.fields.name'))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('url')
                    ->label(__('webhooks.fields.url'))
                    ->limit(50)
                    ->searchable(),
                Tables\Columns\TextColumn::make('events')
                    ->label(__('webhooks.fields.events'))
                    ->formatStateUsing(fn (Webhook $record): string => (string) count($record->subscribedEvents())),
                Tables\Columns\IconColumn::make('is_active')
                    ->label(__('webhooks.fields.is_active'))
                    ->boolean(),
                Tables\Columns\TextColumn::make('consecutive_failures')
                    ->label(__('webhooks.fields.consecutive_failures'))
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('last_delivery_at')
                    ->label(__('webhooks.fields.last_delivery_at'))
                    ->dateTime()
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('webhooks.fields.is_active')),
            ])
            ->actions([
                Tables\Actions\Action::make('deliveries')
                    ->label(__('webhooks.deliveries.title'))
                    ->icon('heroicon-o-queue-list')
                    ->url(fn (Webhook $record): string => Pages\WebhookDeliveries::getUrl(['record' => $record])),

                Tables\Actions\Action::make('revealSecret')
                    ->label(__('webhooks.actions.reveal_secret'))
                    ->icon('heroicon-o-key')
                    ->modalHeading(__('webhooks.actions.secret_modal_title'))
                    ->modalDescription(__('webhooks.actions.secret_modal_body'))
                    ->modalContent(fn (Webhook $record): View => view('filament.customer.webhooks.secret', [
                        'secret' => (string) $record->secret,
                    ]))
                    ->modalSubmitAction(false)
                    ->authorize(fn (Webhook $record): bool => Filament::auth()->user()?->can('view', $record) ?? false),

                Tables\Actions\Action::make('rotateSecret')
                    ->label(__('webhooks.actions.rotate_secret'))
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->authorize(fn (Webhook $record): bool => Filament::auth()->user()?->can('update', $record) ?? false)
                    ->action(function (Webhook $record): void {
                        $record->forceFill(['secret' => WebhookEvents::newSecret()])->save();

                        Notification::make()->title(__('webhooks.actions.secret_rotated'))->success()->send();
                    }),

                Tables\Actions\Action::make('toggleActive')
                    ->label(fn (Webhook $record): string => $record->is_active
                        ? __('webhooks.actions.disable')
                        : __('webhooks.actions.enable'))
                    ->icon(fn (Webhook $record): string => $record->is_active ? 'heroicon-o-pause' : 'heroicon-o-play')
                    ->authorize(fn (Webhook $record): bool => Filament::auth()->user()?->can('update', $record) ?? false)
                    ->action(function (Webhook $record): void {
                        $record->forceFill(['is_active' => ! $record->is_active])->save();

                        Notification::make()
                            ->title($record->is_active ? __('webhooks.actions.enabled') : __('webhooks.actions.disabled'))
                            ->success()
                            ->send();
                    }),

                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                // D-28: re-filter inside the bulk action so a policy change can
                // never widen the surface beyond the acting tenant.
                Tables\Actions\DeleteBulkAction::make()
                    ->using(function (Collection $records): void {
                        $user = Filament::auth()->user();

                        $records
                            ->filter(fn (Webhook $record): bool => $user instanceof Customer && $record->customer_id === $user->id)
                            ->each(fn (Webhook $record) => $record->delete());
                    }),
            ]);
    }

    /**
     * @return array<string, string>
     */
    public static function eventOptions(): array
    {
        $options = [];

        foreach (WebhookEvents::all() as $event) {
            // Filament v3 checkbox lists have no option groups, so the group
            // name is carried in the label instead of being dropped.
            $options[$event] = WebhookEvents::groupLabel($event).': '
                .WebhookEvents::label($event).' — '.$event;
        }

        return $options;
    }

    /**
     * Honest labelling: events the platform publishes but cannot yet emit are
     * named in the helper text instead of pretending they fire.
     */
    public static function eventsHelp(): string
    {
        $pending = WebhookEvents::pending();

        $help = __('webhooks.fields.events_help');

        return $pending === []
            ? $help
            : $help.' '.__('webhooks.pending_notice', ['events' => implode(', ', $pending)]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWebhooks::route('/'),
            'create' => Pages\CreateWebhook::route('/create'),
            'edit' => Pages\EditWebhook::route('/{record}/edit'),
            'deliveries' => Pages\WebhookDeliveries::route('/{record}/deliveries'),
        ];
    }
}
