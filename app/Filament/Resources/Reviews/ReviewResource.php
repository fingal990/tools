<?php

namespace App\Filament\Resources\Reviews;

use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Models\ProductReview;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ReviewResource extends Resource
{
    protected static ?string $model = ProductReview::class;

    protected static ?string $modelLabel = '评价';

    protected static ?string $pluralModelLabel = '评价';

    protected static ?string $navigationLabel = '商品评价';

    protected static ?string $slug = 'reviews';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = '商品目录';

    protected static ?int $navigationSort = 4;

    /**
     * Reviews waiting for approval.
     */
    public static function getNavigationBadge(): ?string
    {
        $count = ProductReview::query()->where('status', ReviewStatus::Pending)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return ReviewsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReviews::route('/'),
        ];
    }
}
