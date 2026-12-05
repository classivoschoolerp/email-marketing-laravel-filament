<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\ApiKeyResource\Pages;

use App\Filament\Customer\Resources\ApiKeyResource;
use App\Models\ApiKey;
use App\Policies\ApiKeyPolicy;
use App\Services\Api\ApiKeyService;
use App\Services\Quota\QuotaService;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

/**
 * Single-page API key manager (spec §2.14.1). Creation goes through
 * ApiKeyService and immediately mounts the reveal-once modal — the plaintext
 * secret exists only inside that mounted action's arguments and can never be
 * displayed again (F-2.14.1-001/005). Regenerate (table action) reuses the
 * same modal; revoke = DeleteAction on the row.
 */
class ManageApiKeys extends ManageRecords
{
    protected static string $resource = ApiKeyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('create')
                ->label(__('api.keys.create'))
                ->icon('heroicon-o-plus')
                ->form(ApiKeyResource::formSchema())
                ->visible(fn (): bool => ApiKeyResource::actor()?->can('create', ApiKey::class) ?? false)
                ->action(function (array $data): void {
                    $customer = ApiKeyResource::actor();

                    // Belt and braces on the write path — permission + max_api_keys.
                    if ($customer === null || ! $customer->can('create', ApiKey::class)) {
                        $max = $customer === null ? null : app(QuotaService::class)
                            ->limitFor($customer, ApiKeyPolicy::COUNT_KEY);

                        throw ValidationException::withMessages([
                            'name' => $max === null
                                ? __('api.keys.api_disabled_for_group')
                                : __('api.keys.quota_reached_body', ['max' => $max]),
                        ]);
                    }

                    $result = app(ApiKeyService::class)->create(
                        $customer,
                        (string) $data['name'],
                        array_values((array) ($data['ip_whitelist'] ?? [])),
                        // F-2.14.1-004 — empty selection = every non-privileged
                        // scope; the service drops anything this customer is
                        // not entitled to hold.
                        array_values((array) ($data['scopes'] ?? [])),
                    );

                    $this->replaceMountedAction('revealSecret', [
                        'name' => $result['key']->name,
                        'public_key' => $result['key']->public_key,
                        'secret' => $result['secret'],
                    ]);
                }),
        ];
    }

    /** Mounted programmatically after create/regenerate — never a visible button. */
    public function revealSecretAction(): Actions\Action
    {
        return Actions\Action::make('revealSecret')
            ->modalHeading(__('api.keys.reveal_once_title'))
            ->modalDescription(__('api.keys.reveal_once_body'))
            ->modalContent(fn (array $arguments): View => view('filament.customer.api-keys.revealed-secret', [
                'name' => (string) ($arguments['name'] ?? ''),
                'publicKey' => (string) ($arguments['public_key'] ?? ''),
                'secret' => (string) ($arguments['secret'] ?? ''),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('filament-actions::view.single.modal.actions.close.label'));
    }
}
