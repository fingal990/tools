<?php

namespace App\Filament\Resources\Brands\Schemas;

use Filament\Forms\Components\FileUpload;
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
                FileUpload::make('logo')
                    ->image()
                    ->disk('public')
                    ->directory('brands')
                    ->visibility('public')
                    ->maxSize(1024),
                Toggle::make('is_active')
                    ->label('Visible in store')
                    ->default(true),
            ]);
    }
}
