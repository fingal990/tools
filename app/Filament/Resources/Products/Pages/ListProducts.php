<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\Catalog\CatalogCsv;
use App\Services\Catalog\ImportResult;
use App\Support\StoreSettings;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('exportProducts')
                    ->label('导出商品 (CSV)')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (CatalogCsv $csv) => $this->download('products', fn ($out) => $csv->exportProducts($out))),
                Action::make('exportVariants')
                    ->label('导出变体 (CSV)')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (CatalogCsv $csv) => $this->download('variants', fn ($out) => $csv->exportVariants($out))),
                $this->importAction('importProducts', '导入商品 (CSV)', fn (CatalogCsv $csv, string $path) => $csv->importProducts($path)),
                $this->importAction('importVariants', '导入变体 (CSV)', fn (CatalogCsv $csv, string $path) => $csv->importVariants($path)),
            ])
                ->label('导入 / 导出')
                ->icon(Heroicon::OutlinedArrowsUpDown)
                ->button()
                ->color('gray'),
            CreateAction::make()->label('添加新商品'),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $threshold = app(StoreSettings::class)->lowStockThreshold();

        return [
            'all' => Tab::make('全部商品')
                ->badge(Product::query()->count()),
            'active' => Tab::make('在售中')
                ->badge(Product::query()->where('is_active', true)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', true)),
            'featured' => Tab::make('首页精选')
                ->badge(Product::query()->where('is_featured', true)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_featured', true)),
            'low_stock' => Tab::make('低库存预警')
                ->badge(Product::query()->where('quantity', '<=', $threshold)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('quantity', '<=', $threshold)),
            'inactive' => Tab::make('已下架')
                ->badge(Product::query()->where('is_active', false)->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', false)),
        ];
    }

    /**
     * @param  callable(resource): void  $write
     */
    private function download(string $name, callable $write): StreamedResponse
    {
        return response()->streamDownload(function () use ($write): void {
            $out = fopen('php://output', 'w');
            // Byte order mark, so Excel opens the file as UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            $write($out);
            fclose($out);
        }, "{$name}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  callable(CatalogCsv, string): ImportResult  $import
     */
    private function importAction(string $name, string $label, callable $import): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalDescription('Rows are matched by SKU: existing products are updated and new SKUs are created. Empty cells keep the current value. Export first to get a file with the right columns.')
            ->schema([
                FileUpload::make('file')
                    ->label('CSV file (UTF-8)')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                    ->maxSize(10240)
                    ->disk('local')
                    ->directory('imports')
                    ->required(),
            ])
            ->modalSubmitActionLabel('Import')
            ->action(function (array $data, CatalogCsv $csv) use ($import): void {
                $disk = Storage::disk('local');

                try {
                    $result = $import($csv, $disk->path($data['file']));
                } catch (RuntimeException $e) {
                    Notification::make()->title('Import failed')->body($e->getMessage())->danger()->persistent()->send();

                    return;
                } finally {
                    $disk->delete($data['file']);
                }

                $notification = Notification::make()
                    ->title('Import finished: '.$result->summary())
                    ->body(implode("\n", array_slice($result->errors, 0, 10)).(count($result->errors) > 10 ? "\n…and ".(count($result->errors) - 10).' more.' : ''));

                ($result->errors === [] ? $notification->success() : $notification->warning()->persistent())->send();
            });
    }
}
