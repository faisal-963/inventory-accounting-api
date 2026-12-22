<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class TransferStockRequest extends StockRequest
{
    public function messages(): array
    {
        return ['to_warehouse.exists' => __('messages.stock.destination_unavailable')];
    }

    public function rules(): array
    {
        return $this->commonRules() + [
            'to_warehouse' => ['required', 'string', Rule::exists('warehouses', 'code')->where('is_active', true), 'different:warehouse'],
            'quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
