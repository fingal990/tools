<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddressRequest extends FormRequest
{
    /**
     * Countries whose addresses need a state/province for shipping and tax.
     */
    public const COUNTRIES_REQUIRING_STATE = ['US', 'CA', 'AU'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'company' => ['nullable', 'string', 'max:255'],
            'line1' => ['required', 'string', 'max:255'],
            'line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => [Rule::requiredIf(in_array($this->input('country_code'), self::COUNTRIES_REQUIRING_STATE, true)), 'nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', Rule::in(array_keys(config('countries')))],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_default' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'line1' => 'address',
            'line2' => 'apartment, suite, etc.',
            'state' => 'state / province',
            'country_code' => 'country',
        ];
    }
}
