# Map of the code

Where everything is, and the few rules that hold it together. What the app does is in the [README](../README.md).

## A request, from top to bottom

`routes/api.php` (which permission it needs) → a thin controller in `app/Http/Controllers/Api` → a Form Request that checks the input → a service that does the work → a Resource that shapes the JSON.

## Feature by feature

| Feature | Server | Screen (`resources/js`) | Tests (`tests/Feature`) |
|---|---|---|---|
| Receipts, issues, transfers, adjustments, FIFO | `Services/Inventory/InventoryService` | `pages/MovementsPage`, `components/MovementResult` | `Inventory/` |
| Stock card | `Services/Inventory/StockCard` | `components/StockCard` | `Inventory/` |
| Counting a warehouse | `Services/Inventory/StockCountService` | `pages/StockCountPage` | `Inventory/` |
| Purchase orders | `Services/Purchasing/PurchaseOrderService` | `pages/PurchasesPage`, `components/PurchaseOrderForm` | `Purchasing/` |
| Journal | `Services/Accounting/JournalPoster` | `pages/JournalPage` | `tests/Unit/JournalPosterTest` |
| Valuation, trial balance | `Services/Reports/ReportService` | `components/reports/StockValue`, `TrialBalance` | `Reports/` |
| What to buy | `Services/Reports/BuyingNeeds` | `components/reports/BuyingNeeds` | `Reports/` |
| ABC, stock age, value by month | `Services/Reports/StockAnalysis` | `components/reports/AbcAnalysis`, `StockAgeing`, `MonthBars` | `Reports/` |
| Products, categories, warehouses, suppliers, accounts | one controller each | one page each | `MasterData/` |
| Users, roles, permissions | `Enums/Permission`, `Models/User::hasPermission` | `pages/UsersPage`, `auth.js` | `AuthorizationTest`, `UserManagementTest` |

## Rules

- **Only `InventoryService` changes stock, only `JournalPoster` writes to the ledger.** Everything else (a count, a purchase order, the demo data) goes through them, inside one transaction. That is why the valuation and the ledger always agree.
- **Movements and journal entries are never edited or deleted.** A mistake is corrected by a new movement.
- **Money** is an integer in cents. It becomes `"12.50"` only at the edge, in `Support/Money`.
- **Reports store nothing.** They are worked out from the movements and batches each time.
- The API speaks in business codes (`sku`, warehouse `code`), never in ids.
- A new permission goes into `Enums/Permission`, on its route, into `RolesAndPermissionsSeeder`, and into the matrix of `AuthorizationTest`.

## How to add a report

1. A public method in `Services/Reports/`, a method in `ReportController`, a route with `reports.view`.
2. A component in `resources/js/components/reports/` that uses `useReport` and `ReportCard`, and one line in the `reports` object of `pages/ReportsPage.vue`.
3. Texts in `resources/js/messages/en.js` and `ar.js`.
4. A test with figures worked out by hand.

## Screen

`api.js` talks to the server, `auth.js` holds the token and permissions, `router.js` guards the pages, `labels.js` turns codes into words, `csv.js` makes the Excel files. `kit/` and `resources/css/kit.css` are shared with my other projects.
