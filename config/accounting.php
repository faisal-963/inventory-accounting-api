<?php

/*
| Account codes the inventory module posts to. They must exist in the chart of
| accounts (see Database\Seeders\ChartOfAccountsSeeder).
*/

return [
    'accounts' => [
        'inventory' => env('ACCOUNT_INVENTORY', '1300'),
        'accounts_payable' => env('ACCOUNT_PAYABLE', '2100'),
        'cost_of_goods_sold' => env('ACCOUNT_COGS', '5100'),
        'inventory_shrinkage' => env('ACCOUNT_SHRINKAGE', '5200'),
        'inventory_gain' => env('ACCOUNT_INVENTORY_GAIN', '4900'),
    ],
];
