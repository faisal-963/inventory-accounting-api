<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\StockMovement */
class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'sku' => $this->whenLoaded('product', fn () => $this->product->sku),
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse->code),
            'to_warehouse' => $this->whenLoaded('toWarehouse', fn () => $this->toWarehouse?->code),
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? ['code' => $this->supplier->code, 'name' => $this->supplier->name] : null),
            'quantity' => $this->quantity,
            'total_cost' => Money::format($this->total_cost),
            'reference' => $this->reference,
            'occurred_at' => $this->occurred_at->toIso8601String(),
            'consumed_batches' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($a) => [
                'batch_id' => $a->stock_batch_id,
                'received_at' => $a->batch?->received_at?->toIso8601String(),
                'quantity' => $a->quantity,
                'unit_cost' => Money::format($a->unit_cost),
                'cost' => Money::format($a->quantity * $a->unit_cost),
            ])),
            'created_batches' => StockBatchResource::collection($this->whenLoaded('createdBatches')),
            'journal_entry' => new JournalEntryResource($this->whenLoaded('journalEntry')),
        ];
    }
}
