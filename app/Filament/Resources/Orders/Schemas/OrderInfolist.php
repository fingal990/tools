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
                Section::make('订单信息')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('number')->label('订单号')->prefix('#'),
                        TextEntry::make('status')->label('订单状态')->badge(),
                        TextEntry::make('created_at')->label('下单时间')->dateTime(),
                        TextEntry::make('paid_at')->label('付款时间')->dateTime()->placeholder('未付款'),
                        TextEntry::make('payment_method')->label('支付方式')->formatStateUsing(fn (?string $state) => OrderService::gatewayName($state)),
                        TextEntry::make('shipping_method_name')->label('配送方式'),
                        TextEntry::make('tracking_number')
                            ->label('物流单号')
                            ->placeholder('—')
                            ->url(fn (Order $record) => $record->tracking_url, shouldOpenInNewTab: true),
                        TextEntry::make('expires_at')
                            ->label('付款截止时间')
                            ->dateTime()
                            ->visible(fn (Order $record) => $record->isAwaitingPayment()),
                        TextEntry::make('customer_note')->label('客户备注')->placeholder('—')->columnSpanFull(),
                    ]),
                Section::make('客户与收货信息')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('email')->label('联系邮箱'),
                        TextEntry::make('user.name')
                            ->label('关联账号')
                            ->placeholder('访客下单')
                            ->url(fn (Order $record) => $record->user && CustomerResource::canView($record->user)
                                ? CustomerResource::getUrl('view', ['record' => $record->user])
                                : null),
                        TextEntry::make('shipping_address')
                            ->label('收货地址')
                            ->state(fn (Order $record) => $record->shippingAddressLines())
                            ->listWithLineBreaks()
                            ->columnSpanFull(),
                    ]),
                Section::make('商品明细')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->columns(6)
                            ->schema([
                                TextEntry::make('name')->label('商品名称')->columnSpan(2),
                                TextEntry::make('variant_name')->label('规格')->placeholder('—'),
                                TextEntry::make('sku')->label('SKU')->placeholder('—'),
                                TextEntry::make('quantity')->label('数量'),
                                $money(TextEntry::make('line_total')->label('小计')),
                            ]),
                        Section::make()
                            ->columns(5)
                            ->schema([
                                $money(TextEntry::make('subtotal')->label('商品总额')),
                                $money(TextEntry::make('discount_total')->label(fn (Order $record) => $record->coupon_code ? "优惠 ({$record->coupon_code})" : '优惠折扣')),
                                $money(TextEntry::make('shipping_total')->label('运费')),
                                $money(TextEntry::make('tax_total')->label(fn (Order $record) => $record->tax_name ?? '税费')),
                                $money(TextEntry::make('total')->label('实付总额'))->weight('bold'),
                            ]),
                    ]),
                Section::make('状态流转记录')
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('history')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('created_at')->label('时间')->dateTime(),
                                TextEntry::make('to_status')->label('变更状态')->badge(),
                                TextEntry::make('note')->label('备注')->placeholder('—'),
                                TextEntry::make('admin.name')->label('操作人')->placeholder('系统'),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}
