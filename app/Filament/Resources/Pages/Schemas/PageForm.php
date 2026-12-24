<?php

namespace App\Filament\Resources\Pages\Schemas;

use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->helperText('The page address: /pages/slug. Leave blank to generate it from the title.')
                            ->alphaDash()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        RichEditor::make('content')
                            ->required(),
                        Textarea::make('meta_description')
                            ->label('Search engine description')
                            ->rows(2)
                            ->maxLength(500),
                    ]),
                Section::make('Visibility')
                    ->schema([
                        Toggle::make('is_published')
                            ->label('Published')
                            ->default(true),
                        Toggle::make('show_in_footer')
                            ->label('Link in footer')
                            ->default(true),
                        TextInput::make('sort_order')
                            ->label('Footer order')
                            ->integer()
                            ->minValue(0)
                            ->default(0),
                    ]),
            ])
            ->columns(3);
    }
}
