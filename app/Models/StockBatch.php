<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id', 'warehouse_id', 'stock_movement_id', 'received_at',
    'unit_cost', 'quantity_received', 'quantity_remaining',
])]
class StockBatch extends Model
{
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'unit_cost' => 'integer',
            'quantity_received' => 'integer',
            'quantity_remaining' => 'integer',
        ];
    }

    /** Open batches of a product in a warehouse, oldest first. */
    public function scopeFifo(Builder $query, int $productId, int $warehouseId): void
    {
        $query->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('quantity_remaining', '>', 0)
            ->orderBy('received_at')
            ->orderBy('id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** The movement that brought this batch into its warehouse. */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }
}
