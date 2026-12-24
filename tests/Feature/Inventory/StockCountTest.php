<?php

namespace Tests\Feature\Inventory;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;

/** Counting a whole warehouse: the sheet says what is expected, saving books the differences. */
class StockCountTest extends InventoryApiTestCase
{
    #[Test]
    public function the_sheet_lists_the_expected_quantity_of_that_warehouse_and_the_last_cost(): void
    {
        $this->receive(10, '5.00');
        $this->receive(4, '7.00', 'WS2');
        Product::factory()->create(['sku' => 'NEW-1']);
        Product::factory()->create(['sku' => 'OLD-1', 'is_active' => false]);

        $this->getJson('/api/stock/count?warehouse=MAIN')->assertOk()
            ->assertJsonCount(2, 'data') // an inactive product without stock is not worth counting
            ->assertJsonPath('data.0.sku', 'NEW-1')
            ->assertJsonPath('data.0.expected', 0)
            ->assertJsonPath('data.0.unit_cost', null)
            ->assertJsonPath('data.1.expected', 10)
            ->assertJsonPath('data.1.unit_cost', '7.00');
    }

    #[Test]
    public function only_the_differences_are_booked(): void
    {
        $this->receive(10, '5.00');
        Product::factory()->create(['sku' => 'NEW-1']);
        Product::factory()->create(['sku' => 'SAME-1']);

        $this->saveCount([
            ['sku' => self::SKU, 'expected' => 10, 'counted' => 8],
            ['sku' => 'NEW-1', 'expected' => 0, 'counted' => 3, 'unit_cost' => '2.00'],
            ['sku' => 'SAME-1', 'expected' => 0, 'counted' => 0],
        ])->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.quantity', -2)
            ->assertJsonPath('data.0.reference', 'COUNT-1')
            ->assertJsonPath('data.1.quantity', 3);

        $this->assertSame('10.00', $this->ledgerBalance('5200'));
        $this->assertSame('6.00', $this->ledgerBalance('4900'));
        $this->assertSame($this->ledgerBalance('1300'), $this->inventoryValuationTotal());
    }

    #[Test]
    public function found_stock_needs_a_cost(): void
    {
        $this->saveCount([['sku' => self::SKU, 'expected' => 0, 'counted' => 3]])
            ->assertStatus(422)->assertJsonValidationErrors('lines.0');
    }

    #[Test]
    public function a_count_is_refused_as_a_whole_when_stock_moved_in_the_meantime(): void
    {
        $this->receive(10, '5.00');
        Product::factory()->create(['sku' => 'AAA-1']);

        $this->saveCount([
            ['sku' => 'AAA-1', 'expected' => 0, 'counted' => 1, 'unit_cost' => '1.00'],
            ['sku' => self::SKU, 'expected' => 12, 'counted' => 12],
        ])->assertConflict();

        $this->assertSame(0, StockMovement::where('type', 'adjustment')->count());
    }

    #[Test]
    public function the_same_product_twice_or_a_negative_count_is_refused(): void
    {
        $line = ['sku' => self::SKU, 'expected' => 0, 'counted' => 0];

        $this->saveCount([$line, $line])->assertJsonValidationErrors('lines.0.sku');
        $this->saveCount([['counted' => -1] + $line])->assertJsonValidationErrors('lines.0.counted');
    }

    #[Test]
    public function only_roles_that_may_adjust_can_count(): void
    {
        Sanctum::actingAs(User::factory()->withRole('storekeeper')->create());

        $this->getJson('/api/stock/count?warehouse=MAIN')->assertForbidden();
        $this->saveCount([['sku' => self::SKU, 'expected' => 0, 'counted' => 0]])->assertForbidden();
    }

    private function saveCount(array $lines): TestResponse
    {
        return $this->postJson('/api/stock/count', ['warehouse' => 'MAIN', 'reference' => 'COUNT-1', 'lines' => $lines]);
    }
}
