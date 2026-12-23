<?php

namespace App\Services\Inventory;

use App\Enums\MovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\BatchAllocation;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Accounting\JournalPoster;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Batch-based inventory with FIFO costing.
 *
 * Every incoming movement opens a batch with its own unit cost. Every outgoing
 * movement consumes the oldest open batches first and records which batches it
 * used (batch_allocations), so the cost of each issue is exact and auditable.
 * Movements that change the value of inventory post a balanced journal entry
 * in the same database transaction: stock and the ledger never drift apart.
 */
class InventoryService
{
    public function __construct(private readonly JournalPoster $journal)
    {
    }

    /** Goods received from a supplier: Dr Inventory / Cr Accounts Payable. */
    public function receive(
        Product $product,
        Warehouse $warehouse,
        int $quantity,
        int $unitCost,
        ?string $reference = null,
        ?DateTimeInterface $occurredAt = null,
        ?int $userId = null,
        ?Supplier $supplier = null,
    ): StockMovement {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($product, $warehouse, $quantity, $unitCost, $reference, $occurredAt, $userId, $supplier) {
            $movement = $this->createMovement(MovementType::Receipt, $product, $warehouse, $quantity, $reference, $occurredAt, $userId, supplier: $supplier);
            $this->openBatch($movement, $warehouse, $quantity, $unitCost, $movement->occurred_at);
            $movement->update(['total_cost' => $quantity * $unitCost]);

            $this->post($movement, "Stock receipt {$product->sku}", 'inventory', 'accounts_payable');

            return $this->fresh($movement);
        });
    }

    /** Goods leaving the business (e.g. sold): Dr Cost of Goods Sold / Cr Inventory at FIFO cost. */
    public function issue(
        Product $product,
        Warehouse $warehouse,
        int $quantity,
        ?string $reference = null,
        ?DateTimeInterface $occurredAt = null,
        ?int $userId = null,
    ): StockMovement {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($product, $warehouse, $quantity, $reference, $occurredAt, $userId) {
            $movement = $this->createMovement(MovementType::Issue, $product, $warehouse, $quantity, $reference, $occurredAt, $userId);
            $allocations = $this->consumeFifo($movement, $product, $warehouse, $quantity, $occurredAt);
            $movement->update(['total_cost' => $this->costOf($allocations)]);

            $this->post($movement, "Stock issue {$product->sku}", 'cost_of_goods_sold', 'inventory');

            return $this->fresh($movement);
        });
    }

    /**
     * Moves stock between warehouses. The consumed batches are re-opened at the
     * destination with the same unit cost and original receipt date, so FIFO
     * order and valuation carry over. Total inventory value does not change,
     * so no journal entry is needed.
     */
    public function transfer(
        Product $product,
        Warehouse $from,
        Warehouse $to,
        int $quantity,
        ?string $reference = null,
        ?DateTimeInterface $occurredAt = null,
        ?int $userId = null,
    ): StockMovement {
        $this->assertPositive($quantity);

        if ($from->is($to)) {
            throw new InvalidArgumentException('Source and destination warehouses must be different.');
        }

        return DB::transaction(function () use ($product, $from, $to, $quantity, $reference, $occurredAt, $userId) {
            $movement = $this->createMovement(MovementType::Transfer, $product, $from, $quantity, $reference, $occurredAt, $userId, $to);
            $allocations = $this->consumeFifo($movement, $product, $from, $quantity, $occurredAt);

            foreach ($allocations as $allocation) {
                $this->openBatch($movement, $to, $allocation->quantity, $allocation->unit_cost, $allocation->batch->received_at);
            }

            $movement->update(['total_cost' => $this->costOf($allocations)]);

            return $this->fresh($movement);
        });
    }

    /**
     * Stock count corrections. A positive delta adds a batch at the given unit
     * cost (Dr Inventory / Cr Inventory Gain); a negative delta removes stock at
     * FIFO cost (Dr Inventory Shrinkage / Cr Inventory).
     */
    public function adjust(
        Product $product,
        Warehouse $warehouse,
        int $delta,
        ?int $unitCost = null,
        ?string $reference = null,
        ?DateTimeInterface $occurredAt = null,
        ?int $userId = null,
    ): StockMovement {
        if ($delta === 0) {
            throw new InvalidArgumentException('Adjustment quantity cannot be zero.');
        }

        if ($delta > 0 && $unitCost === null) {
            throw new InvalidArgumentException('A unit cost is required when adding stock.');
        }

        return DB::transaction(function () use ($product, $warehouse, $delta, $unitCost, $reference, $occurredAt, $userId) {
            $movement = $this->createMovement(MovementType::Adjustment, $product, $warehouse, $delta, $reference, $occurredAt, $userId);

            if ($delta > 0) {
                $this->openBatch($movement, $warehouse, $delta, $unitCost, $movement->occurred_at);
                $movement->update(['total_cost' => $delta * $unitCost]);
                $this->post($movement, "Stock count gain {$product->sku}", 'inventory', 'inventory_gain');
            } else {
                $allocations = $this->consumeFifo($movement, $product, $warehouse, -$delta, $occurredAt);
                $movement->update(['total_cost' => $this->costOf($allocations)]);
                $this->post($movement, "Stock count loss {$product->sku}", 'inventory_shrinkage', 'inventory');
            }

            return $this->fresh($movement);
        });
    }

    /**
     * Takes $quantity from the oldest open batches. Rows are locked for update so
     * two concurrent issues cannot consume the same units (on MySQL/PostgreSQL).
     *
     * A movement with a date of its own can only take what was in the warehouse by the end of that day;
     * otherwise the books would show stock leaving before it arrived. The date of the movement that
     * brought the batch in decides, not received_at: a transferred batch keeps its original receipt date.
     *
     * @return Collection<int, BatchAllocation>
     */
    private function consumeFifo(StockMovement $movement, Product $product, Warehouse $warehouse, int $quantity, ?DateTimeInterface $occurredAt): Collection
    {
        $batches = StockBatch::query()
            ->fifo($product->id, $warehouse->id)
            ->with('movement')
            ->lockForUpdate()
            ->get();

        $onHand = (int) $batches->sum('quantity_remaining');

        if ($occurredAt !== null) {
            $endOfDay = CarbonImmutable::instance($occurredAt)->endOfDay();
            $batches = $batches->filter(fn (StockBatch $batch) => $batch->movement->occurred_at <= $endOfDay);
        }

        $available = (int) $batches->sum('quantity_remaining');

        if ($available < $quantity) {
            // Name the date only when it is the reason: there is enough stock, but it arrived later.
            $date = $onHand >= $quantity ? $occurredAt : null;

            throw new InsufficientStockException($product->sku, $warehouse->code, $quantity, $available, $date);
        }

        $allocations = collect();
        $remaining = $quantity;

        foreach ($batches as $batch) {
            if ($remaining === 0) {
                break;
            }

            $take = min($remaining, $batch->quantity_remaining);
            $batch->decrement('quantity_remaining', $take);

            $allocation = $movement->allocations()->create([
                'stock_batch_id' => $batch->id,
                'quantity' => $take,
                'unit_cost' => $batch->unit_cost,
            ]);
            $allocations->push($allocation->setRelation('batch', $batch));

            $remaining -= $take;
        }

        return $allocations;
    }

    private function openBatch(StockMovement $movement, Warehouse $warehouse, int $quantity, int $unitCost, DateTimeInterface $receivedAt): StockBatch
    {
        return StockBatch::create([
            'product_id' => $movement->product_id,
            'warehouse_id' => $warehouse->id,
            'stock_movement_id' => $movement->id,
            'received_at' => $receivedAt,
            'unit_cost' => $unitCost,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
        ]);
    }

    private function createMovement(
        MovementType $type,
        Product $product,
        Warehouse $warehouse,
        int $quantity,
        ?string $reference,
        ?DateTimeInterface $occurredAt,
        ?int $userId,
        ?Warehouse $to = null,
        ?Supplier $supplier = null,
    ): StockMovement {
        return StockMovement::create([
            'type' => $type,
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'to_warehouse_id' => $to?->id,
            'supplier_id' => $supplier?->id,
            'quantity' => $quantity,
            'total_cost' => 0,
            'reference' => $reference,
            'occurred_at' => $occurredAt ?? now(),
            'user_id' => $userId,
        ]);
    }

    /**
     * Posts a two-line entry for the movement's total cost, using account keys from config/accounting.php.
     * The description is stored, so it stays English whatever language the request was made in;
     * the dashboard translates it when showing it (entryDescription in resources/js/labels.js).
     */
    private function post(StockMovement $movement, string $description, string $debitKey, string $creditKey): void
    {
        if ($movement->total_cost === 0) {
            return; // zero-cost stock (e.g. free samples) has no accounting effect
        }

        $this->journal->post(
            $movement->occurred_at,
            $description,
            [
                ['account' => config("accounting.accounts.{$debitKey}"), 'debit' => $movement->total_cost],
                ['account' => config("accounting.accounts.{$creditKey}"), 'credit' => $movement->total_cost],
            ],
            $movement,
            $movement->user_id,
        );
    }

    /** @param Collection<int, BatchAllocation> $allocations */
    private function costOf(Collection $allocations): int
    {
        return $allocations->sum(fn (BatchAllocation $a) => $a->quantity * $a->unit_cost);
    }

    private function assertPositive(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }
    }

    private function fresh(StockMovement $movement): StockMovement
    {
        return $movement->fresh(['product', 'warehouse', 'toWarehouse', 'supplier', 'allocations.batch', 'createdBatches', 'journalEntry.lines.account']);
    }
}
