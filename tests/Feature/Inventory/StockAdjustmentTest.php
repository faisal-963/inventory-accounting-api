<?php

namespace Tests\Feature\Inventory;

use App\Models\StockMovement;
use PHPUnit\Framework\Attributes\Test;

/**
 * Stock count corrections.
 *  - Negative quantity: stock is missing or damaged. It is removed at FIFO cost
 *    and posted as Dr Inventory Shrinkage (5200) / Cr Inventory (1300).
 *  - Positive quantity: extra stock was found. It needs a unit cost, opens a new
 *    batch and is posted as Dr Inventory (1300) / Cr Inventory Count Gains (4900).
 */
class StockAdjustmentTest extends InventoryApiTestCase
{
    #[Test]
    public function a_negative_adjustment_removes_stock_at_fifo_cost(): void
    {
        $this->receive(10, '5.00');
        $this->receive(10, '7.00');

        $response = $this->adjust(-12);

        // 10 @ 5.00 + 2 @ 7.00 = 64.00
        $response->assertCreated()
            ->assertJsonPath('data.type', 'adjustment')
            ->assertJsonPath('data.quantity', -12)
            ->assertJsonPath('data.total_cost', '64.00');

        $this->assertSame([[8, '7.00']], $this->openBatches('MAIN'));
    }

    #[Test]
    public function a_negative_adjustment_posts_shrinkage(): void
    {
        $this->receive(10, '5.00');
        $this->receive(10, '7.00');

        $response = $this->adjust(-12);

        $this->assertPosted($response, '5200 Inventory Shrinkage', '1300 Inventory', '64.00');
        $this->assertSame('64.00', $this->ledgerBalance('5200'));
    }

    #[Test]
    public function a_negative_adjustment_cannot_remove_more_than_is_available(): void
    {
        $this->receive(3, '5.00');

        $this->adjust(-4)
            ->assertStatus(422)
            ->assertJsonPath('available', 3);

        $this->assertSame(0, StockMovement::where('type', 'adjustment')->count());
        $this->assertDatabaseCount('journal_entries', 1); // only the receipt
    }

    #[Test]
    public function a_positive_adjustment_requires_a_unit_cost(): void
    {
        $this->adjust(5)
            ->assertStatus(422)
            ->assertJsonValidationErrors('unit_cost');

        $this->assertDatabaseCount('stock_movements', 0);
    }

    #[Test]
    public function a_positive_adjustment_opens_a_batch_and_posts_an_inventory_gain(): void
    {
        $response = $this->adjust(4, '6.10');

        $response->assertCreated()
            ->assertJsonPath('data.quantity', 4)
            ->assertJsonPath('data.total_cost', '24.40');
        $this->assertPosted($response, '1300 Inventory', '4900 Inventory Count Gains', '24.40');

        $this->assertSame([[4, '6.10']], $this->openBatches('MAIN'));
        $this->assertSame('24.40', $this->ledgerBalance('4900'));
    }

    #[Test]
    public function an_adjustment_of_zero_is_rejected(): void
    {
        $this->adjust(0, '5.00')
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity');
    }
}
