<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Models\Account;
use Illuminate\Database\Seeder;

/**
 * A small hierarchical chart of accounts: parent groups with the posting accounts
 * the inventory module uses (see config/accounting.php).
 */
class ChartOfAccountsSeeder extends Seeder
{
    private const ACCOUNTS = [
        ['1000', 'Assets', AccountType::Asset, null],
        ['1300', 'Inventory', AccountType::Asset, '1000'],
        ['2000', 'Liabilities', AccountType::Liability, null],
        ['2100', 'Accounts Payable', AccountType::Liability, '2000'],
        ['3000', 'Equity', AccountType::Equity, null],
        ['4000', 'Revenue', AccountType::Revenue, null],
        ['4900', 'Inventory Count Gains', AccountType::Revenue, '4000'],
        ['5000', 'Expenses', AccountType::Expense, null],
        ['5100', 'Cost of Goods Sold', AccountType::Expense, '5000'],
        ['5200', 'Inventory Shrinkage', AccountType::Expense, '5000'],
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as [$code, $name, $type, $parentCode]) {
            Account::updateOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'parent_id' => $parentCode ? Account::where('code', $parentCode)->value('id') : null,
            ]);
        }
    }
}
