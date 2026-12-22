<?php

namespace App\Services\Reports;

use App\Enums\AccountType;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Inventory value per product and warehouse, from the open FIFO batches.
     */
    public function valuation(?string $warehouseCode = null): array
    {
        $rows = DB::table('stock_batches as b')
            ->join('products as p', 'p.id', '=', 'b.product_id')
            ->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')
            ->where('b.quantity_remaining', '>', 0)
            ->when($warehouseCode, fn ($q) => $q->where('w.code', $warehouseCode))
            ->groupBy('p.sku', 'p.name', 'w.code')
            ->orderBy('p.sku')->orderBy('w.code')
            ->selectRaw('p.sku, p.name, w.code as warehouse, SUM(b.quantity_remaining) as quantity, SUM(b.quantity_remaining * b.unit_cost) as value')
            ->get();

        return [
            'rows' => $rows->map(fn ($r) => [
                'sku' => $r->sku,
                'name' => $r->name,
                'warehouse' => $r->warehouse,
                'quantity' => (int) $r->quantity,
                'value' => Money::format((int) $r->value),
            ])->all(),
            'total_value' => Money::format((int) $rows->sum('value')),
        ];
    }

    /**
     * Debit and credit totals per account. Total debits always equal total credits
     * because every journal entry is balanced when posted.
     */
    public function trialBalance(): array
    {
        $rows = DB::table('accounts as a')
            ->leftJoin('journal_lines as l', 'l.account_id', '=', 'a.id')
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type')
            ->orderBy('a.code')
            ->selectRaw('a.code, a.name, a.type, COALESCE(SUM(l.debit), 0) as debit, COALESCE(SUM(l.credit), 0) as credit')
            ->get()
            ->filter(fn ($r) => $r->debit > 0 || $r->credit > 0);

        $totalDebit = (int) $rows->sum('debit');
        $totalCredit = (int) $rows->sum('credit');

        return [
            'rows' => $rows->map(function ($r) {
                $type = AccountType::from($r->type);
                $net = (int) $r->debit - (int) $r->credit;

                return [
                    'account' => $r->code,
                    'name' => $r->name,
                    'type' => $type->value,
                    'debit' => Money::format((int) $r->debit),
                    'credit' => Money::format((int) $r->credit),
                    // Balance on the account's normal side (debit for assets/expenses, credit otherwise).
                    'balance' => Money::format($type->isDebitNormal() ? $net : -$net),
                ];
            })->values()->all(),
            'total_debit' => Money::format($totalDebit),
            'total_credit' => Money::format($totalCredit),
            'balanced' => $totalDebit === $totalCredit,
        ];
    }

    /** Active products at or below their reorder level, lowest stock first. */
    public function lowStock(): array
    {
        return Product::query()->withStock()->lowStock()->orderBy('quantity_on_hand')->get()
            ->map(fn (Product $p) => [
                'sku' => $p->sku,
                'name' => $p->name,
                'unit' => $p->unit,
                'quantity_on_hand' => (int) $p->quantity_on_hand,
                'reorder_level' => $p->reorder_level,
            ])->all();
    }

    /** Debit-minus-credit balance of one account, in minor units. */
    public function accountBalance(string $code): int
    {
        return (int) DB::table('journal_lines as l')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.code', $code)
            ->selectRaw('COALESCE(SUM(l.debit) - SUM(l.credit), 0) as balance')
            ->value('balance');
    }
}
