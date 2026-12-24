<?php

namespace App\Services\Inventory;

use App\Enums\MovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;

/**
 * The card of one product: every movement with the quantity left after it.
 * For one warehouse, or for all of them together (then a transfer changes nothing).
 */
class StockCard
{
    /** @return list<array{movement: StockMovement, change: int, balance: int}> newest first */
    public function of(Product $product, ?Warehouse $warehouse = null): array
    {
        $movements = $product->movements()
            ->with(['warehouse', 'toWarehouse', 'supplier'])
            ->when($warehouse, fn ($query) => $query->where(
                fn ($q) => $q->where('warehouse_id', $warehouse->id)->orWhere('to_warehouse_id', $warehouse->id)
            ))
            ->orderBy('occurred_at')->orderBy('id')
            ->get();

        $balance = 0;
        $lines = [];

        foreach ($movements as $movement) {
            $change = $this->change($movement, $warehouse);
            $balance += $change;
            $lines[] = ['movement' => $movement, 'change' => $change, 'balance' => $balance];
        }

        return array_reverse($lines);
    }

    /** How many units the movement added (+) or took away (-). */
    private function change(StockMovement $movement, ?Warehouse $warehouse): int
    {
        return match ($movement->type) {
            MovementType::Receipt, MovementType::Adjustment => $movement->quantity, // an adjustment has its own sign
            MovementType::Issue => -$movement->quantity,
            MovementType::Transfer => match (true) {
                $warehouse === null => 0,
                $movement->to_warehouse_id === $warehouse->id => $movement->quantity,
                default => -$movement->quantity,
            },
        };
    }
}
