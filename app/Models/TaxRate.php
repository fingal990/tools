<?php

namespace App\Models;

use Database\Factories\TaxRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'country_code', 'state', 'rate', 'applies_to_shipping'])]
class TaxRate extends Model
{
    /** @use HasFactory<TaxRateFactory> */
    use HasFactory;

    /**
     * Tax in cents on the given amounts (cents). Prices are tax-exclusive.
     */
    public function taxOn(int $subtotal, int $shipping): int
    {
        $taxable = $subtotal + ($this->applies_to_shipping ? $shipping : 0);

        return (int) round($taxable * (float) $this->rate / 100);
    }

    /**
     * "20%" or "8.875%".
     */
    public function formattedRate(): string
    {
        return rtrim(rtrim(number_format((float) $this->rate, 3, '.', ''), '0'), '.').'%';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:3',
            'applies_to_shipping' => 'boolean',
        ];
    }
}
