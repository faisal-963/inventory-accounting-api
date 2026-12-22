<?php

namespace Tests\Feature\Inventory;

use PHPUnit\Framework\Attributes\Test;

/**
 * The key invariant of the system: the stock sub-ledger (open FIFO batches)
 * and the general ledger (account 1300 Inventory) always agree, and the trial
 * balance always balances. Every movement updates both in one transaction.
 */
class LedgerReconciliationTest extends InventoryApiTestCase
{
    #[Test]
    public function inventory_account_equals_valuation_after_a_mixed_sequence_of_movements(): void
    {
        // Dates are explicit so the FIFO order, and therefore every cost below, is deterministic.
        $this->receive(10, '5.00', 'MAIN', ['occurred_at' => '2026-01-05']);   // +50.00          MAIN: 10@5
        $this->receive(10, '7.00', 'MAIN', ['occurred_at' => '2026-01-10']);   // +70.00          MAIN: 10@5, 10@7
        $this->issue(15, 'MAIN', ['occurred_at' => '2026-01-15']);             // -85.00 (COGS)   MAIN: 5@7
        $this->receive(20, '3.25', 'WS2', ['occurred_at' => '2026-01-20']);    // +65.00          WS2: 20@3.25
        $this->transfer(3, 'MAIN', 'WS2', ['occurred_at' => '2026-01-25']);    //   0.00          MAIN: 2@7 | WS2: 3@7 (dated Jan 10), 20@3.25
        $this->adjust(-2, null, 'WS2', ['occurred_at' => '2026-01-28']);       // -14.00 (shrink) WS2: 1@7, 20@3.25
        $this->adjust(4, '6.10', 'MAIN', ['occurred_at' => '2026-01-29']);     // +24.40 (gain)   MAIN: 2@7, 4@6.10
        $this->issue(5, 'WS2', ['occurred_at' => '2026-01-30'])                // -20.00 (COGS)   WS2: 16@3.25
            ->assertJsonPath('data.total_cost', '20.00');                     //   = 1@7 + 4@3.25

        // Stock side: MAIN 2@7.00 + 4@6.10 = 38.40, WS2 16@3.25 = 52.00
        $this->assertSame([[2, '7.00'], [4, '6.10']], $this->openBatches('MAIN'));
        $this->assertSame([[16, '3.25']], $this->openBatches('WS2'));
        $this->assertSame('90.40', $this->inventoryValuationTotal());

        // Ledger side: the Inventory account holds exactly the same value.
        $this->assertSame($this->inventoryValuationTotal(), $this->ledgerBalance('1300'));

        // The other side of each posting landed on the right accounts.
        $this->assertSame('185.00', $this->ledgerBalance('2100')); // 50 + 70 + 65 purchased
        $this->assertSame('105.00', $this->ledgerBalance('5100')); // 85 + 20 sold
        $this->assertSame('14.00', $this->ledgerBalance('5200'));
        $this->assertSame('24.40', $this->ledgerBalance('4900'));
    }

    #[Test]
    public function the_trial_balance_is_balanced_after_a_mixed_sequence_of_movements(): void
    {
        $this->receive(10, '5.00', 'MAIN');
        $this->receive(10, '7.00', 'MAIN');
        $this->issue(15, 'MAIN');
        $this->transfer(5, 'MAIN', 'WS2');
        $this->adjust(-1, null, 'WS2');
        $this->adjust(2, '8.15', 'WS2');

        $this->getJson('/api/reports/trial-balance')
            ->assertOk()
            ->assertJsonPath('balanced', true)
            ->assertJsonPath('total_debit', '228.30')  // 120.00 + 85.00 + 7.00 + 16.30
            ->assertJsonPath('total_credit', '228.30');

        $this->assertSame($this->inventoryValuationTotal(), $this->ledgerBalance('1300'));
    }

    #[Test]
    public function a_rejected_movement_does_not_break_the_reconciliation(): void
    {
        $this->receive(10, '5.00');
        $this->issue(50)->assertStatus(422); // more than available: rolled back

        $this->assertSame('50.00', $this->inventoryValuationTotal());
        $this->assertSame('50.00', $this->ledgerBalance('1300'));
    }
}
