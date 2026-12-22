<?php

namespace Tests\Feature\MasterData;

use App\Models\Product;
use App\Models\Warehouse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

/** Deactivated products and warehouses take no new stock, but what is left can still leave. */
class InactiveRecordsTest extends InventoryApiTestCase
{
    private function deactivateProduct(): void
    {
        Product::where('sku', self::SKU)->update(['is_active' => false]);
    }

    private function deactivateWarehouse(string $code): void
    {
        Warehouse::where('code', $code)->update(['is_active' => false]);
    }

    #[Test]
    public function an_inactive_product_cannot_be_received(): void
    {
        $this->deactivateProduct();

        $this->receive(10, '5.00')->assertStatus(422)->assertOnlyJsonValidationErrors('sku');

        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('stock_batches', 0);
    }

    #[Test]
    public function an_inactive_warehouse_cannot_receive_goods(): void
    {
        $this->deactivateWarehouse('MAIN');

        $this->receive(10, '5.00')->assertStatus(422)->assertOnlyJsonValidationErrors('warehouse');
        $this->receive(10, '5.00', 'WS2')->assertCreated();
    }

    #[Test]
    public function stock_cannot_be_transferred_into_an_inactive_warehouse(): void
    {
        $this->receive(10, '5.00');
        $this->deactivateWarehouse('WS2');

        $this->transfer(4, 'MAIN', 'WS2')->assertStatus(422)->assertOnlyJsonValidationErrors('to_warehouse');

        $this->assertSame([[10, '5.00']], $this->openBatches('MAIN'));
        $this->assertSame([], $this->openBatches('WS2'));
    }

    #[Test]
    public function an_inactive_warehouse_can_be_emptied(): void
    {
        $this->receive(10, '5.00');
        $this->deactivateWarehouse('MAIN');

        $this->transfer(6, 'MAIN', 'WS2')->assertCreated();
        $this->issue(4)->assertCreated();

        $this->assertSame([], $this->openBatches('MAIN'));
    }

    #[Test]
    public function remaining_stock_of_an_inactive_product_can_be_issued(): void
    {
        $this->receive(10, '5.00');
        $this->deactivateProduct();

        $this->issue(10)->assertCreated()->assertJsonPath('data.total_cost', '50.00');

        $this->assertSame([], $this->openBatches('MAIN'));
    }

    #[Test]
    public function a_reactivated_product_can_be_received_again(): void
    {
        $this->deactivateProduct();

        $this->putJson('/api/products/'.self::SKU, ['sku' => self::SKU, 'name' => 'Profile', 'is_active' => true])->assertOk();

        $this->receive(10, '5.00')->assertCreated();
    }
}
