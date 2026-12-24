<?php

namespace Tests\Feature\Purchasing;

use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

class PurchaseOrderTest extends InventoryApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Supplier::create(['code' => 'SUP-001', 'name' => 'Northline Profiles']);
    }

    private function order(array $changes = []): TestResponse
    {
        return $this->postJson('/api/purchase-orders', $changes + [
            'supplier' => 'SUP-001',
            'warehouse' => 'MAIN',
            'lines' => [['sku' => self::SKU, 'quantity' => 10, 'unit_cost' => '12.50']],
        ]);
    }

    #[Test]
    public function an_order_does_not_touch_the_stock_until_it_is_received(): void
    {
        $order = $this->order()->assertCreated()
            ->assertJsonPath('data.number', fn (string $number) => (bool) preg_match('/^PO-\d{4}$/', $number))
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.total', '125.00')->json('data');

        $this->assertSame([], $this->openBatches());

        $this->postJson("/api/purchase-orders/{$order['id']}/receive")->assertOk()->assertJsonPath('data.status', 'received');

        $this->assertSame([[10, '12.50']], $this->openBatches());
        $this->assertSame('125.00', $this->ledgerBalance('1300'));
        $this->assertDatabaseHas('stock_movements', ['reference' => $order['number'], 'supplier_id' => Supplier::value('id')]);
    }

    #[Test]
    public function an_order_is_received_only_once_and_not_after_it_was_cancelled(): void
    {
        $received = $this->order()->json('data.id');
        $this->postJson("/api/purchase-orders/{$received}/receive")->assertOk();
        $this->postJson("/api/purchase-orders/{$received}/receive")->assertConflict();
        $this->postJson("/api/purchase-orders/{$received}/cancel")->assertConflict();

        $cancelled = $this->order()->json('data.id');
        $this->postJson("/api/purchase-orders/{$cancelled}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/purchase-orders/{$cancelled}/receive")->assertConflict();

        $this->assertSame(1, StockMovement::count());
    }

    #[Test]
    public function the_list_can_be_limited_to_one_status(): void
    {
        $this->postJson('/api/purchase-orders/'.$this->order()->json('data.id').'/cancel');
        $open = $this->order()->json('data.number');

        $this->getJson('/api/purchase-orders')->assertJsonCount(2, 'data');
        $this->getJson('/api/purchase-orders?status=open')->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', $open);
    }

    #[Test]
    public function it_needs_products_and_does_not_accept_one_twice(): void
    {
        $line = ['sku' => self::SKU, 'quantity' => 1, 'unit_cost' => '1.00'];

        $this->order(['lines' => []])->assertJsonValidationErrors('lines');
        $this->order(['lines' => [$line, $line]])->assertJsonValidationErrors('lines.0.sku');
        $this->order(['lines' => [['quantity' => 0] + $line]])->assertJsonValidationErrors('lines.0.quantity');
        $this->assertSame(0, PurchaseOrder::count());
    }

    #[Test]
    public function the_storekeeper_receives_the_goods_but_does_not_order_or_cancel(): void
    {
        $id = $this->order()->json('data.id');
        Sanctum::actingAs(User::factory()->withRole('storekeeper')->create());

        $this->order()->assertForbidden();
        $this->postJson("/api/purchase-orders/{$id}/cancel")->assertForbidden();
        $this->postJson("/api/purchase-orders/{$id}/receive")->assertOk();
    }

    #[Test]
    public function a_supplier_with_orders_cannot_be_deleted(): void
    {
        $this->order();
        $this->deleteJson('/api/suppliers/'.Supplier::value('id'))->assertConflict();
    }
}
