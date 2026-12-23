<?php

namespace Tests\Feature\Inventory;

use App\Models\StockMovement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * A movement may be entered late with its real date, but stock can never leave a warehouse
 * on a day before it arrived there: inventory would be negative in the ledger on that day.
 */
class BackdatedMovementTest extends InventoryApiTestCase
{
    /** Every kind of movement that takes stock out. */
    public static function outgoing(): array
    {
        return [
            'issue' => ['issues', ['quantity' => 4]],
            'transfer' => ['transfers', ['quantity' => 4, 'to_warehouse' => 'WS2']],
            'negative adjustment' => ['adjustments', ['quantity' => -4]],
        ];
    }

    #[Test]
    #[DataProvider('outgoing')]
    public function stock_cannot_leave_before_the_day_it_arrived(string $endpoint, array $fields): void
    {
        $this->receive(10, '5.00', extra: ['occurred_at' => '2026-03-20']);

        $this->postJson("/api/stock/{$endpoint}", $fields + ['sku' => self::SKU, 'warehouse' => 'MAIN', 'occurred_at' => '2026-03-19'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('occurred_at')
            ->assertJsonPath('available', 0);

        $this->assertSame(1, StockMovement::count());
        $this->assertSame([[10, '5.00']], $this->openBatches('MAIN'));
    }

    #[Test]
    public function stock_can_leave_on_the_day_it_arrived_whatever_the_hour(): void
    {
        $this->receive(10, '5.00', extra: ['occurred_at' => '2026-03-20 14:00:00']);

        // The form sends a date without a time, which is midnight.
        $this->issue(4, extra: ['occurred_at' => '2026-03-20'])->assertCreated();
    }

    #[Test]
    public function a_backdated_issue_skips_batches_that_arrived_later(): void
    {
        $this->receive(5, '5.00', extra: ['occurred_at' => '2026-03-01']);
        $this->receive(10, '7.00', extra: ['occurred_at' => '2026-03-20']);

        $this->issue(6, extra: ['occurred_at' => '2026-03-10'])
            ->assertStatus(422)
            ->assertJsonPath('available', 5)
            ->assertJsonValidationErrors('occurred_at');

        $this->issue(5, extra: ['occurred_at' => '2026-03-10'])
            ->assertCreated()
            ->assertJsonPath('data.total_cost', '25.00');

        $this->assertSame([[10, '7.00']], $this->openBatches('MAIN'));
    }

    #[Test]
    public function a_transferred_batch_counts_from_the_day_of_the_transfer(): void
    {
        // It keeps its receipt date of 5 January for FIFO, but was not in WS2 before 20 February.
        $this->receive(10, '5.00', extra: ['occurred_at' => '2026-01-05']);
        $this->transfer(4, 'MAIN', 'WS2', ['occurred_at' => '2026-02-20']);

        $this->issue(1, 'WS2', ['occurred_at' => '2026-01-10'])->assertStatus(422)->assertJsonValidationErrors('occurred_at');
        $this->issue(1, 'WS2', ['occurred_at' => '2026-02-20'])->assertCreated();
    }

    #[Test]
    public function when_there_is_not_enough_stock_on_any_date_the_quantity_is_the_problem(): void
    {
        $this->receive(10, '5.00', extra: ['occurred_at' => '2026-03-20']);

        $this->issue(11, extra: ['occurred_at' => '2026-03-19'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity')
            ->assertJsonMissingValidationErrors('occurred_at');
    }

    #[Test]
    public function a_user_ahead_of_utc_can_enter_todays_date(): void
    {
        // 01:00 on 24 March in Damascus is still 23 March in UTC, the time zone of the server.
        $this->travelTo('2026-03-23 22:00:00');

        $this->receive(10, '5.00', extra: ['occurred_at' => '2026-03-24'])->assertCreated();
        $this->issue(4)->assertCreated(); // without a date: now, from whatever is in stock
        $this->receive(10, '5.00', extra: ['occurred_at' => '2026-03-25'])->assertStatus(422)->assertJsonValidationErrors('occurred_at');
    }

    #[Test]
    public function the_reason_is_given_in_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');
        $this->receive(10, '5.00', extra: ['occurred_at' => '2026-03-20']);

        $this->issue(4, extra: ['occurred_at' => '2026-03-19'])
            ->assertJsonPath('message', 'المتاح من PRF-6000-WH في المخزن MAIN بتاريخ 2026-03-19 هو 0، والمطلوب 4. وصلت بقية الكمية بعد هذا التاريخ، فاختر تاريخاً لاحقاً.');
        $this->issue(4, extra: ['occurred_at' => '2999-01-01'])
            ->assertJsonPath('errors.occurred_at.0', 'لا يمكن أن يكون التاريخ في المستقبل.');
    }
}
