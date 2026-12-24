<?php

namespace App\Services\Reports;

use App\Enums\MovementType;
use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What to buy, how much and from whom, worked out from how fast each product goes out.
 *
 * Example: 90 issued in the last 90 days is 1 a day. With 10 in stock it runs out in 10 days,
 * which is sooner than SOON_DAYS, so the report suggests buying enough for COVER_DAYS.
 */
class BuyingNeeds
{
    private const LOOK_BACK_DAYS = 90; // how fast a product goes out is measured over this time
    private const SOON_DAYS = 14;      // running out within this time means: buy now
    private const COVER_DAYS = 45;     // a new order should last this long

    /** @return list<array> products to buy, the most urgent first */
    public function list(?string $supplierCode = null): array
    {
        $issued = $this->issuedByProduct();
        $onOrder = $this->onOrderByProduct();
        $lastReceipts = $this->lastReceiptByProduct();

        return Product::query()->withStock()->where('is_active', true)->get()
            ->map(function (Product $product) use ($issued, $onOrder, $lastReceipts) {
                $perDay = ($issued[$product->id] ?? 0) / self::LOOK_BACK_DAYS;
                $onHand = (int) $product->quantity_on_hand;
                $coming = (int) ($onOrder[$product->id] ?? 0);
                $receipt = $lastReceipts[$product->id] ?? null;

                return [
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'unit' => $product->unit,
                    'on_hand' => $onHand,
                    'on_order' => $coming,
                    'reorder_level' => $product->reorder_level,
                    'per_week' => round($perDay * 7, 1),
                    'days_left' => $perDay > 0 ? (int) floor($onHand / $perDay) : null, // null: it does not go out at all
                    'suggested' => $this->suggest($onHand + $coming, $perDay, $product->reorder_level),
                    'supplier' => $receipt?->supplier?->only(['code', 'name']),
                    'unit_cost' => $receipt ? Money::format(intdiv($receipt->total_cost, $receipt->quantity)) : null,
                ];
            })
            ->filter(fn (array $row) => $row['suggested'] > 0)
            ->filter(fn (array $row) => $supplierCode === null || ($row['supplier']['code'] ?? null) === $supplierCode)
            ->sortBy(fn (array $row) => $row['days_left'] ?? PHP_INT_MAX)
            ->values()->all();
    }

    /** @param  int  $available  in stock and already ordered */
    private function suggest(int $available, float $perDay, int $reorderLevel): int
    {
        $enough = $available > $reorderLevel && $available > $perDay * self::SOON_DAYS;

        return $enough ? 0 : max(0, (int) ceil($perDay * self::COVER_DAYS) + $reorderLevel - $available);
    }

    /** @return Collection<int, int> product id => units issued */
    private function issuedByProduct(): Collection
    {
        return StockMovement::where('type', MovementType::Issue)
            ->where('occurred_at', '>=', now()->subDays(self::LOOK_BACK_DAYS))
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as total')
            ->pluck('total', 'product_id');
    }

    /** @return Collection<int, int> product id => units in open purchase orders */
    private function onOrderByProduct(): Collection
    {
        return DB::table('purchase_order_lines as l')
            ->join('purchase_orders as o', 'o.id', '=', 'l.purchase_order_id')
            ->where('o.status', PurchaseOrderStatus::Open)
            ->groupBy('l.product_id')
            ->selectRaw('l.product_id, SUM(l.quantity) as total')
            ->pluck('total', 'product_id');
    }

    /** @return Collection<int, StockMovement> product id => its latest receipt, for the supplier and the price */
    private function lastReceiptByProduct(): Collection
    {
        $latest = StockMovement::where('type', MovementType::Receipt)->groupBy('product_id')->selectRaw('MAX(id)');

        return StockMovement::with('supplier')->whereIn('id', $latest)->get()->keyBy('product_id');
    }
}
