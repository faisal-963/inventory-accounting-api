<?php

namespace App\Enums;

/**
 * Every permission the API checks. Routes use them through the "can:" middleware,
 * e.g. ->can(Permission::StockIssue->value). Roles may also be granted wildcards
 * such as "stock.*" or "*", which cover every permission with that prefix.
 */
enum Permission: string
{
    case ProductsView = 'products.view';
    case ProductsManage = 'products.manage';
    case WarehousesView = 'warehouses.view';
    case WarehousesManage = 'warehouses.manage';
    case SuppliersView = 'suppliers.view';
    case SuppliersManage = 'suppliers.manage';
    case PurchasesView = 'purchases.view';
    case PurchasesManage = 'purchases.manage';
    case StockView = 'stock.view';
    case StockReceive = 'stock.receive';
    case StockIssue = 'stock.issue';
    case StockTransfer = 'stock.transfer';
    case StockAdjust = 'stock.adjust';
    case AccountsView = 'accounts.view';
    case AccountsManage = 'accounts.manage';
    case JournalView = 'journal.view';
    case ReportsView = 'reports.view';
    case UsersManage = 'users.manage';

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
