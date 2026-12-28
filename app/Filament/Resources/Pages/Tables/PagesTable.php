<?php

namespace App\Filament\Resources\Pages\Tables;

use App\Models\Page;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class PagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title_zh')
                    ->label('页面标题')
                    ->description(fn (Page $record) => $record->title)
                    ->searchable(['title', 'title_zh'])
                    ->sortable(),
                TextColumn::make('slug')->label('访问路径')->prefix('/pages/'),
                ToggleColumn::make('is_published')->label('已发布')->onColor('success'),
                ToggleColumn::make('show_in_footer')->label('页脚显示')->onColor('info'),
                TextColumn::make('updated_at')->label('更新时间')->dateTime()->sortable(),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()->label('编辑')->button(),
                DeleteAction::make()->label('删除')->iconButton(),
            ]);
    }
}
