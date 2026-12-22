<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Product (loaded with the withStock() scope) */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $onHand = (int) ($this->quantity_on_hand ?? 0);

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'unit' => $this->unit,
            'category' => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name] : null,
            'reorder_level' => $this->reorder_level,
            'is_active' => $this->is_active,
            'quantity_on_hand' => $onHand,
            'stock_value' => Money::format((int) ($this->stock_value ?? 0)),
            'is_low_stock' => $this->reorder_level > 0 && $onHand <= $this->reorder_level,
            'has_movements' => (bool) ($this->movements_exists ?? $this->movements()->exists()),
        ];
    }
}
