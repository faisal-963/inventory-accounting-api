<?php

namespace Tests\Feature\Inventory;

use PHPUnit\Framework\Attributes\Test;

/** The card of a product: each movement with the quantity left after it, newest first. */
class StockCardTest extends InventoryApiTestCase
{
    #[Test]
    public function it_shows_the_balance_after_every_movement(): void
    {
        $this->receive(10, '5.00');
        $this->issue(4);
        $this->transfer(3, 'MAIN', 'WS2');
        $this->adjust(-1);

        // For the whole company the transfer changes nothing.
        $this->assertSame([[-1, 5], [0, 6], [-4, 6], [10, 10]], $this->card());
        $this->assertSame([[-1, 2], [-3, 3], [-4, 6], [10, 10]], $this->card('MAIN'));
        $this->assertSame([[3, 3]], $this->card('WS2'));
    }

    #[Test]
    public function movements_are_ordered_by_their_date_and_not_by_when_they_were_typed_in(): void
    {
        $this->receive(5, '5.00', extra: ['occurred_at' => now()->subDays(2)->toDateString()]);
        $this->receive(7, '5.00', extra: ['occurred_at' => now()->subDays(9)->toDateString()]);

        $this->assertSame([[5, 12], [7, 7]], $this->card());
    }

    #[Test]
    public function an_unknown_warehouse_is_not_found(): void
    {
        $this->getJson('/api/products/'.self::SKU.'/card?warehouse=NOPE')->assertNotFound();
    }

    /** @return list<array{int, int}> [change, balance] pairs */
    private function card(string $warehouse = ''): array
    {
        return array_map(
            fn (array $line) => [$line['change'], $line['balance']],
            $this->getJson('/api/products/'.self::SKU."/card?warehouse={$warehouse}")->assertOk()->json('data'),
        );
    }
}
