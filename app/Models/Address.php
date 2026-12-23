<?php

namespace App\Models;

use Database\Factories\AddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'first_name', 'last_name', 'company', 'line1', 'line2',
    'city', 'state', 'postal_code', 'country_code', 'phone', 'is_default',
])]
class Address extends Model
{
    /** @use HasFactory<AddressFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function countryName(): string
    {
        return config("countries.{$this->country_code}", $this->country_code);
    }

    /**
     * Address lines for display, without empty parts.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $cityLine = trim(implode(' ', array_filter([
            $this->city.($this->state ? ',' : ''),
            $this->state,
            $this->postal_code,
        ])));

        return array_values(array_filter([
            $this->fullName(),
            $this->company,
            $this->line1,
            $this->line2,
            $cityLine,
            $this->countryName(),
            $this->phone,
        ]));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }
}
