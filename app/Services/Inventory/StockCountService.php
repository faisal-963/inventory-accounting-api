<?php

namespace App\Services\Inventory;

use App\Exceptions\ConflictException;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Counting a whole warehouse.
 *
 * sheet() says what the books expect, somebody counts, and save() books each difference
 * as an ordinary adjustment. Products whose count is right get no movement.
 */
class StockCountService
{
    public function __construct(private readonly InventoryService $inventory)
    {
    }

    /**
     * Active products, plus inactive ones that still have stock here.
     *
     * @return Collection<int, Product> each with "expected" and "last_cost" (minor units, null if never bought)
     */
    public function sheet(Warehouse $warehouse): Collection
    {
        return Product::query()
            ->select('products.*')
            ->addSelect([
                'expected' => StockBatch::selectRaw('COALESCE(SUM(quantity_remaining), 0)')
                    ->whereColumn('product_id', 'products.id')
                    ->where('warehouse_id', $warehouse->id),
                'last_cost' => StockBatch::select('unit_cost')
                    ->whereColumn('product_id', 'products.id')
                    ->latest('received_at')->latest('id')
                    ->limit(1),
            ])
            ->orderBy('sku')
            ->get()
            ->filter(fn (Product $product) => $product->is_active || $product->expected > 0)
            ->values();
    }

    /**
     * @param  list<array{sku: string, expected: int, counted: int, unit_cost: ?int}>  $lines
     * @return list<StockMovement> one adjustment per difference
     */
    public function save(Warehouse $warehouse, array $lines, ?string $reference, int $userId): array
    {
        return DB::transaction(function () use ($warehouse, $lines, $reference, $userId) {
            $movements = [];

            foreach ($lines as $line) {
                $product = Product::where('sku', $line['sku'])->firstOrFail();
                $this->assertNothingMoved($product, $warehouse, $line['expected']);

                $difference = $line['counted'] - $line['expected'];
                if ($difference !== 0) {
                    $movements[] = $this->inventory->adjust($product, $warehouse, $difference, $line['unit_cost'], $reference, null, $userId);
                }
            }

            return $movements;
        });
    }

    /** If stock came or went after the sheet was opened, the counted number no longer fits the books. */
    private function assertNothingMoved(Product $product, Warehouse $warehouse, int $expected): void
    {
        $now = (int) StockBatch::query()->fifo($product->id, $warehouse->id)->lockForUpdate()->get()->sum('quantity_remaining');

        if ($now !== $expected) {
            throw new ConflictException(__('messages.stock.count_outdated', ['sku' => $product->sku, 'expected' => $expected, 'now' => $now]));
        }
    }
}
