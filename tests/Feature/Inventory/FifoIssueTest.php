<?php

namespace Tests\Feature\Inventory;

use App\Models\BatchAllocation;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\StockBatch;
use App\Models\StockMovement;
use PHPUnit\Framework\Attributes\Test;

/**
 * Issuing stock (e.g. a sale): the oldest batches are consumed first (FIFO),
 * the cost is the exact cost of the units taken, and the issue posts
 * Dr Cost of Goods Sold (5100) / Cr Inventory (1300).
 */
class FifoIssueTest extends InventoryApiTestCase
{
    #[Test]
    public function an_issue_consumes_the_oldest_batches_first(): void
    {
        $this->receive(10, '5.00');
        $this->receive(10, '7.00');

        $response = $this->issue(15);

        // 10 units from the first batch at 5.00 + 5 units from the second at 7.00 = 50 + 35 = 85.
        $response->assertCreated()
            ->assertJsonPath('data.type', 'issue')
            ->assertJsonPath('data.quantity', 15)
            ->assertJsonPath('data.total_cost', '85.00')
            ->assertJsonCount(2, 'data.consumed_batches')
            ->assertJsonPath('data.consumed_batches.0.quantity', 10)
            ->assertJsonPath('data.consumed_batches.0.unit_cost', '5.00')
            ->assertJsonPath('data.consumed_batches.0.cost', '50.00')
            ->assertJsonPath('data.consumed_batches.1.quantity', 5)
            ->assertJsonPath('data.consumed_batches.1.unit_cost', '7.00')
            ->assertJsonPath('data.consumed_batches.1.cost', '35.00');
    }

    #[Test]
    public function an_issue_posts_cost_of_goods_sold_at_fifo_cost(): void
    {
        $this->receive(10, '5.00');
        $this->receive(10, '7.00');

        $response = $this->issue(15);

        $this->assertPosted($response, '5100 Cost of Goods Sold', '1300 Inventory', '85.00');
        $this->assertSame('85.00', $this->ledgerBalance('5100'));
        $this->assertSame('35.00', $this->ledgerBalance('1300')); // 120.00 received - 85.00 issued
    }

    #[Test]
    public function only_the_unconsumed_part_of_the_newer_batch_remains(): void
    {
        $this->receive(10, '5.00');
        $this->receive(10, '7.00');

        $this->issue(15);

        // The 5.00 batch is fully used; 5 units remain from the 7.00 batch.
        $this->assertSame([[5, '7.00']], $this->openBatches('MAIN'));
        $this->assertSame('35.00', $this->inventoryValuationTotal());
    }

    #[Test]
    public function fifo_order_follows_the_receipt_date_not_the_order_the_receipts_were_entered(): void
    {
        // The 7.00 receipt is entered first but dated later than the 5.00 receipt.
        $this->receive(10, '7.00', extra: ['occurred_at' => '2026-03-10 09:00:00']);
        $this->receive(10, '5.00', extra: ['occurred_at' => '2026-03-01 09:00:00']);

        $this->issue(12)
            ->assertJsonPath('data.consumed_batches.0.unit_cost', '5.00')
            ->assertJsonPath('data.consumed_batches.0.quantity', 10)
            ->assertJsonPath('data.consumed_batches.1.unit_cost', '7.00')
            ->assertJsonPath('data.consumed_batches.1.quantity', 2)
            ->assertJsonPath('data.total_cost', '64.00');
    }

    #[Test]
    public function issuing_more_than_is_available_is_rejected_with_the_available_quantity(): void
    {
        $this->receive(10, '5.00');
        $this->receive(10, '7.00');

        $this->issue(21)
            ->assertStatus(422)
            ->assertJsonPath('available', 20)
            ->assertJsonValidationErrors('quantity');
    }

    #[Test]
    public function a_rejected_issue_changes_nothing(): void
    {
        $this->receive(10, '5.00');
        $this->receive(10, '7.00');

        $before = $this->databaseSnapshot();

        $this->issue(21)->assertStatus(422);

        // The movement row is inserted before FIFO finds the shortage, so this
        // proves the whole database transaction was rolled back.
        $this->assertSame($before, $this->databaseSnapshot());
        $this->assertSame(0, StockMovement::where('type', 'issue')->count());
        $this->assertSame([[10, '5.00'], [10, '7.00']], $this->openBatches('MAIN'));
    }

    #[Test]
    public function stock_in_another_warehouse_does_not_count_as_available(): void
    {
        $this->receive(10, '5.00', 'WS2');

        $this->issue(1, 'MAIN')
            ->assertStatus(422)
            ->assertJsonPath('available', 0);
    }

    /** Row counts and remaining batch quantities: everything an issue could change. */
    private function databaseSnapshot(): array
    {
        return [
            'movements' => StockMovement::count(),
            'allocations' => BatchAllocation::count(),
            'journal_entries' => JournalEntry::count(),
            'journal_lines' => JournalLine::count(),
            'batch_remaining' => StockBatch::orderBy('id')->pluck('quantity_remaining', 'id')->all(),
        ];
    }
}
