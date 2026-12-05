<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Settings;

use App\Settings\ApiSettings;
use Closure;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Illuminate\Contracts\Support\Htmlable;

/**
 * API settings page (spec §3.25.7, rows F-3.25.7-001 … 007).
 *
 * CORS origins are stored only — config/cors.php stays untouched; the API
 * layer (WP-19) applies them at request time.
 */
class ApiSettingsPage extends BaseSettingsPage
{
    protected static ?string $navigationIcon = 'heroicon-o-code-bracket-square';

    protected static ?string $navigationGroup = 'System Health';

    protected static ?string $slug = 'settings/api';

    protected static ?int $navigationSort = 7;

    protected static function settingsClass(): string
    {
        return ApiSettings::class;
    }

    public function getTitle(): string|Htmlable
    {
        return __('settings.api.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('settings.api.navigation_label');
    }

    /**
     * @return array<int, Component>
     */
    protected function schema(): array
    {
        return [
            Section::make(__('settings.api.sections.general'))
                ->columns(2)
                ->schema([
                    Toggle::make('enabled')
                        ->label(__('settings.api.fields.enabled'))
                        ->helperText(__('settings.api.help.enabled')),
                    Toggle::make('require_signature')
                        ->label(__('settings.api.fields.require_signature'))
                        ->helperText(__('settings.api.help.require_signature')),
                ]),

            Section::make(__('settings.api.sections.access'))
                ->description(__('settings.api.sections.access_description'))
                ->columns(2)
                ->schema([
                    TagsInput::make('ip_allowlist')
                        ->label(__('settings.api.fields.ip_allowlist'))
                        ->helperText(__('settings.api.help.ip_allowlist'))
                        ->placeholder('203.0.113.0/24')
                        ->nestedRecursiveRules([self::ipOrCidrRule()]),
                    TagsInput::make('ip_blocklist')
                        ->label(__('settings.api.fields.ip_blocklist'))
                        ->helperText(__('settings.api.help.ip_blocklist'))
                        ->placeholder('198.51.100.7')
                        ->nestedRecursiveRules([self::ipOrCidrRule()]),
                    TagsInput::make('cors_origins')
                        ->label(__('settings.api.fields.cors_origins'))
                        ->helperText(__('settings.api.help.cors_origins'))
                        ->placeholder('https://app.example.com')
                        ->nestedRecursiveRules([self::corsOriginRule()])
                        ->columnSpanFull(),
                ]),

            Section::make(__('settings.api.sections.limits'))
                ->description(__('settings.api.sections.limits_description'))
                ->columns(3)
                ->schema([
                    self::castInt(
                        TextInput::make('rate_limit_per_minute')
                            ->label(__('settings.api.fields.rate_limit_per_minute'))
                            ->helperText(__('settings.api.help.zero_unlimited'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required(),
                    ),
                    self::castInt(
                        TextInput::make('rate_limit_per_hour')
                            ->label(__('settings.api.fields.rate_limit_per_hour'))
                            ->helperText(__('settings.api.help.zero_unlimited'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required(),
                    ),
                    self::castInt(
                        TextInput::make('max_records_per_page')
                            ->label(__('settings.api.fields.max_records_per_page'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1000)
                            ->required(),
                    ),
                ]),

            Section::make(__('settings.api.sections.logging'))
                ->columns(2)
                ->schema([
                    Toggle::make('request_logging_enabled')
                        ->label(__('settings.api.fields.request_logging_enabled'))
                        ->helperText(__('settings.api.help.request_logging_enabled')),
                    self::castInt(
                        TextInput::make('request_log_retention_days')
                            ->label(__('settings.api.fields.request_log_retention_days'))
                            ->helperText(__('settings.api.help.request_log_retention_days'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required(),
                    ),
                ]),
        ];
    }

    /**
     * Accepts a single IP (v4/v6) or a CIDR range. (Wrapped for Filament's
     * closure evaluation — the inner closure is the validation rule.)
     */
    protected static function ipOrCidrRule(): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            $value = is_string($value) ? $value : '';
            [$ip, $prefix] = array_pad(explode('/', $value, 2), 2, null);

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                $fail(__('settings.api.validation.invalid_ip_or_cidr'));

                return;
            }

            if ($prefix === null) {
                return;
            }

            $max = str_contains((string) $ip, ':') ? 128 : 32;

            if (! ctype_digit($prefix) || (int) $prefix > $max) {
                $fail(__('settings.api.validation.invalid_ip_or_cidr'));
            }
        };
    }

    /**
     * Accepts '*' or an origin of the form scheme://host[:port].
     */
    protected static function corsOriginRule(): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === '*') {
                return;
            }

            if (! is_string($value)
                || filter_var($value, FILTER_VALIDATE_URL) === false
                || ! preg_match('/^https?:\/\/[^\/]+$/', rtrim($value, '/'))
            ) {
                $fail(__('settings.api.validation.invalid_cors_origin'));
            }
        };
    }
}
