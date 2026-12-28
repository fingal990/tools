<?php

namespace App\Filament\Resources\Reviews\Tables;

use App\Enums\ReviewStatus;
use App\Models\ProductReview;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('product.name')->label('商品名称')->searchable()->limit(40),
                TextColumn::make('rating')->label('评分')->formatStateUsing(fn (int $state) => str_repeat('★', $state))->color('warning')->sortable(),
                TextColumn::make('body')
                    ->label('评价内容')
                    ->description(fn (ProductReview $record) => $record->title, position: 'above')
                    ->wrap()
                    ->limit(200),
                TextColumn::make('author_name')->label('评价人'),
                IconColumn::make('is_verified_purchase')->label('已购买')->boolean(),
                TextColumn::make('status')->label('状态')->badge(),
                TextColumn::make('created_at')->label('提交时间')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('审核状态')->options(ReviewStatus::class)->default(ReviewStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('通过')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (ProductReview $record) => $record->status !== ReviewStatus::Approved)
                    ->action(fn (ProductReview $record) => $record->update(['status' => ReviewStatus::Approved])),
                Action::make('reject')
                    ->label('拒绝')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (ProductReview $record) => $record->status !== ReviewStatus::Rejected)
                    ->action(fn (ProductReview $record) => $record->update(['status' => ReviewStatus::Rejected])),
                DeleteAction::make()->label('删除'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')
                        ->label('批量通过')
                        ->icon(Heroicon::OutlinedCheck)
                        ->action(fn (Collection $records) => $records->each->update(['status' => ReviewStatus::Approved])),
                    BulkAction::make('reject')
                        ->label('批量拒绝')
                        ->icon(Heroicon::OutlinedXMark)
                        ->action(fn (Collection $records) => $records->each->update(['status' => ReviewStatus::Rejected])),
                    DeleteBulkAction::make()->label('批量删除'),
                ]),
            ]);
    }
}
