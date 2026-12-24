<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPage extends EditRecord
{
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('View on store')
                ->color('gray')
                ->url(fn (Page $record) => route('pages.show', $record), shouldOpenInNewTab: true)
                ->visible(fn (Page $record) => $record->is_published),
            DeleteAction::make(),
        ];
    }
}
