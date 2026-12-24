<?php

use App\Enums\Permission as P;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\JournalEntryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\StockCountController;
use App\Http\Controllers\Api\StockMovementController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Every route below needs a valid, unexpired token of an active user.
// Each one then checks a permission (see App\Enums\Permission and RolesAndPermissionsSeeder).
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Master data: read with *.view, write with *.manage.
    Route::get('/categories', [CategoryController::class, 'index'])->can(P::ProductsView->value);
    Route::post('/categories', [CategoryController::class, 'store'])->can(P::ProductsManage->value);
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->can(P::ProductsManage->value);
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->can(P::ProductsManage->value);

    Route::get('/products', [ProductController::class, 'index'])->can(P::ProductsView->value);
    Route::post('/products', [ProductController::class, 'store'])->can(P::ProductsManage->value);
    Route::get('/products/{product:sku}', [ProductController::class, 'show'])->can(P::ProductsView->value);
    Route::put('/products/{product:sku}', [ProductController::class, 'update'])->can(P::ProductsManage->value);
    Route::delete('/products/{product:sku}', [ProductController::class, 'destroy'])->can(P::ProductsManage->value);
    Route::get('/products/{product:sku}/batches', [ProductController::class, 'batches'])->can(P::StockView->value);
    Route::get('/products/{product:sku}/card', [ProductController::class, 'card'])->can(P::StockView->value);

    Route::get('/warehouses', [WarehouseController::class, 'index'])->can(P::WarehousesView->value);
    Route::post('/warehouses', [WarehouseController::class, 'store'])->can(P::WarehousesManage->value);
    Route::get('/warehouses/{warehouse:code}', [WarehouseController::class, 'show'])->can(P::WarehousesView->value);
    Route::put('/warehouses/{warehouse:code}', [WarehouseController::class, 'update'])->can(P::WarehousesManage->value);
    Route::delete('/warehouses/{warehouse:code}', [WarehouseController::class, 'destroy'])->can(P::WarehousesManage->value);

    Route::get('/suppliers', [SupplierController::class, 'index'])->can(P::SuppliersView->value);
    Route::post('/suppliers', [SupplierController::class, 'store'])->can(P::SuppliersManage->value);
    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->can(P::SuppliersView->value);
    Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->can(P::SuppliersManage->value);
    Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->can(P::SuppliersManage->value);

    // An order is made by whoever manages purchases; the goods are received by whoever may receive stock.
    Route::prefix('purchase-orders')->controller(PurchaseOrderController::class)->group(function () {
        Route::get('/', 'index')->can(P::PurchasesView->value);
        Route::post('/', 'store')->can(P::PurchasesManage->value);
        Route::post('/{order}/receive', 'receive')->can(P::StockReceive->value);
        Route::post('/{order}/cancel', 'cancel')->can(P::PurchasesManage->value);
    });

    Route::get('/accounts', [AccountController::class, 'index'])->can(P::AccountsView->value);
    Route::post('/accounts', [AccountController::class, 'store'])->can(P::AccountsManage->value);
    Route::put('/accounts/{account:code}', [AccountController::class, 'update'])->can(P::AccountsManage->value);
    Route::delete('/accounts/{account:code}', [AccountController::class, 'destroy'])->can(P::AccountsManage->value);

    // Stock movements are never edited or deleted: corrections are new movements.
    Route::prefix('stock')->controller(StockMovementController::class)->group(function () {
        Route::get('/movements', 'index')->can(P::StockView->value);
        Route::get('/movements/{movement}', 'show')->can(P::StockView->value);
        Route::post('/receipts', 'receive')->can(P::StockReceive->value);
        Route::post('/issues', 'issue')->can(P::StockIssue->value);
        Route::post('/transfers', 'transfer')->can(P::StockTransfer->value);
        Route::post('/adjustments', 'adjust')->can(P::StockAdjust->value);
    });

    // Counting a whole warehouse: the sheet to fill in, then the differences booked as adjustments.
    Route::get('/stock/count', [StockCountController::class, 'sheet'])->can(P::StockAdjust->value);
    Route::post('/stock/count', [StockCountController::class, 'store'])->can(P::StockAdjust->value);

    Route::get('/journal-entries', [JournalEntryController::class, 'index'])->can(P::JournalView->value);
    Route::get('/journal-entries/{journalEntry}', [JournalEntryController::class, 'show'])->can(P::JournalView->value);

    Route::get('/reports/inventory-valuation', [ReportController::class, 'valuation'])->can(P::ReportsView->value);
    Route::get('/reports/trial-balance', [ReportController::class, 'trialBalance'])->can(P::ReportsView->value);
    Route::get('/reports/low-stock', [ReportController::class, 'lowStock'])->can(P::ReportsView->value);
    Route::get('/reports/buying-needs', [ReportController::class, 'buyingNeeds'])->can(P::ReportsView->value);
    Route::get('/reports/abc', [ReportController::class, 'abc'])->can(P::ReportsView->value);
    Route::get('/reports/stock-ageing', [ReportController::class, 'ageing'])->can(P::ReportsView->value);
    Route::get('/reports/value-by-month', [ReportController::class, 'valueByMonth'])->can(P::ReportsView->value);

    Route::middleware('can:'.P::UsersManage->value)->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::get('/roles', [UserController::class, 'roles']);
    });
});
