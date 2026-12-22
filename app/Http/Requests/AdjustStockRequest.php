<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class AdjustStockRequest extends StockRequest
{
    public function rules(): array
    {
        return $this->commonRules() + [
            // Positive adds stock found in a count, negative removes missing or damaged stock.
            'quantity' => ['required', 'integer', 'not_in:0'],
            'unit_cost' => [Rule::requiredIf(fn () => (int) $this->input('quantity') > 0), 'nullable', 'decimal:0,2', 'min:0'],
        ];
    }
}
