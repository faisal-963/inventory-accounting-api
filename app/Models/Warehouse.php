<?php

namespace App\Models;

use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'address', 'is_active'])]
class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Adds quantity_on_hand and stock_value (minor units) from the open batches. */
    public function scopeWithStock(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->addSelect([
            'quantity_on_hand' => StockBatch::selectRaw('COALESCE(SUM(quantity_remaining), 0)')->whereColumn('warehouse_id', 'warehouses.id'),
            'stock_value' => StockBatch::selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0)')->whereColumn('warehouse_id', 'warehouses.id'),
        ]);
    }

    /** Movements from or to this warehouse. */
    public function hasMovements(): bool
    {
        return StockMovement::where('warehouse_id', $this->id)->orWhere('to_warehouse_id', $this->id)->exists();
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }
}
