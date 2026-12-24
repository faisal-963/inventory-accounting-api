<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use App\Services\Purchasing\PurchaseOrderService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Half a year of invented stock movements, so the app has something to show from the first minute.
 *
 * Everything goes through InventoryService, exactly like the screens do, so the batches and the
 * journal entries are real. To get more or other data, change PRODUCTS or WEEKS and run "composer demo".
 */
class DemoMovementsSeeder extends Seeder
{
    private const WEEKS = 26;

    /** sku => [name, unit, category, reorder level, unit cost in cents, supplier] */
    private const PRODUCTS = [
        'PRF-6000-WH' => ['Window frame profile 6m, white', 'bar', 'Profiles', 30, 1450, 'SUP-001'],
        'PRF-6000-GR' => ['Window frame profile 6m, grey', 'bar', 'Profiles', 140, 1720, 'SUP-001'],
        'SSH-6000-WH' => ['Sash profile 6m, white', 'bar', 'Profiles', 25, 1280, 'SUP-001'],
        'MUL-6000-WH' => ['Mullion profile 6m, white', 'bar', 'Profiles', 60, 1590, 'SUP-001'],
        'GLS-4MM' => ['Clear glass 4mm', 'm2', 'Glass', 10, 900, 'SUP-002'],
        'GLS-6MM' => ['Clear glass 6mm', 'm2', 'Glass', 170, 1350, 'SUP-002'],
        'GLS-FROST' => ['Frosted glass 4mm', 'm2', 'Glass', 10, 1180, 'SUP-002'],
        'HNG-STD' => ['Standard hinge', 'pcs', 'Hardware', 90, 210, 'SUP-003'],
        'HND-WH' => ['Window handle, white', 'pcs', 'Hardware', 20, 340, 'SUP-003'],
        'LCK-MULTI' => ['Multipoint lock', 'pcs', 'Hardware', 120, 1160, 'SUP-003'],
        'SCR-4X40' => ['Screw 4 x 40', 'pcs', 'Fixings', 30, 5, 'SUP-003'],
        'SIL-CLR' => ['Clear silicone 300 ml', 'pcs', 'Fixings', 15, 260, 'SUP-003'],
    ];

    public function __construct(private readonly InventoryService $inventory, private readonly PurchaseOrderService $orders)
    {
    }

    public function run(): void
    {
        if (StockMovement::exists()) {
            return; // seeding twice must not double the stock
        }

        mt_srand(1); // the same "random" quantities every time

        DB::transaction(fn () => $this->seedMovements()); // one transaction is much faster than one per movement
    }

    private function seedMovements(): void
    {
        $main = Warehouse::where('code', 'MAIN')->firstOrFail();
        $workshop = Warehouse::where('code', 'WS2')->firstOrFail();
        $userId = User::where('email', 'storekeeper@example.com')->value('id');

        $number = 0;
        foreach (self::PRODUCTS as $sku => [$name, $unit, $category, $reorderLevel, $cost, $supplierCode]) {
            $product = Product::firstOrCreate(['sku' => $sku], [
                'name' => $name,
                'unit' => $unit,
                'category_id' => Category::firstOrCreate(['name' => $category])->id,
                'reorder_level' => $reorderLevel,
            ]);
            $supplier = Supplier::where('code', $supplierCode)->firstOrFail();

            $this->tradeForHalfAYear($product, $supplier, $cost, $main, $workshop, $userId, ++$number);
        }

        $this->prepareTheTip('PRF-6000-WH', $main, $userId);
        $this->orderFromSuppliers($main);
    }

    /** One order in every state. */
    private function orderFromSuppliers(Warehouse $main): void
    {
        $buyerId = User::where('email', 'accountant@example.com')->value('id');
        $order = function (string $supplier, array $quantities, ?string $notes = null) use ($main, $buyerId) {
            $lines = [];
            foreach ($quantities as $sku => $quantity) {
                $lines[] = ['product_id' => Product::where('sku', $sku)->value('id'), 'quantity' => $quantity, 'unit_cost' => self::PRODUCTS[$sku][4]];
            }

            return $this->orders->create(Supplier::where('code', $supplier)->firstOrFail(), $main, $lines, $notes, $buyerId);
        };

        $this->orders->receive($order('SUP-003', ['SIL-CLR' => 40, 'SCR-4X40' => 60]), $buyerId);
        $this->orders->cancel($order('SUP-002', ['GLS-FROST' => 80], 'Too expensive, asked for a new price'));
        $order('SUP-003', ['LCK-MULTI' => 60, 'HND-WH' => 50], 'Deliver in the morning');
    }

    /** Sells every week, buys when little is left, and now and then moves some stock to the workshop. */
    private function tradeForHalfAYear(Product $product, Supplier $supplier, int $cost, Warehouse $main, Warehouse $workshop, ?int $userId, int $number): void
    {
        $inMain = 0;

        for ($week = self::WEEKS; $week >= 1; $week--) {
            $day = CarbonImmutable::today()->subWeeks($week)->addDays($number % 5)->addHours(9);

            if ($inMain < 40) {
                $quantity = mt_rand(8, 12) * 10;
                $price = (int) round($cost * mt_rand(97, 112) / 100);
                $this->inventory->receive($product, $main, $quantity, $price, "PO-{$number}{$week}", $day, $userId, $supplier);
                $inMain += $quantity;
            }

            $sold = mt_rand(8, 22);
            $this->inventory->issue($product, $main, $sold, "SO-{$number}{$week}", $day->addHours(3), $userId);
            $inMain -= $sold;

            if ($week % 8 === 0) {
                $this->inventory->transfer($product, $main, $workshop, 10, 'Workshop stock', $day->addHours(5), $userId);
                $inMain -= 10;
            }
        }

        if ($number % 4 === 0) {
            $this->inventory->adjust($product, $workshop, -2, null, 'Damaged', CarbonImmutable::yesterday()->addHours(15), $userId);
        }
    }

    /** The tip on the movements page asks the visitor to issue 5: that should use up one batch and open the next. */
    private function prepareTheTip(string $sku, Warehouse $warehouse, ?int $userId): void
    {
        $product = Product::where('sku', $sku)->firstOrFail();
        $yesterday = CarbonImmutable::yesterday();
        $oldest = StockBatch::query()->fifo($product->id, $warehouse->id)->firstOrFail();

        if ($oldest->quantity_remaining > 3) {
            $this->inventory->issue($product, $warehouse, $oldest->quantity_remaining - 3, 'SO-LAST', $yesterday->addHours(16), $userId);
        }

        $this->inventory->receive($product, $warehouse, 60, 1575, 'PO-LAST', $yesterday->addHours(17), $userId);
    }
}
