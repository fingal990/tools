<?php

namespace App\Services\Checkout;

use App\Models\ShippingZone;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class ShippingCalculator
{
    /**
     * @var EloquentCollection<int, ShippingZone>|null
     */
    private ?EloquentCollection $zones = null;

    /**
     * The zone that ships to this country: the first zone that lists it,
     * otherwise the rest-of-world zone if there is one.
     */
    public function zoneFor(string $countryCode): ?ShippingZone
    {
        $zones = $this->zones();

        return $zones->first(fn (ShippingZone $zone) => ! $zone->is_rest_of_world && $zone->covers($countryCode))
            ?? $zones->first(fn (ShippingZone $zone) => $zone->is_rest_of_world);
    }

    /**
     * Active shipping methods for the country, priced for this cart.
     *
     * @return Collection<int, ShippingOption>
     */
    public function optionsFor(string $countryCode, int $weightGrams, int $subtotal): Collection
    {
        $zone = $this->zoneFor($countryCode);

        if (! $zone) {
            return collect();
        }

        return $zone->methods
            ->map(fn ($method) => new ShippingOption($method, $method->priceFor($weightGrams, $subtotal)))
            ->values();
    }

    /**
     * Countries customers can choose at checkout: code => name.
     *
     * @return array<string, string>
     */
    public function shippableCountries(): array
    {
        $zones = $this->zones()->filter(fn (ShippingZone $zone) => $zone->methods->isNotEmpty());

        if ($zones->contains(fn (ShippingZone $zone) => $zone->is_rest_of_world)) {
            return config('countries');
        }

        $codes = $zones->flatMap(fn (ShippingZone $zone) => $zone->countries ?? [])->unique()->all();

        return array_intersect_key(config('countries'), array_flip($codes));
    }

    /**
     * Zones with only their active methods, loaded once per request.
     *
     * @return EloquentCollection<int, ShippingZone>
     */
    private function zones(): EloquentCollection
    {
        return $this->zones ??= ShippingZone::query()
            ->with(['methods' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
