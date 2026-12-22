<?php

namespace Tests\Feature\Inventory;

use App\Models\JournalEntry;
use App\Models\StockBatch;
use PHPUnit\Framework\Attributes\Test;

/**
 * Receiving goods from a supplier: opens a new FIFO batch at the purchase cost
 * and posts Dr Inventory (1300) / Cr Accounts Payable (2100).
 */
class StockReceiptTest extends InventoryApiTestCase
{
    #[Test]
    public function a_receipt_opens_a_batch_at_the_purchase_cost(): void
    {
        $response = $this->receive(10, '5.00', extra: ['reference' => 'PO-1001']);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'receipt')
            ->assertJsonPath('data.sku', self::SKU)
            ->assertJsonPath('data.warehouse', 'MAIN')
            ->assertJsonPath('data.quantity', 10)
            ->assertJsonPath('data.total_cost', '50.00')
            ->assertJsonPath('data.reference', 'PO-1001')
            ->assertJsonPath('data.created_batches.0.quantity_received', 10)
            ->assertJsonPath('data.created_batches.0.quantity_remaining', 10)
            ->assertJsonPath('data.created_batches.0.unit_cost', '5.00');

        // Stored in minor units (cents) in the database.
        $this->assertDatabaseHas('stock_batches', ['unit_cost' => 500, 'quantity_remaining' => 10]);
        $this->assertSame([[10, '5.00']], $this->openBatches('MAIN'));
    }

    #[Test]
    public function a_receipt_posts_debit_inventory_and_credit_accounts_payable(): void
    {
        $response = $this->receive(10, '5.00');

        $this->assertPosted($response, '1300 Inventory', '2100 Accounts Payable', '50.00');

        $this->assertSame('50.00', $this->ledgerBalance('1300'));
        $this->assertSame('50.00', $this->ledgerBalance('2100'));
    }

    #[Test]
    public function the_journal_entry_points_back_to_the_movement_that_created_it(): void
    {
        $movementId = $this->receive(10, '5.00')->json('data.id');

        $entry = JournalEntry::sole();

        $this->assertSame($movementId, $entry->source_id);
        $this->assertSame('Stock receipt '.self::SKU, $entry->description);
    }

    #[Test]
    public function each_receipt_opens_its_own_batch_even_at_the_same_cost(): void
    {
        $this->receive(10, '5.00');
        $this->receive(4, '5.00');

        $this->assertSame([[10, '5.00'], [4, '5.00']], $this->openBatches('MAIN'));
        $this->assertSame(2, StockBatch::count());
    }

    #[Test]
    public function a_zero_cost_receipt_adds_stock_but_posts_no_journal_entry(): void
    {
        // e.g. free samples from a supplier: quantity changes, value does not.
        $response = $this->receive(3, '0');

        $response->assertCreated()
            ->assertJsonPath('data.total_cost', '0.00')
            ->assertJsonPath('data.journal_entry', null);

        $this->assertSame([[3, '0.00']], $this->openBatches('MAIN'));
        $this->assertDatabaseCount('journal_entries', 0);
    }
}
