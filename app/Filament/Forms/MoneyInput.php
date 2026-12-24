<?php

namespace App\Filament\Forms;

use App\Support\Money;
use Filament\Forms\Components\TextInput;

/**
 * Dollar amount in the form, cents in the database.
 */
class MoneyInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->numeric()
            ->minValue(0)
            ->step(0.01)
            ->prefix('$')
            ->formatStateUsing(fn (mixed $state): ?float => $state === null ? null : Money::fromCents((int) $state))
            ->dehydrateStateUsing(fn (mixed $state): ?int => Money::toCents($state));
    }
}
