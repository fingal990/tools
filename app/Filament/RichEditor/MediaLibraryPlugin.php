<?php

namespace App\Filament\RichEditor;

use App\Models\MediaFile;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\HasToolbarButtons;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * Toolbar button that inserts an image from the file manager into the text.
 */
class MediaLibraryPlugin implements HasToolbarButtons, RichContentPlugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getTipTapPhpExtensions(): array
    {
        return [];
    }

    public function getTipTapJsExtensions(): array
    {
        return [];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('mediaLibrary')
                ->label('Insert image from file manager')
                ->icon(Heroicon::OutlinedPhoto)
                ->action(),
        ];
    }

    public function getEditorActions(): array
    {
        return [
            Action::make('mediaLibrary')
                ->modalHeading('Insert image from file manager')
                ->modalWidth(Width::Large)
                ->schema([
                    Select::make('path')
                        ->label('Image')
                        ->required()
                        ->searchable()
                        ->allowHtml()
                        ->placeholder('Type to search by file name')
                        ->getSearchResultsUsing(fn (string $search) => self::options(
                            MediaFile::query()->images()->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->latest('id')->limit(30)->get(),
                        ))
                        ->options(fn () => self::options(MediaFile::query()->images()->latest('id')->limit(30)->get()))
                        ->getOptionLabelUsing(fn (?string $value) => e(MediaFile::query()->where('path', $value)->value('name') ?? $value)),
                    TextInput::make('alt')
                        ->label('Description for screen readers and search engines')
                        ->maxLength(255),
                ])
                ->action(function (array $arguments, array $data, RichEditor $component): void {
                    $file = MediaFile::query()->images()->where('path', $data['path'])->firstOrFail();

                    $component->runCommands([
                        EditorCommand::make('insertContent', arguments: [[
                            'type' => 'image',
                            'attrs' => [
                                'src' => $file->url(),
                                'alt' => $data['alt'] ?: pathinfo($file->name, PATHINFO_FILENAME),
                                'id' => $file->path,
                            ],
                        ]]),
                    ], editorSelection: $arguments['editorSelection'] ?? null);
                }),
        ];
    }

    public function getEnabledToolbarButtons(): array
    {
        return ['mediaLibrary'];
    }

    public function getDisabledToolbarButtons(): array
    {
        return [];
    }

    /**
     * @param  iterable<MediaFile>  $files
     * @return array<string, string> path => thumbnail and name (HTML)
     */
    private static function options(iterable $files): array
    {
        $options = [];

        foreach ($files as $file) {
            $options[$file->path] = '<span style="display:flex;align-items:center;gap:.5rem">'
                .'<img src="'.e($file->url()).'" alt="" style="width:2.5rem;height:2.5rem;object-fit:cover;border-radius:.25rem">'
                .'<span>'.e($file->name).'</span></span>';
        }

        return $options;
    }
}
