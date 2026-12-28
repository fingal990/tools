<?php

namespace App\Filament\Resources\Pages\Schemas;

use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('页面内容（中英双语）')
                    ->columnSpan(2)
                    ->schema([
                        Tabs::make('语言内容')
                            ->tabs([
                                Tab::make('中文内容')
                                    ->schema([
                                        TextInput::make('title_zh')
                                            ->label('页面标题（中文）')
                                            ->maxLength(255),
                                        RichEditor::make('content_zh')
                                            ->label('页面正文（中文）'),
                                        Textarea::make('meta_description_zh')
                                            ->label('SEO 描述（中文）')
                                            ->rows(2)
                                            ->maxLength(500),
                                    ]),
                                Tab::make('English Content')
                                    ->schema([
                                        TextInput::make('title')
                                            ->label('Page Title (EN)')
                                            ->required()
                                            ->maxLength(255),
                                        RichEditor::make('content')
                                            ->label('Page Content (EN)')
                                            ->required(),
                                        Textarea::make('meta_description')
                                            ->label('Search Engine Description (EN)')
                                            ->rows(2)
                                            ->maxLength(500),
                                    ]),
                            ]),
                        TextInput::make('slug')
                            ->label('URL 别名 (Slug)')
                            ->helperText('页面访问地址：/pages/slug，留空将根据英文标题自动生成。')
                            ->alphaDash()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                    ]),
                Section::make('发布与显示设置')
                    ->schema([
                        Toggle::make('is_published')
                            ->label('立即发布')
                            ->default(true),
                        Toggle::make('show_in_footer')
                            ->label('在页脚显示链接')
                            ->default(true),
                        TextInput::make('sort_order')
                            ->label('页脚排序')
                            ->integer()
                            ->minValue(0)
                            ->default(0),
                    ]),
            ])
            ->columns(3);
    }
}
