<?php

namespace App\Filament\Resources\Coupons\Schemas;

use App\Enums\CouponType;
use App\Filament\Forms\MoneyInput;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * The single `value` column holds a percent or cents, so the form shows two
 * separate fields and normalize()/denormalize() translate between them.
 */
class CouponForm
{
    public static function configure(Schema $schema): Schema
    {
        $type = fn (Get $get) => $get('type') instanceof CouponType ? $get('type') : CouponType::tryFrom((string) $get('type'));

        return $schema
            ->components([
                Section::make('促销活动信息')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('活动名称')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('例如：满 $80 减 $10')
                            ->helperText('自动满减生效时将向客户展示该名称。'),
                        Toggle::make('is_automatic')
                            ->label('自动生效（无需输入优惠码）')
                            ->live()
                            ->inline(false),
                        TextInput::make('code')
                            ->label('优惠码')
                            ->maxLength(50)
                            ->alphaDash()
                            ->unique(ignoreRecord: true)
                            ->required(fn (Get $get) => ! $get('is_automatic'))
                            ->hidden(fn (Get $get) => (bool) $get('is_automatic'))
                            ->placeholder('SUMMER10')
                            ->helperText('客户在结算页输入此代码即可享受优惠（不区分大小写）。'),
                        Toggle::make('is_active')
                            ->label('启用活动')
                            ->default(true)
                            ->inline(false),
                    ]),
                Section::make('优惠规则')
                    ->columns(2)
                    ->schema([
                        Radio::make('type')
                            ->label('优惠类型')
                            ->options(CouponType::class)
                            ->default(CouponType::Percent)
                            ->required()
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('percent_value')
                            ->label('折扣比例')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->suffix('%')
                            ->required(fn (Get $get) => $type($get) === CouponType::Percent)
                            ->visible(fn (Get $get) => $type($get) === CouponType::Percent),
                        MoneyInput::make('fixed_value')
                            ->label('立减金额')
                            ->required(fn (Get $get) => $type($get) === CouponType::Fixed)
                            ->visible(fn (Get $get) => $type($get) === CouponType::Fixed),
                        MoneyInput::make('min_subtotal')
                            ->label('最低消费门槛')
                            ->helperText('例如满 $80 减 $10 需填 80；留空表示无门槛。'),
                    ]),
                Section::make('使用限制与有效期')
                    ->columns(2)
                    ->schema([
                        DateTimePicker::make('starts_at')->label('开始时间')->helperText('留空表示立即生效。'),
                        DateTimePicker::make('ends_at')->label('结束时间')->after('starts_at')->helperText('留空表示永久有效。'),
                        TextInput::make('usage_limit')
                            ->label('总可使用次数上限')
                            ->integer()
                            ->minValue(1)
                            ->helperText('留空表示不限次数。'),
                        Toggle::make('once_per_customer')
                            ->label('每位客户限用一次（按邮箱判断）')
                            ->inline(false),
                        TextInput::make('times_used')
                            ->label('已使用次数')
                            ->disabled()
                            ->dehydrated(false)
                            ->visibleOn('edit'),
                    ]),
            ])
            ->columns(1);
    }

    /**
     * Form fields → database columns.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $type = $data['type'] instanceof CouponType ? $data['type'] : CouponType::from($data['type']);

        $data['value'] = match ($type) {
            CouponType::Percent => (int) ($data['percent_value'] ?? 0),
            CouponType::Fixed => (int) ($data['fixed_value'] ?? 0),
            CouponType::FreeShipping => 0,
        };

        if (! empty($data['is_automatic'])) {
            $data['code'] = null;
        }

        unset($data['percent_value'], $data['fixed_value']);

        return $data;
    }

    /**
     * Database columns → form fields.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function denormalize(array $data): array
    {
        $type = $data['type'] instanceof CouponType ? $data['type'] : CouponType::from($data['type']);

        // Cents: MoneyInput shows them as dollars when the form is filled.
        $data['percent_value'] = $type === CouponType::Percent ? $data['value'] : null;
        $data['fixed_value'] = $type === CouponType::Fixed ? $data['value'] : null;

        return $data;
    }
}
