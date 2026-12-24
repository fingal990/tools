<?php

namespace App\Http\Requests;

use App\Services\Checkout\ShippingCalculator;
use Illuminate\Validation\Rule;

class CheckoutAddressRequest extends AddressRequest
{
    public function usesSavedAddress(): bool
    {
        return $this->user('web') !== null
            && $this->filled('address_id')
            && $this->input('address_id') !== 'new';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user('web');

        $rules = $user
            ? []
            : ['email' => ['required', 'string', 'email', 'max:255']];

        if ($this->usesSavedAddress()) {
            return [
                ...$rules,
                'address_id' => ['required', 'integer', Rule::exists('addresses', 'id')->where('user_id', $user->id)],
            ];
        }

        $addressRules = parent::rules();
        unset($addressRules['is_default']);

        $addressRules['country_code'] = [
            'required',
            Rule::in(array_keys(app(ShippingCalculator::class)->shippableCountries())),
        ];

        return [
            ...$rules,
            ...$addressRules,
            'save_address' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'country_code.in' => 'Sorry, we do not ship to this country yet.',
        ];
    }
}
