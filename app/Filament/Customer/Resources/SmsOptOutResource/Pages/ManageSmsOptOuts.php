<?php

declare(strict_types=1);

namespace App\Filament\Customer\Resources\SmsOptOutResource\Pages;

use App\Filament\Customer\Resources\SmsOptOutResource;
use App\Models\Customer;
use App\Models\SmsOptOut;
use App\Services\Sms\SmsOptOutService;
use Filament\Actions;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

/**
 * §2.10 F-2.10-005 — the manual half of the opt-out register. Adding goes
 * through SmsOptOutService so the number is normalised the same way the
 * inbound STOP webhook normalises it.
 */
class ManageSmsOptOuts extends ManageRecords
{
    protected static string $resource = SmsOptOutResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('add')
                ->label(__('sms.opt_outs.add'))
                ->icon('heroicon-o-plus')
                ->form(SmsOptOutResource::formSchema())
                ->visible(fn (): bool => Filament::auth()->user()?->can('create', SmsOptOut::class) ?? false)
                ->action(function (array $data): void {
                    $customer = Filament::auth()->user();

                    if (! $customer instanceof Customer) {
                        return;
                    }

                    app(SmsOptOutService::class)->optOut(
                        $customer,
                        (string) $data['phone'],
                        SmsOptOut::SOURCE_MANUAL,
                    );

                    Notification::make()->title(__('sms.opt_outs.added'))->success()->send();
                }),
        ];
    }
}
