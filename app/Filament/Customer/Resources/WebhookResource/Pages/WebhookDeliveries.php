<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\WebhookResource\Pages;

use App\Filament\Customer\Resources\WebhookResource;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\WebhookDispatcher;
use Filament\Facades\Filament;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Webhook delivery log with request/response bodies and manual replay
 * (spec §2.14.2 F-2.14.2-004).
 *
 * D-29: the record is resolved through InteractsWithRecord — never a
 * model-typed `public $record`, which Livewire would fill with the raw route
 * key. Every query is fenced to the record's own deliveries AND to the acting
 * tenant, so a guessed webhook id cannot expose another customer's payloads.
 */
class WebhookDeliveries extends Page implements HasForms, HasTable
{
    use InteractsWithForms;
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = WebhookResource::class;

    protected static string $view = 'filament.customer.resources.webhook-resource.pages.webhook-deliveries';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::getResource()::canView($this->getRecord()), 403);
    }

    public function getRecord(): Webhook
    {
        /** @var Webhook $record */
        $record = $this->record;

        return $record;
    }

    public function getTitle(): string
    {
        return __('webhooks.deliveries.heading', ['name' => $this->getRecord()->name]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => WebhookDelivery::query()
                ->where('webhook_id', $this->getRecord()->id))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('webhooks.deliveries.empty'))
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('webhooks.deliveries.created_at'))
                    ->dateTime()
                    ->sortable(),
                Tables\Columns\TextColumn::make('event')
                    ->label(__('webhooks.deliveries.event'))
                    ->badge()
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('webhooks.deliveries.status'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        WebhookDelivery::STATUS_SUCCESS => 'success',
                        WebhookDelivery::STATUS_FAILED => 'danger',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state): string => __('webhooks.status.'.$state)),
                Tables\Columns\TextColumn::make('response_status')
                    ->label(__('webhooks.deliveries.response_status'))
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('attempts')
                    ->label(__('webhooks.deliveries.attempts'))
                    ->numeric(),
                Tables\Columns\TextColumn::make('duration_ms')
                    ->label(__('webhooks.deliveries.duration'))
                    ->numeric()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('next_attempt_at')
                    ->label(__('webhooks.deliveries.next_attempt_at'))
                    ->dateTime()
                    ->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('webhooks.deliveries.status'))
                    ->options([
                        WebhookDelivery::STATUS_PENDING => __('webhooks.status.pending'),
                        WebhookDelivery::STATUS_SUCCESS => __('webhooks.status.success'),
                        WebhookDelivery::STATUS_FAILED => __('webhooks.status.failed'),
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('view')
                    ->label(__('webhooks.deliveries.view'))
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (WebhookDelivery $record): string => $record->event)
                    ->modalContent(fn (WebhookDelivery $record): View => view(
                        'filament.customer.webhooks.delivery-detail',
                        ['delivery' => $record],
                    ))
                    ->modalSubmitAction(false),

                Tables\Actions\Action::make('replay')
                    ->label(__('webhooks.deliveries.replay'))
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->authorize(fn (): bool => Filament::auth()->user()?->can('replay', $this->getRecord()) ?? false)
                    ->action(function (WebhookDelivery $record): void {
                        app(WebhookDispatcher::class)->replay($record);

                        Notification::make()->title(__('webhooks.deliveries.replay_queued'))->success()->send();
                    }),
            ]);
    }
}
