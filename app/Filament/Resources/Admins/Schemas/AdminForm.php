<?php

namespace App\Filament\Resources\Admins\Schemas;

use App\Enums\AdminRole;
use App\Models\Admin;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class AdminForm
{
    public static function configure(Schema $schema): Schema
    {
        // Admins cannot lock themselves out: their own role and status are read-only.
        $isSelf = fn (?Admin $record) => $record !== null && $record->is(auth('admin')->user());

        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->rule(Password::defaults())
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave empty to keep the current password.' : null),
                Toggle::make('is_active')
                    ->label('Can sign in')
                    ->default(true)
                    ->disabled($isSelf),
                Radio::make('role')
                    ->options(AdminRole::class)
                    ->default(AdminRole::Manager)
                    ->required()
                    ->disabled($isSelf)
                    ->columnSpanFull(),
            ]);
    }
}
