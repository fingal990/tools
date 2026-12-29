<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Services\Quote\QuoteCalculator;
use App\Services\Quote\ScreenQuote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Screen size or cabinet layout for the online quote calculator.
 */
class QuoteCalculationRequest extends FormRequest
{
    private ?Product $cabinet = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $side = QuoteCalculator::MAX_SIDE_CABINETS;

        return [
            'product_id' => ['required', 'integer'],
            'mode' => ['required', 'in:size,cabinets'],
            'unit' => ['required', 'in:m,ft'],
            'width' => ['required_if:mode,size', 'nullable', 'numeric', 'min:0.1', 'max:'.($this->input('unit') === 'ft' ? 1500 : 500)],
            'height' => ['required_if:mode,size', 'nullable', 'numeric', 'min:0.1', 'max:'.($this->input('unit') === 'ft' ? 1500 : 500)],
            'columns' => ['required_if:mode,cabinets', 'nullable', 'integer', 'min:1', "max:{$side}"],
            'rows' => ['required_if:mode,cabinets', 'nullable', 'integer', 'min:1', "max:{$side}"],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $product = Product::query()->active()->with('spec')->find((int) $this->input('product_id'));

            if (! $product || ! $product->spec?->isCabinet()) {
                $validator->errors()->add('product_id', 'Please choose a display cabinet.');

                return;
            }

            $this->cabinet = $product;
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['product_id' => 'cabinet', 'columns' => 'cabinets across', 'rows' => 'cabinets down'];
    }

    public function cabinet(): Product
    {
        return $this->cabinet;
    }

    public function calculate(QuoteCalculator $calculator): ScreenQuote
    {
        $unit = (string) $this->input('unit');

        return $this->input('mode') === 'cabinets'
            ? $calculator->forCabinets($this->cabinet(), (int) $this->input('columns'), (int) $this->input('rows'), $unit)
            : $calculator->forSize($this->cabinet(), (float) $this->input('width'), (float) $this->input('height'), $unit);
    }
}
