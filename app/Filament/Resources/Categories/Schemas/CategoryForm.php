<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Forms\MediaPicker;
use App\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('分类信息（中英双语）')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name_zh')
                            ->label('分类名称（中文）')
                            ->maxLength(255),
                        TextInput::make('name')
                            ->label('分类名称（英文）')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label('URL 别名 (Slug)')
                            ->helperText('用于分类链接，留空将根据英文名称自动生成。')
                            ->alphaDash()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Select::make('parent_id')
                            ->label('上级分类')
                            ->relationship(
                                'parent',
                                'name',
                                // A category cannot be moved under itself or one of its children.
                                fn (Builder $query, ?Category $record) => $record
                                    ? $query->whereKeyNot($record->descendantIds())
                                    : $query,
                            )
                            ->searchable()
                            ->preload(),
                        TextInput::make('sort_order')
                            ->label('排序权重')
                            ->integer()
                            ->minValue(0)
                            ->default(0),
                        Toggle::make('is_active')
                            ->label('在前台显示')
                            ->default(true),
                        Textarea::make('description_zh')
                            ->label('分类描述（中文）')
                            ->rows(2)
                            ->columnSpanFull(),
                        Textarea::make('description')
                            ->label('分类描述（英文）')
                            ->rows(2)
                            ->columnSpanFull(),
                        MediaPicker::make('image')
                            ->label('分类配图'),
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
            ])
            ->columns(1);
    }
}
