<?php

namespace App\Filament\Resources\Admins\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AdminsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('管理员名称')->searchable()->sortable(),
                TextColumn::make('email')->label('登录邮箱')->searchable(),
                TextColumn::make('role')->label('角色权限')->badge(),
                IconColumn::make('is_active')->label('允许登录')->boolean(),
                TextColumn::make('created_at')->label('创建时间')->date()->sortable(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make()->label('编辑'),
                DeleteAction::make()->label('删除'),
            ]);
    }
}
