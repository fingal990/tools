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
                Section::make('Promotion')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Summer sale: $10 off $80')
                            ->helperText('Shown to customers when an automatic promotion applies.'),
                        Toggle::make('is_automatic')
                            ->label('Apply automatically (no code needed)')
                            ->live()
                            ->inline(false),
                        TextInput::make('code')
                            ->maxLength(50)
                            ->alphaDash()
                            ->unique(ignoreRecord: true)
                            ->required(fn (Get $get) => ! $get('is_automatic'))
                            ->hidden(fn (Get $get) => (bool) $get('is_automatic'))
                            ->placeholder('SUMMER10')
                            ->helperText('Customers type this at checkout. Not case-sensitive.'),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->inline(false),
                    ]),
                Section::make('Discount')
                    ->columns(2)
                    ->schema([
                        Radio::make('type')
                            ->options(CouponType::class)
                            ->default(CouponType::Percent)
                            ->required()
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('percent_value')
                            ->label('Percent off')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->suffix('%')
                            ->required(fn (Get $get) => $type($get) === CouponType::Percent)
                            ->visible(fn (Get $get) => $type($get) === CouponType::Percent),
                        MoneyInput::make('fixed_value')
                            ->label('Amount off')
                            ->required(fn (Get $get) => $type($get) === CouponType::Fixed)
                            ->visible(fn (Get $get) => $type($get) === CouponType::Fixed),
                        MoneyInput::make('min_subtotal')
                            ->label('Minimum order subtotal')
                            ->helperText('E.g. $80 for "$10 off orders over $80". Empty: no minimum.'),
                    ]),
                Section::make('Limits')
                    ->columns(2)
                    ->schema([
                        DateTimePicker::make('starts_at')->helperText('Empty: starts now.'),
                        DateTimePicker::make('ends_at')->after('starts_at')->helperText('Empty: never expires.'),
                        TextInput::make('usage_limit')
                            ->label('Total uses allowed')
                            ->integer()
                            ->minValue(1)
                            ->helperText('Empty: unlimited.'),
                        Toggle::make('once_per_customer')
                            ->label('Once per customer (by email)')
                            ->inline(false),
                        TextInput::make('times_used')
                            ->label('Used so far')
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
