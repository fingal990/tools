<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Password;

/**
 * @property User $record
 */
class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendPasswordReset')
                ->label('Send password reset email')
                ->icon(Heroicon::OutlinedKey)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn (User $record) => "{$record->email} gets a link to choose a new password. Admins never see or set customer passwords.")
                ->action(function (User $record): void {
                    $status = Password::broker('users')->sendResetLink(['email' => $record->email]);

                    $status === Password::RESET_LINK_SENT
                        ? Notification::make()->title('Password reset email sent.')->success()->send()
                        : Notification::make()->title(__($status))->danger()->send();
                }),
        ];
    }
}
