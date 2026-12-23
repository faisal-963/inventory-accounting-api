<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Shared rules and helpers for the stock movement requests.
 * Products and warehouses are referenced by their business codes (sku / code), not database ids.
 */
abstract class StockRequest extends FormRequest
{
    protected function commonRules(): array
    {
        return [
            'sku' => ['required', 'string', 'exists:products,sku'],
            'warehouse' => ['required', 'string', 'exists:warehouses,code'],
            'reference' => ['nullable', 'string', 'max:100'],
            // Not in the future. The 14 hours: in the time zones furthest ahead of UTC the next day has already begun.
            'occurred_at' => ['nullable', 'date', 'before_or_equal:'.now()->addHours(14)->toDateTimeString()],
        ];
    }

    public function product(): Product
    {
        return Product::where('sku', $this->validated('sku'))->firstOrFail();
    }

    public function warehouse(string $key = 'warehouse'): Warehouse
    {
        return Warehouse::where('code', $this->validated($key))->firstOrFail();
    }

    public function occurredAt(): ?Carbon
    {
        $value = $this->validated('occurred_at');

        return $value ? Carbon::parse($value) : null;
    }
}
