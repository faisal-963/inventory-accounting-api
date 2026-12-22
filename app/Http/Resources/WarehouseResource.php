<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Warehouse (loaded with the withStock() scope) */
class WarehouseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address,
            'is_active' => $this->is_active,
            'quantity_on_hand' => (int) ($this->quantity_on_hand ?? 0),
            'stock_value' => Money::format((int) ($this->stock_value ?? 0)),
            'has_movements' => $this->hasMovements(),
        ];
    }
}
