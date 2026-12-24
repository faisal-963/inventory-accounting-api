<?php

namespace App\Http\Requests;

use App\Models\Warehouse;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StockCountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'warehouse' => ['required', 'string', 'exists:warehouses,code'],
            'reference' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'max:2000'],
            'lines.*' => [$this->costForFoundStock()],
            'lines.*.sku' => ['required', 'string', 'distinct', 'exists:products,sku'],
            'lines.*.expected' => ['required', 'integer', 'min:0'],
            'lines.*.counted' => ['required', 'integer', 'min:0'],
            'lines.*.unit_cost' => ['nullable', 'decimal:0,2', 'min:0'],
        ];
    }

    public function warehouse(): Warehouse
    {
        return Warehouse::where('code', $this->validated('warehouse'))->firstOrFail();
    }

    /** @return list<array{sku: string, expected: int, counted: int, unit_cost: ?int}> */
    public function lines(): array
    {
        return array_map(fn (array $line) => [
            'sku' => $line['sku'],
            'expected' => (int) $line['expected'],
            'counted' => (int) $line['counted'],
            'unit_cost' => isset($line['unit_cost']) ? Money::toMinor($line['unit_cost']) : null,
        ], array_values($this->validated('lines')));
    }

    /** Found stock opens a new batch, and a batch needs a cost. */
    private function costForFoundStock(): Closure
    {
        return function (string $attribute, mixed $line, Closure $fail): void {
            $found = (int) ($line['counted'] ?? 0) > (int) ($line['expected'] ?? 0);

            if ($found && ! isset($line['unit_cost'])) {
                $fail(__('messages.stock.count_needs_cost', ['sku' => is_string($line['sku'] ?? null) ? $line['sku'] : '']));
            }
        };
    }
}
