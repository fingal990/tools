<?php

namespace App\Filament\Resources\Brands\Schemas;

use App\Filament\Forms\MediaPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name_zh')
                    ->label('品牌名称（中文）')
                    ->maxLength(255),
                TextInput::make('name')
                    ->label('品牌名称（英文）')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->label('URL 别名 (Slug)')
                    ->helperText('留空将根据英文名称自动生成。')
                    ->alphaDash()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                MediaPicker::make('logo')
                    ->label('品牌 Logo'),
                Toggle::make('is_active')
                    ->label('在前台显示')
                    ->default(true),
            ]);
    }
}
