<?php

namespace App\Models;

use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

#[Fillable([
    'type', 'product_id', 'warehouse_id', 'to_warehouse_id', 'supplier_id', 'quantity',
    'total_cost', 'reference', 'notes', 'occurred_at', 'user_id',
])]
class StockMovement extends Model
{
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'quantity' => 'integer',
            'total_cost' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    /** Batches this movement consumed (issues, transfers, negative adjustments). */
    public function allocations(): HasMany
    {
        return $this->hasMany(BatchAllocation::class);
    }

    /** Batches this movement created (receipts, transfers, positive adjustments). */
    public function createdBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function journalEntry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source');
    }
}
