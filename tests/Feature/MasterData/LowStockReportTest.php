<?php

namespace Tests\Feature\MasterData;

use App\Models\Product;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

/** GET /reports/low-stock: active products at or below their reorder level. */
class LowStockReportTest extends InventoryApiTestCase
{
    #[Test]
    public function it_lists_active_products_at_or_below_their_reorder_level_lowest_stock_first(): void
    {
        Product::where('sku', self::SKU)->update(['reorder_level' => 5]);
        Product::factory()->create(['sku' => 'EMPTY', 'name' => 'Corner joint', 'unit' => 'pcs', 'reorder_level' => 2]);
        Product::factory()->create(['sku' => 'INACTIVE', 'reorder_level' => 2, 'is_active' => false]);
        Product::factory()->create(['sku' => 'NO-ALERT', 'reorder_level' => 0]);
        Product::factory()->create(['sku' => 'ENOUGH', 'reorder_level' => 2]);
        $this->receive(3, '5.00');
        $this->receive(2, '5.00', 'WS2');
        $this->receiveProduct('ENOUGH', 3);

        $this->getJson('/api/reports/low-stock')->assertOk()->assertExactJson(['data' => [
            ['sku' => 'EMPTY', 'name' => 'Corner joint', 'unit' => 'pcs', 'quantity_on_hand' => 0, 'reorder_level' => 2],
            ['sku' => self::SKU, 'name' => 'Window frame profile 6m, white', 'unit' => 'bar', 'quantity_on_hand' => 5, 'reorder_level' => 5],
        ]]);
    }

    #[Test]
    public function a_product_leaves_the_report_when_restocked_and_returns_when_issued(): void
    {
        Product::where('sku', self::SKU)->update(['reorder_level' => 5]);
        $skus = fn () => $this->getJson('/api/reports/low-stock')->assertOk()->json('data.*.sku');

        $this->assertSame([self::SKU], $skus());

        $this->receive(6, '5.00');
        $this->assertSame([], $skus());

        $this->issue(1);
        $this->assertSame([self::SKU], $skus());
    }

    private function receiveProduct(string $sku, int $quantity): void
    {
        $this->postJson('/api/stock/receipts', ['sku' => $sku, 'warehouse' => 'MAIN', 'quantity' => $quantity, 'unit_cost' => '1.00'])
            ->assertCreated();
    }
}
