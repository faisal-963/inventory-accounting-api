<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchaseOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'supplier' => ['required', 'string', 'exists:suppliers,code'],
            'warehouse' => ['required', 'string', Rule::exists('warehouses', 'code')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.sku' => ['required', 'string', 'distinct', Rule::exists('products', 'sku')->where('is_active', true)],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_cost' => ['required', 'decimal:0,2', 'min:0', 'max:1000000'],
        ];
    }

    public function supplier(): Supplier
    {
        return Supplier::where('code', $this->validated('supplier'))->firstOrFail();
    }

    public function warehouse(): Warehouse
    {
        return Warehouse::where('code', $this->validated('warehouse'))->firstOrFail();
    }

    /** @return list<array{product_id: int, quantity: int, unit_cost: int}> */
    public function lines(): array
    {
        $lines = $this->validated('lines');
        $ids = Product::whereIn('sku', array_column($lines, 'sku'))->pluck('id', 'sku');

        return array_map(fn (array $line) => [
            'product_id' => $ids[$line['sku']],
            'quantity' => (int) $line['quantity'],
            'unit_cost' => Money::toMinor($line['unit_cost']),
        ], array_values($lines));
    }
}
