<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\ConflictException;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * An order says what was asked for; it changes neither the stock nor the ledger.
 * Receiving it books one ordinary stock receipt per line, and those do.
 */
class PurchaseOrderService
{
    public function __construct(private readonly InventoryService $inventory)
    {
    }

    /** @param  list<array{product_id: int, quantity: int, unit_cost: int}>  $lines  costs in minor units */
    public function create(Supplier $supplier, Warehouse $warehouse, array $lines, ?string $notes, ?int $userId): PurchaseOrder
    {
        return DB::transaction(function () use ($supplier, $warehouse, $lines, $notes, $userId) {
            $order = PurchaseOrder::create([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'status' => PurchaseOrderStatus::Open,
                'ordered_on' => today(),
                'notes' => $notes,
                'user_id' => $userId,
            ]);
            $order->lines()->createMany($lines);

            return $order;
        });
    }

    public function receive(PurchaseOrder $order, ?int $userId): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $userId) {
            $order = $this->lockOpen($order);

            foreach ($order->lines()->with('product')->get() as $line) {
                $this->inventory->receive(
                    $line->product, $order->warehouse, $line->quantity, $line->unit_cost,
                    $order->number(), null, $userId, $order->supplier,
                );
            }

            $order->update(['status' => PurchaseOrderStatus::Received, 'received_at' => now()]);

            return $order;
        });
    }

    public function cancel(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lockOpen($order);
            $order->update(['status' => PurchaseOrderStatus::Cancelled]);

            return $order;
        });
    }

    /** Locks the order, so that pressing "Received" twice cannot book the goods twice. */
    private function lockOpen(PurchaseOrder $order): PurchaseOrder
    {
        $order = PurchaseOrder::lockForUpdate()->findOrFail($order->id);

        if ($order->status !== PurchaseOrderStatus::Open) {
            throw new ConflictException(__('messages.purchase.not_open', ['number' => $order->number()]));
        }

        return $order;
    }
}
