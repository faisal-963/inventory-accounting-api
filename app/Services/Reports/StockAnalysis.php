<?php

namespace App\Services\Reports;

use App\Enums\MovementType;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Reports that explain the stock: which products matter most, how old the goods are, and how the value moved. */
class StockAnalysis
{
    /** The upper limit of each age group in days; whatever is older goes into the last group. */
    private const AGES = [30, 60, 90];

    /**
     * ABC analysis: usually a few products make most of the turnover.
     * A = the products behind the first 80% of the value issued in a year, B = up to 95%, C = the rest.
     */
    public function abc(): array
    {
        $products = StockMovement::query()
            ->join('products as p', 'p.id', '=', 'stock_movements.product_id')
            ->where('type', MovementType::Issue)
            ->where('occurred_at', '>=', now()->subYear())
            ->groupBy('p.id', 'p.sku', 'p.name', 'p.unit')
            ->selectRaw('p.sku, p.name, p.unit, SUM(quantity) as units, SUM(total_cost) as value')
            ->orderByDesc('value')->orderBy('p.sku')
            ->toBase()->get();

        $total = (int) $products->sum('value');
        $before = 0; // the value of all products above this one in the list

        $rows = $products->map(function ($product) use ($total, &$before) {
            $sharedBefore = $total ? $before / $total * 100 : 0;
            $before += (int) $product->value;

            return [
                'sku' => $product->sku,
                'name' => $product->name,
                'unit' => $product->unit,
                'quantity' => (int) $product->units,
                'value' => Money::format((int) $product->value),
                'share' => $total ? round($product->value / $total * 100, 1) : 0,
                'cumulative' => $total ? round($before / $total * 100, 1) : 0,
                'class' => match (true) {
                    $sharedBefore < 80 => 'A',
                    $sharedBefore < 95 => 'B',
                    default => 'C',
                },
            ];
        });

        return [
            'rows' => $rows->all(),
            'classes' => collect(['A', 'B', 'C'])->map(fn (string $class) => [
                'class' => $class,
                'products' => $rows->where('class', $class)->count(),
                'share' => round($rows->where('class', $class)->sum('share'), 1),
            ])->all(),
            'total_value' => Money::format($total),
        ];
    }

    /** How long the goods have been lying here: the value of the open batches by age, the oldest goods first. */
    public function ageing(): array
    {
        $groups = range(0, count(self::AGES)); // one more than the limits: the last group has none

        $rows = StockBatch::with('product:id,sku,name,unit')->where('quantity_remaining', '>', 0)->get()
            ->groupBy('product_id')
            ->map(function ($batches) use ($groups) {
                $values = array_map(fn () => 0, $groups);
                foreach ($batches as $batch) {
                    $values[$this->ageGroup($batch->received_at)] += $batch->quantity_remaining * $batch->unit_cost;
                }

                return [
                    'sku' => $batches[0]->product->sku,
                    'name' => $batches[0]->product->name,
                    'values' => $values,
                    'oldest_days' => $this->daysSince($batches->min('received_at')),
                ];
            })
            ->sortByDesc(fn (array $row) => end($row['values']))->values();

        return [
            'ages' => self::AGES,
            'rows' => $rows->map(fn (array $row) => ['values' => array_map(Money::format(...), $row['values'])] + $row)->all(),
            'totals' => array_map(fn (int $group) => Money::format((int) $rows->sum("values.{$group}")), $groups),
        ];
    }

    /** What came in, what went out and what the stock was worth at the end of each of the last six months. */
    public function valueByMonth(): array
    {
        $first = now()->startOfMonth()->subMonths(5);

        $lines = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.code', config('accounting.accounts.inventory'));

        $value = (int) (clone $lines)->where('e.entry_date', '<', $first->toDateString())->selectRaw('SUM(l.debit) - SUM(l.credit) as value')->value('value');

        // Grouped by day in the database and by month here: month functions differ between SQLite and MySQL.
        $days = $lines->where('e.entry_date', '>=', $first->toDateString())
            ->groupBy('e.entry_date')
            ->selectRaw('e.entry_date as day, SUM(l.debit) as received, SUM(l.credit) as issued')
            ->get()->groupBy(fn ($row) => substr($row->day, 0, 7));

        return array_map(function (int $offset) use ($first, $days, &$value) {
            $month = $first->copy()->addMonths($offset)->format('Y-m');
            $in = (int) ($days[$month] ?? collect())->sum('received');
            $out = (int) ($days[$month] ?? collect())->sum('issued');
            $value += $in - $out;

            return ['month' => $month, 'in' => Money::format($in), 'out' => Money::format($out), 'value' => Money::format($value)];
        }, range(0, 5));
    }

    /** 0 for the newest group. */
    private function ageGroup(Carbon $received): int
    {
        $days = $this->daysSince($received);

        foreach (self::AGES as $group => $limit) {
            if ($days <= $limit) {
                return $group;
            }
        }

        return count(self::AGES);
    }

    private function daysSince(Carbon $day): int
    {
        return (int) $day->copy()->startOfDay()->diffInDays(today());
    }
}
