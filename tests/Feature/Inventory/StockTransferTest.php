<?php

namespace Tests\Feature\Inventory;

use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Warehouse;
use PHPUnit\Framework\Attributes\Test;

/**
 * Moving stock between warehouses. The consumed batches are re-opened at the
 * destination with the same unit cost and the same original received_at, so
 * valuation and FIFO order carry over. Total inventory value does not change,
 * so a transfer posts no journal entry.
 */
class StockTransferTest extends InventoryApiTestCase
{
    #[Test]
    public function a_transfer_moves_stock_at_its_original_unit_cost(): void
    {
        $this->receive(10, '5.00', 'MAIN');
        $this->receive(10, '7.00', 'MAIN');

        $response = $this->transfer(12, 'MAIN', 'WS2');

        // FIFO at the source: 10 @ 5.00 + 2 @ 7.00.
        $response->assertCreated()
            ->assertJsonPath('data.type', 'transfer')
            ->assertJsonPath('data.warehouse', 'MAIN')
            ->assertJsonPath('data.to_warehouse', 'WS2')
            ->assertJsonPath('data.total_cost', '64.00');

        $this->assertSame([[8, '7.00']], $this->openBatches('MAIN'));
        $this->assertSame([[10, '5.00'], [2, '7.00']], $this->openBatches('WS2'));
    }

    #[Test]
    public function transferred_batches_keep_their_original_received_at(): void
    {
        $this->receive(10, '5.00', 'MAIN', ['occurred_at' => '2026-01-05 08:00:00']);

        $this->transfer(4, 'MAIN', 'WS2', ['occurred_at' => '2026-02-20 15:00:00']);

        $original = StockBatch::where('warehouse_id', $this->warehouseId('MAIN'))->sole();
        $moved = StockBatch::where('warehouse_id', $this->warehouseId('WS2'))->sole();

        $this->assertSame('2026-01-05 08:00:00', $moved->received_at->toDateTimeString());
        $this->assertTrue($moved->received_at->equalTo($original->received_at));
        $this->assertSame(500, $moved->unit_cost); // 5.00 in cents
    }

    #[Test]
    public function a_transfer_posts_no_journal_entry_and_keeps_total_value(): void
    {
        $this->receive(10, '5.00', 'MAIN');

        $this->transfer(4, 'MAIN', 'WS2')
            ->assertCreated()
            ->assertJsonPath('data.journal_entry', null);

        $this->assertDatabaseCount('journal_entries', 1); // only the receipt
        $this->assertSame('50.00', $this->inventoryValuationTotal());
        $this->assertSame('50.00', $this->ledgerBalance('1300'));
    }

    #[Test]
    public function a_later_issue_at_the_destination_uses_the_transferred_cost(): void
    {
        $this->receive(10, '5.00', 'MAIN');
        $this->transfer(4, 'MAIN', 'WS2');

        $response = $this->issue(3, 'WS2');

        $response->assertCreated()
            ->assertJsonPath('data.consumed_batches.0.unit_cost', '5.00')
            ->assertJsonPath('data.total_cost', '15.00');
        $this->assertPosted($response, '5100 Cost of Goods Sold', '1300 Inventory', '15.00');
    }

    #[Test]
    public function older_transferred_stock_is_consumed_before_newer_stock_at_the_destination(): void
    {
        // Bought at MAIN in January, bought at WS2 in February, moved MAIN -> WS2 in March.
        $this->receive(10, '5.00', 'MAIN', ['occurred_at' => '2026-01-10 09:00:00']);
        $this->receive(10, '9.00', 'WS2', ['occurred_at' => '2026-02-10 09:00:00']);
        $this->transfer(4, 'MAIN', 'WS2', ['occurred_at' => '2026-03-10 09:00:00']);

        // The transferred units keep their January date, so FIFO takes them first.
        $this->issue(6, 'WS2')
            ->assertJsonPath('data.consumed_batches.0.quantity', 4)
            ->assertJsonPath('data.consumed_batches.0.unit_cost', '5.00')
            ->assertJsonPath('data.consumed_batches.1.quantity', 2)
            ->assertJsonPath('data.consumed_batches.1.unit_cost', '9.00')
            ->assertJsonPath('data.total_cost', '38.00');
    }

    #[Test]
    public function a_transfer_to_the_same_warehouse_is_rejected(): void
    {
        $this->receive(10, '5.00', 'MAIN');

        $this->transfer(4, 'MAIN', 'MAIN')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to_warehouse');

        $this->assertSame(0, StockMovement::where('type', 'transfer')->count());
        $this->assertSame([[10, '5.00']], $this->openBatches('MAIN'));
    }

    #[Test]
    public function transferring_more_than_is_available_changes_nothing(): void
    {
        $this->receive(10, '5.00', 'MAIN');

        $this->transfer(11, 'MAIN', 'WS2')
            ->assertStatus(422)
            ->assertJsonPath('available', 10);

        $this->assertSame([[10, '5.00']], $this->openBatches('MAIN'));
        $this->assertSame([], $this->openBatches('WS2'));
        $this->assertSame(0, StockMovement::where('type', 'transfer')->count());
    }

    private function warehouseId(string $code): int
    {
        return Warehouse::where('code', $code)->value('id');
    }
}
