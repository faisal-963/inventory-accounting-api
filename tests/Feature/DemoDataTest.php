<?php

namespace Tests\Feature;

use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Services\Reports\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** "composer demo" must always leave believable data behind: stock, some of it low, and books that agree. */
class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_demo_data_is_complete_and_the_ledger_agrees_with_the_stock(): void
    {
        $this->seed();
        $reports = app(ReportService::class);

        $this->assertGreaterThan(200, StockMovement::count());
        $this->assertNotEmpty($reports->lowStock());
        $this->assertTrue($reports->trialBalance()['balanced']);
        $this->assertSame((int) StockBatch::selectRaw('SUM(quantity_remaining * unit_cost) as v')->value('v'), $reports->accountBalance('1300'));
        $this->assertSame(0, StockMovement::where('occurred_at', '>', now())->count());

        $before = StockMovement::count();
        $this->seed();
        $this->assertSame($before, StockMovement::count(), 'Seeding again must not add anything.');
    }
}
