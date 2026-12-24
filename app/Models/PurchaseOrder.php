<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['supplier_id', 'warehouse_id', 'status', 'ordered_on', 'received_at', 'notes', 'user_id'])]
class PurchaseOrder extends Model
{
    protected function casts(): array
    {
        return ['status' => PurchaseOrderStatus::class, 'ordered_on' => 'date', 'received_at' => 'datetime'];
    }

    /** "PO-0007": taken from the id, so two people saving at once never get the same number. */
    public function number(): string
    {
        return sprintf('PO-%04d', $this->id);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }
}
