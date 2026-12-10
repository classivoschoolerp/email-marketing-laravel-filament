<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Resources\SmsOptOutResource\Pages;
use App\Models\Customer;
use App\Models\SmsOptOut;
use App\Services\Sms\SmsOptOutService;
use App\Sms\PhoneNumber;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * SMS opt-in / opt-out management (spec §2.10 F-2.10-005).
 *
 * Rows arrive automatically from the inbound STOP-keyword webhook; this
 * resource is the manual half — adding a suppression by hand and opting a
 * number back in after an explicit consent capture.
 */
class SmsOptOutResource extends Resource
{
    protected static ?string $model = SmsOptOut::class;

    protected static ?string $navigationIcon = 'heroicon-o-no-symbol';

    protected static ?string $slug = 'sms-opt-outs';

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('sms.opt_outs.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sms.opt_outs.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('sms.opt_outs.navigation_label');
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
            $query->where('sms_opt_outs.customer_id', $user->id);
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        return $form->schema(self::formSchema());
    }

    /**
     * Shared by the resource form and the "add opt-out" header action, so the
     * normalisation rule is declared exactly once.
     *
     * @return list<Forms\Components\Component>
     */
    public static function formSchema(): array
    {
        return [
            Forms\Components\TextInput::make('phone')
                ->label(__('sms.opt_outs.phone'))
                ->required()
                ->maxLength(32)
                ->rule(static function (): \Closure {
                    return static function (string $attribute, mixed $value, \Closure $fail): void {
                        if (! PhoneNumber::isValid(is_scalar($value) ? (string) $value : null)) {
                            $fail(__('sms.opt_outs.invalid_number'));
                        }
                    };
                })
                ->dehydrateStateUsing(fn (?string $state): string => (string) PhoneNumber::normalize($state)),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('phone')
                    ->label(__('sms.opt_outs.phone'))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('sms.opt_outs.status'))
                    ->badge()
                    ->color(fn (string $state): string => $state === SmsOptOut::STATUS_OPTED_OUT ? 'danger' : 'success')
                    ->formatStateUsing(fn (string $state): string => __('sms.opt_outs.status_'.$state)),
                Tables\Columns\TextColumn::make('source')
                    ->label(__('sms.opt_outs.source'))
                    ->formatStateUsing(fn (string $state): string => __('sms.opt_outs.source_'.$state)),
                Tables\Columns\TextColumn::make('keyword')
                    ->label(__('sms.opt_outs.keyword'))
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('opted_out_at')
                    ->label(__('sms.opt_outs.opted_out_at'))
                    ->dateTime()
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('sms.opt_outs.status'))
                    ->options([
                        SmsOptOut::STATUS_OPTED_OUT => __('sms.opt_outs.status_opted_out'),
                        SmsOptOut::STATUS_OPTED_IN => __('sms.opt_outs.status_opted_in'),
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('optIn')
                    ->label(__('sms.opt_outs.opt_in'))
                    ->icon('heroicon-o-check')
                    ->requiresConfirmation()
                    ->visible(fn (SmsOptOut $record): bool => $record->isOptedOut())
                    ->authorize(fn (SmsOptOut $record): bool => Filament::auth()->user()?->can('update', $record) ?? false)
                    ->action(function (SmsOptOut $record): void {
                        $customer = Filament::auth()->user();

                        if ($customer instanceof Customer) {
                            app(SmsOptOutService::class)->optIn(
                                $customer,
                                (string) $record->phone,
                                SmsOptOut::SOURCE_MANUAL,
                            );
                        }

                        Notification::make()->title(__('sms.opt_outs.opted_in'))->success()->send();
                    }),

                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                // D-28 — re-filter to the acting tenant inside the bulk action.
                Tables\Actions\DeleteBulkAction::make()
                    ->using(function (Collection $records): void {
                        $user = Filament::auth()->user();

                        $records
                            ->filter(fn (SmsOptOut $record): bool => $user instanceof Customer
                                && $record->customer_id === $user->id)
                            ->each(fn (SmsOptOut $record) => $record->delete());
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSmsOptOuts::route('/'),
        ];
    }
}
