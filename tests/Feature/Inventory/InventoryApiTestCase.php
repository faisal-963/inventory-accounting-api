<?php

namespace Tests\Feature\Inventory;

use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Shared setup and small helpers for the inventory API tests.
 *
 * Every test starts with:
 *  - the chart of accounts (1300 Inventory, 2100 Accounts Payable, 5100 COGS, ...),
 *  - an authenticated admin user (permission checks have their own tests),
 *  - one product (SKU) and two warehouses: MAIN and WS2.
 *
 * The helpers call the real HTTP endpoints, so every test exercises the full
 * stack: routing, auth, validation, the InventoryService and the JSON resources.
 */
abstract class InventoryApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected const SKU = 'PRF-6000-WH';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ChartOfAccountsSeeder::class, RolesAndPermissionsSeeder::class]);

        Sanctum::actingAs(User::factory()->withRole('admin')->create());

        Product::factory()->create(['sku' => self::SKU, 'name' => 'Window frame profile 6m, white', 'unit' => 'bar']);
        Warehouse::factory()->create(['code' => 'MAIN', 'name' => 'Main Warehouse']);
        Warehouse::factory()->create(['code' => 'WS2', 'name' => 'Workshop Store']);
    }

    // ----- Movements ---------------------------------------------------------

    protected function receive(int $quantity, string $unitCost, string $warehouse = 'MAIN', array $extra = []): TestResponse
    {
        return $this->postJson('/api/stock/receipts', [
            'sku' => self::SKU,
            'warehouse' => $warehouse,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
        ] + $extra);
    }

    protected function issue(int $quantity, string $warehouse = 'MAIN', array $extra = []): TestResponse
    {
        return $this->postJson('/api/stock/issues', [
            'sku' => self::SKU,
            'warehouse' => $warehouse,
            'quantity' => $quantity,
        ] + $extra);
    }

    protected function transfer(int $quantity, string $from, string $to, array $extra = []): TestResponse
    {
        return $this->postJson('/api/stock/transfers', [
            'sku' => self::SKU,
            'warehouse' => $from,
            'to_warehouse' => $to,
            'quantity' => $quantity,
        ] + $extra);
    }

    /** Positive $quantity adds stock (needs a unit cost), negative removes it. */
    protected function adjust(int $quantity, ?string $unitCost = null, string $warehouse = 'MAIN', array $extra = []): TestResponse
    {
        return $this->postJson('/api/stock/adjustments', array_filter([
            'sku' => self::SKU,
            'warehouse' => $warehouse,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
        ], fn ($value) => $value !== null) + $extra);
    }

    // ----- Reading state back through the API --------------------------------

    /**
     * Open batches of the product in one warehouse, in FIFO order,
     * as compact [quantity_remaining, unit_cost] pairs, e.g. [[5, '7.00']].
     */
    protected function openBatches(string $warehouse = 'MAIN'): array
    {
        return collect($this->getJson('/api/products/'.self::SKU.'/batches')->assertOk()->json('data'))
            ->where('warehouse', $warehouse)
            ->map(fn (array $batch) => [$batch['quantity_remaining'], $batch['unit_cost']])
            ->values()
            ->all();
    }

    /** Total value of stock on hand according to the FIFO batches (inventory valuation report). */
    protected function inventoryValuationTotal(): string
    {
        return $this->getJson('/api/reports/inventory-valuation')->assertOk()->json('total_value');
    }

    /** Balance of one account (on its normal side) according to the trial balance report. */
    protected function ledgerBalance(string $accountCode): string
    {
        $row = collect($this->getJson('/api/reports/trial-balance')->assertOk()->json('rows'))
            ->firstWhere('account', $accountCode);

        return $row['balance'] ?? '0.00';
    }

    // ----- Assertions --------------------------------------------------------

    /**
     * Asserts the movement in $response produced exactly one two-line journal entry:
     * Dr $debitAccount / Cr $creditAccount for $amount. Accounts are given as
     * "code name", the way the API shows them (e.g. "1300 Inventory").
     */
    protected function assertPosted(TestResponse $response, string $debitAccount, string $creditAccount, string $amount): void
    {
        $response->assertJsonPath('data.journal_entry.lines', [
            ['account' => $debitAccount, 'debit' => $amount, 'credit' => '0.00'],
            ['account' => $creditAccount, 'debit' => '0.00', 'credit' => $amount],
        ]);
    }
}
