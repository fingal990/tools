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
                    ->label('管理员名称')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('登录邮箱')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('password')
                    ->label('登录密码')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->rule(Password::defaults())
                    ->helperText(fn (string $operation) => $operation === 'edit' ? '留空表示保持当前密码不变。' : null),
                Toggle::make('is_active')
                    ->label('允许登录后台')
                    ->default(true)
                    ->disabled($isSelf),
                Radio::make('role')
                    ->label('角色权限')
                    ->options(AdminRole::class)
                    ->default(AdminRole::Manager)
                    ->required()
                    ->disabled($isSelf)
                    ->columnSpanFull(),
            ]);
    }
}
