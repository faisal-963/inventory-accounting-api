<?php

namespace Tests\Feature\Inventory;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Input validation of the stock movement endpoints (App\Http\Requests\*StockRequest).
 * Invalid input is rejected with 422 before the InventoryService is called,
 * so nothing is written to the database.
 */
class StockMovementValidationTest extends InventoryApiTestCase
{
    private const VALID_PAYLOADS = [
        'receipts' => ['sku' => self::SKU, 'warehouse' => 'MAIN', 'quantity' => 10, 'unit_cost' => '5.00'],
        'issues' => ['sku' => self::SKU, 'warehouse' => 'MAIN', 'quantity' => 1],
        'transfers' => ['sku' => self::SKU, 'warehouse' => 'MAIN', 'to_warehouse' => 'WS2', 'quantity' => 1],
        'adjustments' => ['sku' => self::SKU, 'warehouse' => 'MAIN', 'quantity' => -1],
    ];

    /** [endpoint, fields that override the valid payload, field expected to fail] */
    public static function invalidInput(): array
    {
        return [
            'receipt: unknown sku' => ['receipts', ['sku' => 'NO-SUCH-SKU'], 'sku'],
            'receipt: unknown warehouse' => ['receipts', ['warehouse' => 'NOWHERE'], 'warehouse'],
            'receipt: quantity 0' => ['receipts', ['quantity' => 0], 'quantity'],
            'receipt: negative quantity' => ['receipts', ['quantity' => -5], 'quantity'],
            'receipt: fractional quantity' => ['receipts', ['quantity' => 1.5], 'quantity'],
            'receipt: unit cost with 3 decimals' => ['receipts', ['unit_cost' => '5.123'], 'unit_cost'],
            'receipt: negative unit cost' => ['receipts', ['unit_cost' => '-5.00'], 'unit_cost'],
            'receipt: missing unit cost' => ['receipts', ['unit_cost' => null], 'unit_cost'],
            'receipt: invalid date' => ['receipts', ['occurred_at' => 'not-a-date'], 'occurred_at'],
            'receipt: date in the future' => ['receipts', ['occurred_at' => '2999-01-01'], 'occurred_at'],
            'issue: date in the future' => ['issues', ['occurred_at' => '2999-01-01'], 'occurred_at'],
            'issue: unknown sku' => ['issues', ['sku' => 'NO-SUCH-SKU'], 'sku'],
            'issue: unknown warehouse' => ['issues', ['warehouse' => 'NOWHERE'], 'warehouse'],
            'issue: quantity 0' => ['issues', ['quantity' => 0], 'quantity'],
            'transfer: unknown destination' => ['transfers', ['to_warehouse' => 'NOWHERE'], 'to_warehouse'],
            'transfer: same warehouse' => ['transfers', ['to_warehouse' => 'MAIN'], 'to_warehouse'],
            'transfer: quantity 0' => ['transfers', ['quantity' => 0], 'quantity'],
            'adjustment: quantity 0' => ['adjustments', ['quantity' => 0], 'quantity'],
            'adjustment: positive without unit cost' => ['adjustments', ['quantity' => 3], 'unit_cost'],
            'adjustment: unit cost with 3 decimals' => ['adjustments', ['quantity' => 3, 'unit_cost' => '1.005'], 'unit_cost'],
        ];
    }

    #[Test]
    #[DataProvider('invalidInput')]
    public function invalid_input_is_rejected_with_422(string $endpoint, array $overrides, string $invalidField): void
    {
        $payload = array_filter(
            array_merge(self::VALID_PAYLOADS[$endpoint], $overrides),
            fn ($value) => $value !== null,
        );

        $this->postJson("/api/stock/{$endpoint}", $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors($invalidField);

        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    #[Test]
    public function unit_cost_accepts_whole_numbers_and_one_or_two_decimals(): void
    {
        $this->receive(1, '12')->assertCreated()->assertJsonPath('data.total_cost', '12.00');
        $this->receive(1, '12.5')->assertCreated()->assertJsonPath('data.total_cost', '12.50');
        $this->receive(1, '12.05')->assertCreated()->assertJsonPath('data.total_cost', '12.05');
    }
}
