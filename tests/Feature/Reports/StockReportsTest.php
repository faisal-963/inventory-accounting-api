<?php

namespace Tests\Feature\Reports;

use App\Models\Product;
use App\Models\Supplier;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Inventory\InventoryApiTestCase;

class StockReportsTest extends InventoryApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 12:00:00');
        Supplier::create(['code' => 'SUP-001', 'name' => 'Northline Profiles']);
    }

    private function movement(string $kind, string $sku, int $quantity, string $day, array $extra = []): void
    {
        $this->postJson("/api/stock/{$kind}", ['sku' => $sku, 'warehouse' => 'MAIN', 'quantity' => $quantity, 'occurred_at' => $day] + $extra)->assertCreated();
    }

    #[Test]
    public function buying_needs_follow_how_fast_a_product_goes_out(): void
    {
        Product::where('sku', self::SKU)->update(['reorder_level' => 5]);
        $this->movement('receipts', self::SKU, 100, '2026-11-01', ['unit_cost' => '12.50', 'supplier' => 'SUP-001']);
        $this->movement('issues', self::SKU, 90, '2026-12-01'); // 90 in 90 days: one a day, so 10 left last 10 days

        $this->getJson('/api/reports/buying-needs')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.days_left', 10)
            ->assertJsonPath('data.0.per_week', 7)
            ->assertJsonPath('data.0.suggested', 40) // 45 days + reorder level 5 - 10 in stock
            ->assertJsonPath('data.0.supplier.code', 'SUP-001')
            ->assertJsonPath('data.0.unit_cost', '12.50');

        $this->getJson('/api/reports/buying-needs?supplier=SUP-999')->assertJsonCount(0, 'data');
    }

    #[Test]
    public function what_is_already_ordered_is_not_suggested_again(): void
    {
        $this->movement('receipts', self::SKU, 100, '2026-11-01', ['unit_cost' => '12.50', 'supplier' => 'SUP-001']);
        $this->movement('issues', self::SKU, 90, '2026-12-01');
        $this->postJson('/api/purchase-orders', ['supplier' => 'SUP-001', 'warehouse' => 'MAIN', 'lines' => [['sku' => self::SKU, 'quantity' => 35, 'unit_cost' => '12.50']]])->assertCreated();

        $this->getJson('/api/reports/buying-needs')->assertJsonCount(0, 'data');
    }

    #[Test]
    public function abc_puts_the_products_with_most_of_the_turnover_in_class_a(): void
    {
        foreach (['BIG' => '80.00', 'MIDDLE' => '15.00', 'SMALL' => '5.00', 'UNSOLD' => '9.00'] as $sku => $cost) {
            Product::factory()->create(['sku' => $sku]);
            $this->movement('receipts', $sku, 1, '2026-11-01', ['unit_cost' => $cost]);
            if ($sku !== 'UNSOLD') {
                $this->movement('issues', $sku, 1, '2026-12-01');
            }
        }

        $report = $this->getJson('/api/reports/abc')->assertOk()->assertJsonPath('total_value', '100.00');
        $this->assertSame(['BIG' => 'A', 'MIDDLE' => 'B', 'SMALL' => 'C'], array_column($report->json('rows'), 'class', 'sku'));
        $this->assertEquals([80, 95, 100], array_column($report->json('rows'), 'cumulative'));
        $this->assertEquals(['class' => 'A', 'products' => 1, 'share' => 80], $report->json('classes.0'));
    }

    #[Test]
    public function ageing_splits_the_value_by_the_age_of_each_batch(): void
    {
        $this->movement('receipts', self::SKU, 1, '2026-08-01', ['unit_cost' => '4.00']); // 145 days
        $this->movement('receipts', self::SKU, 1, '2026-11-01', ['unit_cost' => '2.00']); // 53 days
        $this->movement('receipts', self::SKU, 1, '2026-12-24', ['unit_cost' => '1.00']);

        $this->getJson('/api/reports/stock-ageing')->assertOk()
            ->assertJsonPath('totals', ['1.00', '2.00', '0.00', '4.00'])
            ->assertJsonPath('rows.0.oldest_days', 145);
    }

    #[Test]
    public function value_by_month_starts_from_what_was_there_before_and_ends_at_the_value_of_today(): void
    {
        $this->movement('receipts', self::SKU, 10, '2026-03-10', ['unit_cost' => '5.00']); // before the six months
        $this->movement('issues', self::SKU, 4, '2026-08-05');
        $this->movement('receipts', self::SKU, 2, '2026-12-01', ['unit_cost' => '6.00']);

        $this->getJson('/api/reports/value-by-month')->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0', ['month' => '2026-07', 'in' => '0.00', 'out' => '0.00', 'value' => '50.00'])
            ->assertJsonPath('data.1', ['month' => '2026-08', 'in' => '0.00', 'out' => '20.00', 'value' => '30.00'])
            ->assertJsonPath('data.5.value', $this->inventoryValuationTotal());
    }
}
