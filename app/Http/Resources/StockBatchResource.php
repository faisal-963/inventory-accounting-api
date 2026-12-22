<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\StockBatch */
class StockBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse->code),
            'received_at' => $this->received_at->toIso8601String(),
            'unit_cost' => Money::format($this->unit_cost),
            'quantity_received' => $this->quantity_received,
            'quantity_remaining' => $this->quantity_remaining,
            'remaining_value' => Money::format($this->quantity_remaining * $this->unit_cost),
        ];
    }
}
