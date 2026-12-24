<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Order;
use App\Services\OrderService;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (TextEntry $entry) => $entry->money(fn () => config('shop.currency'), divideBy: 100);

        return $schema
            ->components([
                Section::make('Order')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('number')->prefix('#'),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('created_at')->label('Placed')->dateTime(),
                        TextEntry::make('paid_at')->dateTime()->placeholder('Not paid'),
                        TextEntry::make('payment_method')->label('Payment')->formatStateUsing(fn (?string $state) => OrderService::gatewayName($state)),
                        TextEntry::make('shipping_method_name')->label('Shipping method'),
                        TextEntry::make('tracking_number')
                            ->placeholder('—')
                            ->url(fn (Order $record) => $record->tracking_url, shouldOpenInNewTab: true),
                        TextEntry::make('expires_at')
                            ->label('Payment deadline')
                            ->dateTime()
                            ->visible(fn (Order $record) => $record->isAwaitingPayment()),
                        TextEntry::make('customer_note')->placeholder('—')->columnSpanFull(),
                    ]),
                Section::make('Customer')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('email'),
                        TextEntry::make('user.name')
                            ->label('Account')
                            ->placeholder('Guest checkout')
                            ->url(fn (Order $record) => $record->user && CustomerResource::canView($record->user)
                                ? CustomerResource::getUrl('view', ['record' => $record->user])
                                : null),
                        TextEntry::make('shipping_address')
                            ->label('Shipping address')
                            ->state(fn (Order $record) => $record->shippingAddressLines())
                            ->listWithLineBreaks()
                            ->columnSpanFull(),
                    ]),
                Section::make('Items')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->columns(6)
                            ->schema([
                                TextEntry::make('name')->columnSpan(2),
                                TextEntry::make('variant_name')->label('Option')->placeholder('—'),
                                TextEntry::make('sku')->label('SKU')->placeholder('—'),
                                TextEntry::make('quantity')->label('Qty'),
                                $money(TextEntry::make('line_total')->label('Total')),
                            ]),
                        Section::make()
                            ->columns(5)
                            ->schema([
                                $money(TextEntry::make('subtotal')),
                                $money(TextEntry::make('discount_total')->label(fn (Order $record) => $record->coupon_code ? "Discount ({$record->coupon_code})" : 'Discount')),
                                $money(TextEntry::make('shipping_total')->label('Shipping')),
                                $money(TextEntry::make('tax_total')->label(fn (Order $record) => $record->tax_name ?? 'Tax')),
                                $money(TextEntry::make('total'))->weight('bold'),
                            ]),
                    ]),
                Section::make('History')
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('history')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('created_at')->label('When')->dateTime(),
                                TextEntry::make('to_status')->label('Status')->badge(),
                                TextEntry::make('note')->placeholder('—'),
                                TextEntry::make('admin.name')->label('By')->placeholder('System'),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}
