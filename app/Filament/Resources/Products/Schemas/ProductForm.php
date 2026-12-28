<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Forms\MediaPicker;
use App\Filament\Forms\MoneyInput;
use App\Models\Product;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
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
                        Section::make('商品基础信息（中英双语）')
                            ->columns(2)
                            ->schema([
                                Tabs::make('语言内容')
                                    ->columnSpanFull()
                                    ->tabs([
                                        Tab::make('中文内容')
                                            ->schema([
                                                TextInput::make('name_zh')
                                                    ->label('商品名称（中文）')
                                                    ->maxLength(255)
                                                    ->placeholder('例如：极光系列智能 LED 驱动电源'),
                                                Textarea::make('short_description_zh')
                                                    ->label('简短描述（中文）')
                                                    ->rows(2)
                                                    ->maxLength(1000),
                                                RichEditor::make('description_zh')
                                                    ->label('详细描述（中文）'),
                                            ]),
                                        Tab::make('English Content')
                                            ->schema([
                                                TextInput::make('name')
                                                    ->label('Product Name (EN)')
                                                    ->required()
                                                    ->maxLength(255),
                                                Textarea::make('short_description')
                                                    ->label('Short Description (EN)')
                                                    ->rows(2)
                                                    ->maxLength(1000),
                                                RichEditor::make('description')
                                                    ->label('Full Description (EN)'),
                                            ]),
                                    ]),
                                TextInput::make('slug')
                                    ->label('URL 别名 (Slug)')
                                    ->helperText('用于商品链接地址，留空将根据英文名称自动生成。')
                                    ->alphaDash()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true),
                                TextInput::make('sku')
                                    ->label('SKU 编号')
                                    ->maxLength(64)
                                    ->unique(ignoreRecord: true),
                            ]),
                        Section::make('商品图片')
                            ->schema([
                                MediaPicker::make('images')
                                    ->hiddenLabel()
                                    ->multiple()
                                    ->maxItems(10)
                                    ->helperText('第一张图片将作为商品主图，可通过箭头调整排序。'),
                            ]),
                        Section::make('规格与变体 (Variants)')
                            ->description('可选。当商品包含多种尺寸、功率或颜色时添加，每个变体拥有独立库存。')
                            ->schema([
                                Repeater::make('variants')
                                    ->hiddenLabel()
                                    ->relationship()
                                    ->orderColumn('sort_order')
                                    ->defaultItems(0)
                                    ->addActionLabel('添加规格变体')
                                    ->columns(5)
                                    ->schema([
                                        TextInput::make('name_zh')
                                            ->label('变体名称（中文）')
                                            ->maxLength(255)
                                            ->placeholder('例如：24V / 100W'),
                                        TextInput::make('name')
                                            ->label('变体名称（英文）')
                                            ->required()
                                            ->maxLength(255)
                                            ->placeholder('Red / M'),
                                        TextInput::make('sku')
                                            ->label('SKU')
                                            ->maxLength(64),
                                        MoneyInput::make('price')
                                            ->label('价格')
                                            ->placeholder('默认沿用主商品价格'),
                                        TextInput::make('quantity')
                                            ->label('库存')
                                            ->integer()
                                            ->default(0)
                                            ->required(),
                                        KeyValue::make('options')
                                            ->label('规格属性键值')
                                            ->keyLabel('属性名')
                                            ->valueLabel('属性值')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                        Section::make('SEO 优化设置')
                            ->collapsed()
                            ->columns(2)
                            ->schema([
                                TextInput::make('meta_title_zh')->label('SEO 标题（中文）')->maxLength(255),
                                TextInput::make('meta_title')->label('SEO 标题（英文）')->maxLength(255),
                                Textarea::make('meta_description_zh')->label('SEO 描述（中文）')->maxLength(500)->rows(2),
                                Textarea::make('meta_description')->label('SEO 描述（英文）')->maxLength(500)->rows(2),
                            ]),
                    ]),
                Group::make()
                    ->schema([
                        Section::make('上架状态')
                            ->schema([
                                Toggle::make('is_active')
                                    ->label('在前台商城显示')
                                    ->default(true),
                                Toggle::make('is_featured')
                                    ->label('设为首页精选推荐'),
                            ]),
                        Section::make('价格设置')
                            ->schema([
                                MoneyInput::make('price')
                                    ->label('销售价格')
                                    ->required(),
                                MoneyInput::make('compare_at_price')
                                    ->label('划线原价')
                                    ->helperText('高于销售价时将在前台显示划线对比价。'),
                            ]),
                        Section::make('限时折扣活动')
                            ->description('活动期间对商品及所有变体统一生效的百分比折扣。')
                            ->collapsed(fn (?Product $record) => ! $record?->sale_percent)
                            ->schema([
                                TextInput::make('sale_percent')
                                    ->label('折扣比例')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(90)
                                    ->suffix('%'),
                                DateTimePicker::make('sale_starts_at')
                                    ->label('开始时间')
                                    ->helperText('留空表示立即生效。'),
                                DateTimePicker::make('sale_ends_at')
                                    ->label('结束时间')
                                    ->after('sale_starts_at')
                                    ->helperText('留空表示长期有效直到手动移除。'),
                            ]),
                        Section::make('库存与物流参数')
                            ->schema([
                                TextInput::make('quantity')
                                    ->label('库存数量')
                                    ->integer()
                                    ->default(0)
                                    ->helperText('当商品存在规格变体时，将忽略此项而统计变体库存。'),
                                TextInput::make('weight')
                                    ->label('商品重量')
                                    ->integer()
                                    ->minValue(0)
                                    ->suffix('g'),
                            ]),
                        Section::make('品牌与分类归属')
                            ->schema([
                                Select::make('brand_id')
                                    ->label('所属品牌')
                                    ->relationship('brand', 'name')
                                    ->searchable()
                                    ->preload(),
                                Select::make('categories')
                                    ->label('所属分类')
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
