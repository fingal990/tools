<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Forms\MoneyInput;
use App\Models\Product;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make()
                    ->columnSpan(2)
                    ->schema([
                        Section::make('Product')
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                TextInput::make('slug')
                                    ->helperText('Used in the URL. Leave blank to generate it from the name.')
                                    ->alphaDash()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true),
                                TextInput::make('sku')
                                    ->label('SKU')
                                    ->maxLength(64)
                                    ->unique(ignoreRecord: true),
                                Textarea::make('short_description')
                                    ->rows(2)
                                    ->maxLength(1000)
                                    ->columnSpanFull(),
                                RichEditor::make('description')
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Images')
                            ->schema([
                                FileUpload::make('images')
                                    ->hiddenLabel()
                                    ->image()
                                    ->multiple()
                                    ->reorderable()
                                    ->maxFiles(10)
                                    ->maxSize(4096)
                                    ->disk('public')
                                    ->directory('products')
                                    ->visibility('public')
                                    ->automaticallyResizeImagesToWidth('1600')
                                    ->helperText('The first image is the main product image.'),
                            ]),
                        Section::make('Variants')
                            ->description('Optional. Add variants when the product comes in several sizes, colors, etc. Each variant has its own stock.')
                            ->schema([
                                Repeater::make('variants')
                                    ->hiddenLabel()
                                    ->relationship()
                                    ->orderColumn('sort_order')
                                    ->defaultItems(0)
                                    ->addActionLabel('Add variant')
                                    ->columns(4)
                                    ->schema([
                                        TextInput::make('name')
                                            ->required()
                                            ->maxLength(255)
                                            ->placeholder('Red / M'),
                                        TextInput::make('sku')
                                            ->label('SKU')
                                            ->maxLength(64),
                                        MoneyInput::make('price')
                                            ->placeholder('Product price'),
                                        TextInput::make('quantity')
                                            ->integer()
                                            ->default(0)
                                            ->required(),
                                        KeyValue::make('options')
                                            ->keyLabel('Option')
                                            ->valueLabel('Value')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                        Section::make('SEO')
                            ->collapsed()
                            ->schema([
                                TextInput::make('meta_title')->maxLength(255),
                                Textarea::make('meta_description')->maxLength(500)->rows(2),
                            ]),
                    ]),
                Group::make()
                    ->schema([
                        Section::make('Status')
                            ->schema([
                                Toggle::make('is_active')
                                    ->label('Visible in store')
                                    ->default(true),
                                Toggle::make('is_featured')
                                    ->label('Featured on home page'),
                            ]),
                        Section::make('Pricing')
                            ->schema([
                                MoneyInput::make('price')
                                    ->required(),
                                MoneyInput::make('compare_at_price')
                                    ->label('Compare-at price')
                                    ->helperText('Original price, shown crossed out when higher than the price.'),
                            ]),
                        Section::make('Limited-time sale')
                            ->description('Percent off this product and all its variants while the sale runs.')
                            ->collapsed(fn (?Product $record) => ! $record?->sale_percent)
                            ->schema([
                                TextInput::make('sale_percent')
                                    ->label('Discount')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(90)
                                    ->suffix('%'),
                                DateTimePicker::make('sale_starts_at')
                                    ->label('Starts')
                                    ->helperText('Empty: starts now.'),
                                DateTimePicker::make('sale_ends_at')
                                    ->label('Ends')
                                    ->after('sale_starts_at')
                                    ->helperText('Empty: runs until you remove the discount.'),
                            ]),
                        Section::make('Inventory & shipping')
                            ->schema([
                                TextInput::make('quantity')
                                    ->integer()
                                    ->default(0)
                                    ->helperText('Ignored when the product has variants.'),
                                TextInput::make('weight')
                                    ->integer()
                                    ->minValue(0)
                                    ->suffix('g'),
                            ]),
                        Section::make('Organization')
                            ->schema([
                                Select::make('brand_id')
                                    ->relationship('brand', 'name')
                                    ->searchable()
                                    ->preload(),
                                Select::make('categories')
                                    ->relationship('categories', 'name')
                                    ->multiple()
                                    ->searchable()
                                    ->preload(),
                            ]),
                    ]),
            ])
            ->columns(3);
    }
}
