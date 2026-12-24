<?php

namespace App\Http\Resources;

use App\Models\PurchaseOrderLine;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\PurchaseOrder */
class PurchaseOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number(),
            'status' => $this->status->value,
            'supplier' => $this->supplier->only(['code', 'name']),
            'warehouse' => $this->warehouse->code,
            'ordered_on' => $this->ordered_on->toDateString(),
            'received_at' => $this->received_at?->toIso8601String(),
            'notes' => $this->notes,
            'lines' => $this->lines->map(fn (PurchaseOrderLine $line) => [
                'sku' => $line->product->sku,
                'name' => $line->product->name,
                'unit' => $line->product->unit,
                'quantity' => $line->quantity,
                'unit_cost' => Money::format($line->unit_cost),
                'total' => Money::format($line->quantity * $line->unit_cost),
            ]),
            'total' => Money::format($this->lines->sum(fn (PurchaseOrderLine $line) => $line->quantity * $line->unit_cost)),
        ];
    }
}
