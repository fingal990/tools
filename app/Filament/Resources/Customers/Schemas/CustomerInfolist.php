<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Models\Address;
use App\Models\User;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CustomerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Customer')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('email'),
                        TextEntry::make('email_verified_at')->label('Email verified')->dateTime()->placeholder('Not verified'),
                        TextEntry::make('created_at')->label('Joined')->dateTime(),
                        TextEntry::make('paid_orders')
                            ->label('Paid orders')
                            ->state(fn (User $record) => $record->orders()->revenue()->count()),
                        TextEntry::make('total_spent')
                            ->label('Total spent')
                            ->state(fn (User $record) => Money::format((int) $record->orders()->revenue()->sum('total'))),
                    ]),
                Section::make('Addresses')
                    ->schema([
                        RepeatableEntry::make('addresses')
                            ->hiddenLabel()
                            ->placeholder('No saved addresses.')
                            ->schema([
                                TextEntry::make('lines')
                                    ->hiddenLabel()
                                    ->state(fn (Address $record) => implode(', ', $record->lines()))
                                    ->helperText(fn (Address $record) => $record->is_default ? 'Default address' : null),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}
