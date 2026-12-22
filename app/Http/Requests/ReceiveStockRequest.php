<?php

namespace App\Http\Requests;

use App\Models\Supplier;
use Illuminate\Validation\Rule;

class ReceiveStockRequest extends StockRequest
{
    public function rules(): array
    {
        return array_merge($this->commonRules(), [
            // Inactive products and warehouses cannot receive new stock.
            'sku' => ['required', 'string', Rule::exists('products', 'sku')->where('is_active', true)],
            'warehouse' => ['required', 'string', Rule::exists('warehouses', 'code')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_cost' => ['required', 'decimal:0,2', 'min:0'],
            'supplier' => ['nullable', 'string', 'exists:suppliers,code'],
        ]);
    }

    public function messages(): array
    {
        return [
            'sku.exists' => __('messages.stock.product_unavailable'),
            'warehouse.exists' => __('messages.stock.warehouse_unavailable'),
        ];
    }

    public function supplier(): ?Supplier
    {
        $code = $this->validated('supplier');

        return $code ? Supplier::where('code', $code)->firstOrFail() : null;
    }
}
