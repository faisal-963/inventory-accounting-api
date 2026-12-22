<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sku', 'name', 'unit', 'category_id', 'reorder_level', 'is_active'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected $attributes = ['is_active' => true, 'reorder_level' => 0];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'reorder_level' => 'integer'];
    }

    /**
     * Adds quantity_on_hand and stock_value (minor units) from the open batches.
     */
    public function scopeWithStock(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->addSelect([
            'quantity_on_hand' => StockBatch::selectRaw('COALESCE(SUM(quantity_remaining), 0)')->whereColumn('product_id', 'products.id'),
            'stock_value' => StockBatch::selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0)')->whereColumn('product_id', 'products.id'),
        ]);
    }

    /** Active products whose stock fell to or below their reorder level. */
    public function scopeLowStock(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('is_active', true)
            ->where('reorder_level', '>', 0)
            ->whereRaw('(SELECT COALESCE(SUM(quantity_remaining), 0) FROM stock_batches WHERE stock_batches.product_id = products.id) <= products.reorder_level');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
