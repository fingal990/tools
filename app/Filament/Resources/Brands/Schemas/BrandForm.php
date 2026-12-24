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
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->helperText('Leave blank to generate it from the name.')
                    ->alphaDash()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                MediaPicker::make('logo'),
                Toggle::make('is_active')
                    ->label('Visible in store')
                    ->default(true),
            ]);
    }
}
