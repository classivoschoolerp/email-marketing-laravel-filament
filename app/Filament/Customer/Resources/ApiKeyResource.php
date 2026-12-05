<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Resources\ApiKeyResource\Pages;
use App\Models\ApiKey;
use App\Models\Customer;
use App\Services\Api\ApiKeyService;
use App\Services\Quota\QuotaService;
use App\Services\Settings\SettingsReader;
use App\Support\Api\ApiScopes;
use App\Support\Tenancy\CurrentCustomer;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Components\Component;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Customer API keys (WP-19, spec §2.14.1): create pair with reveal-once
 * secret, name/label + created & last-used stamps, per-key IP whitelist,
 * regenerate/revoke, per-key request log modal, effective rate-limit display,
 * per-key scope selection (F-2.14.1-004 — nothing ticked means every
 * non-privileged scope, so existing keys are unaffected).
 * Gated by ApiKeyPolicy (`api.enabled` permission + `max_api_keys` limit, D-42).
 */
class ApiKeyResource extends Resource
{
    protected static ?string $model = ApiKey::class;

    protected static ?string $navigationIcon = 'heroicon-o-key';

    protected static ?string $slug = 'api-keys';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('api.keys.resource_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('api.keys.resource_plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('api.keys.resource_plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('api.nav_group');
    }

    /** Belt-and-braces tenancy re-filter on top of the global scope. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        $customerId = app(CurrentCustomer::class)->id() ?? Filament::auth()->id();

        return $customerId === null
            ? $query->whereRaw('1 = 0')
            : $query->where('customer_id', $customerId);
    }

    /**
     * @return array<int, Component>
     */
    public static function formSchema(): array
    {
        return [
            Forms\Components\TextInput::make('name')
                ->label(__('api.keys.name'))
                ->required()
                ->maxLength(255),
            Forms\Components\TagsInput::make('ip_whitelist')
                ->label(__('api.keys.ip_whitelist'))
                ->helperText(__('api.keys.ip_whitelist_help'))
                ->placeholder('203.0.113.7')
                ->nestedRecursiveRules(['string', 'max:64']),
            // F-2.14.1-004 — nothing ticked = every non-privileged scope.
            Forms\Components\CheckboxList::make('scopes')
                ->label(__('api.keys.scopes'))
                ->helperText(__('api.keys.scopes_help'))
                ->options(fn (): array => static::scopeOptions())
                ->columns(2)
                ->bulkToggleable()
                ->nestedRecursiveRules(['string', 'max:64']),
        ];
    }

    /**
     * Selectable scopes for the logged-in customer (F-2.14.1-004). The
     * privileged `admin` scope only appears while the `api.admin` D-42 matrix
     * permission is granted — and ApiKeyService::normalizeScopes() re-checks
     * that on save, so hiding the option is presentation, not the fence.
     *
     * @return array<string, string>
     */
    public static function scopeOptions(): array
    {
        $customer = static::actor();

        $scopes = ApiScopes::ALL;

        if ($customer !== null && app(QuotaService::class)->allows($customer, ApiScopes::ADMIN_PERMISSION)) {
            $scopes = array_merge($scopes, ApiScopes::PRIVILEGED);
        }

        return ApiScopes::labels($scopes);
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::formSchema());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('api.keys.name'))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('public_key')
                    ->label(__('api.keys.public_key'))
                    ->fontFamily('mono')
                    ->copyable()
                    ->limit(24),
                Tables\Columns\TextColumn::make('ip_whitelist')
                    ->label(__('api.keys.ip_whitelist'))
                    ->badge()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('scopes')
                    ->label(__('api.keys.scopes'))
                    ->badge()
                    ->state(fn (ApiKey $record): array => ApiScopes::selected($record) === []
                        ? [__('api.keys.scopes_all')]
                        : ApiScopes::selected($record)),
                Tables\Columns\TextColumn::make('rate_limit')
                    ->label(__('api.keys.rate_limit'))
                    ->state(fn (ApiKey $record): string => static::rateLimitDisplay($record)),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('api.keys.created_at'))
                    ->dateTime()
                    ->sortable(),
                Tables\Columns\TextColumn::make('last_used_at')
                    ->label(__('api.keys.last_used_at'))
                    ->dateTime()
                    ->placeholder(__('api.keys.never_used'))
                    ->sortable(),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    // Re-run the entitlement filter on the write path: the form
                    // options are UI, ApiKeyService::normalizeScopes is the fence.
                    ->mutateFormDataUsing(function (array $data): array {
                        $customer = static::actor();

                        $data['scopes'] = $customer === null ? [] : app(ApiKeyService::class)
                            ->normalizeScopes($customer, array_values((array) ($data['scopes'] ?? [])));

                        return $data;
                    }),
                Tables\Actions\Action::make('regenerate')
                    ->label(__('api.keys.regenerate'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription(__('api.keys.regenerate_confirm'))
                    ->visible(fn (ApiKey $record): bool => static::actor()?->can('regenerate', $record) ?? false)
                    ->action(function (ApiKey $record, Pages\ManageApiKeys $livewire): void {
                        if (! (static::actor()?->can('regenerate', $record) ?? false)) {
                            return;
                        }

                        $secret = app(ApiKeyService::class)->regenerate($record);

                        Notification::make()->success()->title(__('api.keys.regenerated'))->send();

                        $livewire->replaceMountedAction('revealSecret', [
                            'name' => $record->name,
                            'public_key' => $record->public_key,
                            'secret' => $secret,
                        ]);
                    }),
                Tables\Actions\Action::make('logs')
                    ->label(__('api.keys.request_log'))
                    ->icon('heroicon-o-clipboard-document-list')
                    ->modalHeading(__('api.keys.request_log'))
                    ->modalContent(fn (ApiKey $record): View => view('filament.customer.api-keys.request-logs', [
                        'logs' => $record->requestLogs()->latest('created_at')->limit(50)->get(),
                    ]))
                    ->modalSubmitAction(false),
                Tables\Actions\DeleteAction::make()
                    ->label(__('api.keys.revoke'))
                    ->modalHeading(__('api.keys.revoke'))
                    ->successNotificationTitle(__('api.keys.revoked')),
            ])
            ->bulkActions([]);
    }

    /**
     * Effective limits for the key's owner (F-2.14.1-007): the §3.5 matrix
     * `api_requests_per_minute` override wins over ApiSettings; 0/-1 =
     * unlimited (D-23/D-42).
     */
    public static function rateLimitDisplay(ApiKey $record): string
    {
        $settings = SettingsReader::api();
        $perMinute = $settings->rateLimitPerMinute();
        $perHour = $settings->rateLimitPerHour();

        $customer = $record->customer;

        if ($customer !== null) {
            $override = app(QuotaService::class)->limitFor($customer, 'api_requests_per_minute');

            if ($override !== null) {
                $perMinute = max(0, $override);
            }
        }

        if ($perMinute <= 0 && $perHour <= 0) {
            return __('api.keys.rate_limit_unlimited');
        }

        return __('api.keys.rate_limit_display', [
            'minute' => $perMinute > 0 ? (string) $perMinute : '∞',
            'hour' => $perHour > 0 ? (string) $perHour : '∞',
        ]);
    }

    public static function actor(): ?Customer
    {
        $user = Filament::auth()->user();

        return $user instanceof Customer ? $user : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageApiKeys::route('/'),
        ];
    }
}
