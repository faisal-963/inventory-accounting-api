# Inventory & Accounting API

A Laravel REST API, with a Vue.js dashboard, for batch-based inventory with **FIFO costing** and **automatic double-entry bookkeeping**. Every receipt, issue, transfer and stock adjustment is recorded as a stock movement; stock is held in cost batches, outgoing stock consumes the oldest batches first, and every movement that changes the value of inventory posts a balanced journal entry to the general ledger **in the same database transaction**. Inventory valuation (from the batches) and the trial balance (from the ledger) therefore always agree.

Built by **Faisal Al-Atasi**, a software engineer who builds ERP and business systems that are accurate, fast and easy to use, as a focused example of the inventory and accounting core that such systems depend on.

**Stack:** PHP 8.4, Laravel, Sanctum (token auth), role-based permissions, Vue.js + Vue Router + Tailwind CSS (Vite), PHPUnit 12, SQLite or MySQL 8, Docker, GitHub Actions.

![Dashboard](docs/screenshots/dashboard.jpg)

| FIFO issue: batches consumed and the journal entry | Open batches in FIFO order |
|---|---|
| ![FIFO issue](docs/screenshots/fifo-issue.jpg) | ![Batches](docs/screenshots/batches.jpg) |
| **Users, roles and what each role grants** | **Inventory valuation and trial balance** |
| ![Users and roles](docs/screenshots/users-roles.jpg) | ![Reports](docs/screenshots/reports.jpg) |
| **Products: search, filters, low-stock flags** | **Chart of accounts as a tree** |
| ![Products](docs/screenshots/products.jpg) | ![Chart of accounts](docs/screenshots/chart-of-accounts.jpg) |
| **Arabic, right to left** | **Sign in with any role** |
| ![Dashboard in Arabic](docs/screenshots/dashboard-ar.jpg) | ![Sign in](docs/screenshots/login.jpg) |
| **What to buy, how much and from whom** | **An order, filled in from that report** |
| ![What to buy](docs/screenshots/buying.jpg) | ![New purchase order](docs/screenshots/purchase-form.jpg) |
| **ABC analysis** | **How old the stock is** |
| ![ABC analysis](docs/screenshots/abc.jpg) | ![Stock age](docs/screenshots/ageing.jpg) |
| **The goods have arrived: one press books them in** | **Counting a whole warehouse** |
| ![Purchase order](docs/screenshots/purchase-order.jpg) | ![Stock count](docs/screenshots/stock-count.jpg) |

---

## Contents

- [Features](#features)
- [Data model](#data-model)
- [How FIFO costing works: a worked example](#how-fifo-costing-works-a-worked-example)
- [Journal postings by movement type](#journal-postings-by-movement-type)
- [Authentication, roles and permissions](#authentication-roles-and-permissions)
- [API](#api)
- [Dashboard](#dashboard)
- [Getting started](#getting-started)
- [Running the tests](#running-the-tests)
- [Design decisions](#design-decisions)
- [Roadmap](#roadmap)

## Features

- **Batch-based stock.** Each receipt (or positive count adjustment) opens a batch with its own unit cost and receipt date.
- **FIFO costing.** Issues, transfers and negative adjustments consume the oldest open batches first; the exact cost of each movement is the sum of the batch slices it consumed.
- **FIFO audit trail.** `batch_allocations` records which batches every outgoing movement used, how many units and at what unit cost.
- **Warehouse transfers** that carry the original unit cost *and* receipt date to the destination warehouse, so FIFO order is preserved.
- **Full master-data management:** products, categories, warehouses, suppliers and the chart of accounts, with search and filters, and deletes refused (`409`) when they would break history.
- **Low-stock alerts** from a reorder level per product, and **suppliers** on receipts with totals received.
- **Stock count of a whole warehouse** on one page: type what is on the shelf, and only the differences are booked. It is refused (`409`) when the stock moved while people were counting.
- **Purchase orders.** When the goods arrive, one press books every line as a receipt at the agreed price, all of them or none.
- **What to buy:** works out from the last 90 days when each product runs out, how much to order and from which supplier, and opens the order already filled in.
- **ABC analysis** (the few products behind most of the value) and **stock age** (money that stands still on the shelf).
- **Stock value by month**, with what came in and what went out.
- **Stock card** per product: every movement with the balance after it.
- **CSV export** of the reports, ready for Excel in both languages.
- **Automatic double-entry journal entries** for every movement that changes inventory value, posted atomically with the stock change.
- **Balanced-by-construction ledger.** A single `JournalPoster` service is the only writer to the ledger and rejects any entry whose debits and credits differ.
- **Reports:** inventory valuation per product and warehouse, and a trial balance with a `balanced` flag.
- **Hierarchical chart of accounts**, with the posting accounts configurable in `config/accounting.php`.
- **Business codes in the API.** Clients use product `sku` and warehouse `code`, never database ids.
- **Clear errors.** Insufficient stock returns `422` with the quantity actually available.
- **Token authentication** with Laravel Sanctum: rate-limited login, expiring tokens, deactivated accounts locked out immediately.
- **Role-based access control** with hierarchical, wildcard permissions (`stock.*`, `*`), enforced on every route and reflected in the dashboard.
- **Vue.js dashboard** that talks to the same API: stock, FIFO batches, movement forms with cost breakdowns, journal, reports and user administration.

## Data model

All money columns are unsigned integers in minor units (cents). `users` and `personal_access_tokens` are omitted for brevity; `stock_movements.user_id` and `journal_entries.user_id` record who made the change.

```mermaid
erDiagram
    accounts ||--o{ accounts : "parent of"
    accounts ||--o{ journal_lines : "posted to"
    journal_entries ||--|{ journal_lines : "has"
    stock_movements |o--o| journal_entries : "source of"
    products ||--o{ stock_movements : "moved by"
    warehouses ||--o{ stock_movements : "from / to"
    products ||--o{ stock_batches : "stocked as"
    warehouses ||--o{ stock_batches : "holds"
    stock_movements ||--o{ stock_batches : "creates"
    stock_movements ||--o{ batch_allocations : "consumes"
    stock_batches ||--o{ batch_allocations : "consumed by"

    accounts {
        bigint id PK
        string code UK "e.g. 1300"
        string name
        string type "asset, liability, equity, revenue, expense"
        bigint parent_id FK
    }
    journal_entries {
        bigint id PK
        date entry_date
        string description
        string source_type "polymorphic: the movement that produced it"
        bigint source_id
        bigint user_id FK
    }
    journal_lines {
        bigint id PK
        bigint journal_entry_id FK
        bigint account_id FK
        bigint debit "minor units"
        bigint credit "minor units"
        string memo
    }
    categories |o--o{ products : "groups"
    suppliers |o--o{ stock_movements : "supplied"
    suppliers ||--o{ purchase_orders : "receives"
    warehouses ||--o{ purchase_orders : "delivered to"
    purchase_orders ||--|{ purchase_order_lines : "has"
    products ||--o{ purchase_order_lines : "ordered as"
    products {
        bigint id PK
        string sku UK
        string name
        string unit "default pcs"
    }
    warehouses {
        bigint id PK
        string code UK
        string name
    }
    stock_movements {
        bigint id PK
        string type "receipt, issue, transfer, adjustment"
        bigint product_id FK
        bigint warehouse_id FK "source warehouse"
        bigint to_warehouse_id FK "transfers only"
        int quantity "negative for stock-removing adjustments"
        bigint total_cost "minor units"
        string reference
        datetime occurred_at
        bigint user_id FK
    }
    stock_batches {
        bigint id PK
        bigint product_id FK
        bigint warehouse_id FK
        bigint stock_movement_id FK "movement that created the batch"
        datetime received_at "FIFO order"
        bigint unit_cost "minor units"
        int quantity_received
        int quantity_remaining
    }
    batch_allocations {
        bigint id PK
        bigint stock_movement_id FK
        bigint stock_batch_id FK
        int quantity
        bigint unit_cost "minor units"
    }
```

## How FIFO costing works: a worked example

Two receipts of the same product into warehouse `MAIN`, then an issue of 15 units:

| Step | Movement | Batches after the movement | Cost of the movement |
|---|---|---|---|
| 1 | Receive 10 @ 5.00 | Batch 1: 10 @ 5.00 | 50.00 |
| 2 | Receive 10 @ 7.00 | Batch 1: 10 @ 5.00, Batch 2: 10 @ 7.00 | 70.00 |
| 3 | Issue 15 | Batch 1: 0 left, Batch 2: 5 @ 7.00 | **85.00** = 10 × 5.00 + 5 × 7.00 |

The issue consumes all of batch 1 and 5 units of batch 2. It records two `batch_allocations` rows and posts this journal entry:

| Account | Debit | Credit |
|---|---:|---:|
| 5100 Cost of Goods Sold | 85.00 | |
| 1300 Inventory | | 85.00 |

The ledger now agrees with the stock on hand: account 1300 has 50.00 + 70.00 − 85.00 = **35.00**, which is exactly the value of the remaining batch (5 × 7.00).

The API response for step 3 shows both sides (trimmed):

```json
{
  "data": {
    "id": 3,
    "type": "issue",
    "sku": "PRF-6000-WH",
    "warehouse": "MAIN",
    "quantity": 15,
    "total_cost": "85.00",
    "consumed_batches": [
      { "batch_id": 1, "received_at": "2026-12-01T00:00:00+00:00", "quantity": 10, "unit_cost": "5.00", "cost": "50.00" },
      { "batch_id": 2, "received_at": "2026-12-05T00:00:00+00:00", "quantity": 5, "unit_cost": "7.00", "cost": "35.00" }
    ],
    "journal_entry": {
      "date": "2026-12-10",
      "description": "Stock issue PRF-6000-WH",
      "lines": [
        { "account": "5100 Cost of Goods Sold", "debit": "85.00", "credit": "0.00" },
        { "account": "1300 Inventory", "debit": "0.00", "credit": "85.00" }
      ]
    }
  }
}
```

## Journal postings by movement type

Account codes come from `config/accounting.php` (overridable through environment variables) and are seeded by `ChartOfAccountsSeeder`.

| Movement | Effect on stock | Debit | Credit |
|---|---|---|---|
| Receipt | Opens a batch at the given unit cost | 1300 Inventory | 2100 Accounts Payable |
| Issue | Consumes batches FIFO | 5100 Cost of Goods Sold | 1300 Inventory |
| Transfer | Consumes batches FIFO at the source and re-opens them at the destination with the **same unit cost and `received_at`** | *No entry: total inventory value is unchanged* | |
| Adjustment, positive quantity | Opens a batch at the given unit cost | 1300 Inventory | 4900 Inventory Count Gains |
| Adjustment, negative quantity | Consumes batches FIFO | 5200 Inventory Shrinkage | 1300 Inventory |

Movements with a total cost of zero (for example, free samples received at a unit cost of 0) change stock but post no journal entry.

## Authentication, roles and permissions

**Authentication.** `POST /api/login` returns a Sanctum bearer token and its `expires_at` (8 hours by default, `SANCTUM_EXPIRATION` in minutes). Login is rate-limited (10/min) and gives the same error for an unknown email and a wrong password. Deactivated users cannot log in, and a token they already hold is rejected with `403` and revoked on its next use. `GET /api/me` returns the user, their roles and their effective permissions.

**Permissions** are dotted names defined in `App\Enums\Permission` (`products.view`, `stock.issue`, `journal.view`, `users.manage`, …). Each one is registered as a Laravel Gate ability, and every route declares the one it needs:

```php
Route::post('/stock/issues', [StockMovementController::class, 'issue'])->can(Permission::StockIssue->value);
```

**Roles** grant permissions, and grants are hierarchical: `stock.*` covers every `stock.…` permission and `*` covers everything (`User::hasPermission`). A user may hold several roles and gets the union of their permissions. The seeded roles:

| Role | Grants | In practice |
|---|---|---|
| `admin` | `*` | Everything, including user and role administration |
| `storekeeper` | `products.*`, `warehouses.view`, `suppliers.view`, `purchases.view`, `stock.view`, `stock.receive`, `stock.issue`, `stock.transfer` | Maintains products and moves stock; no adjustments, journal or reports |
| `accountant` | `products.view`, `warehouses.view`, `suppliers.*`, `purchases.*`, `accounts.*`, `stock.view`, `stock.adjust`, `journal.view`, `reports.*` | Suppliers, chart of accounts, count adjustments, the ledger and reports; cannot receive or issue |
| `viewer` | `products.view`, `warehouses.view`, `suppliers.view`, `purchases.view`, `accounts.view`, `stock.view`, `reports.view` | Read only |

Admins manage users through `/api/users` (create with roles, change roles, deactivate). Deactivating a user revokes all their tokens, and an admin cannot deactivate themselves or remove their own admin role. The full role × endpoint matrix is covered by `tests/Feature/AuthorizationTest.php`.

## API

All endpoints are under `/api`, accept and return JSON, and (except `login`) require a Sanctum bearer token. Send `Accept: application/json`. Amounts are accepted with up to two decimal places and returned as decimal strings (`"12.50"`); quantities are integers.

| Method | Endpoint | Description |
|---|---|---|
| POST | `/api/login` | Exchange `email` + `password` (optional `device_name`) for a token. Rate-limited to 10 per minute. |
| POST | `/api/logout` | Revoke the current token. |
| GET | `/api/me` | The signed-in user, roles and effective permissions. |
| GET, POST | `/api/categories` | List or create categories: `name`, optional `description`. |
| PUT, DELETE | `/api/categories/{id}` | Update or delete. Delete is refused while it has products. |
| GET | `/api/products` | Products with stock on hand and value (paginated, 25 per page). Filters: `?search=`, `?category_id=`, `?status=active\|inactive`, `?low_stock=1`. |
| POST | `/api/products` | Create: `sku`, `name`, optional `unit`, `category_id`, `reorder_level`, `is_active`. |
| GET, PUT, DELETE | `/api/products/{sku}` | Show, update or delete. Once it has movements, it cannot be deleted and its SKU is locked. |
| GET | `/api/products/{sku}/batches` | Open batches of a product, per warehouse, in the order FIFO will consume them. |
| GET | `/api/products/{sku}/card` | Stock card: the latest 200 movements with the balance after each, and the `total` number of movements. |
| GET, POST | `/api/warehouses` | List (with stock and value) or create: `code`, `name`, optional `address`, `is_active`. |
| GET, PUT, DELETE | `/api/warehouses/{code}` | Show, update or delete, with the same rules as products. |
| GET, POST | `/api/suppliers` | List (`?search=`, paginated, with receipt totals) or create: `code`, `name`, optional `phone`, `email`, `address`. |
| GET, PUT, DELETE | `/api/suppliers/{id}` | Show, update or delete. Delete is refused once it has receipts. |
| GET, POST | `/api/accounts` | Chart of accounts with balances, or create: `code`, `name`, `type`, optional `parent_code` (same type). |
| PUT, DELETE | `/api/accounts/{code}` | Update or delete. Code and type are locked once it has entries; system accounts, accounts with entries and accounts with sub-accounts cannot be deleted. |
| GET | `/api/stock/movements` | Movement history, newest first (paginated, 25 per page). Filters: `?sku=`, `?supplier=`, `?type=` (`receipt`, `issue`, `transfer`, `adjustment`). |
| GET | `/api/stock/movements/{id}` | One movement with the batches it consumed and created, and its journal entry. |
| POST | `/api/stock/receipts` | Receive stock: `sku`, `warehouse`, `quantity`, `unit_cost`, optional `supplier` (code). |
| POST | `/api/stock/issues` | Issue stock at FIFO cost: `sku`, `warehouse`, `quantity`. |
| POST | `/api/stock/transfers` | Move stock: `sku`, `warehouse` (source), `to_warehouse`, `quantity`. |
| POST | `/api/stock/adjustments` | Count correction: `sku`, `warehouse`, `quantity` (signed, non-zero); `unit_cost` is required when `quantity` is positive. |
| GET | `/api/stock/count` | Count sheet of a warehouse: every product with its quantity in the books. |
| POST | `/api/stock/count` | Save a count. Each difference becomes an adjustment, all of them or none. |
| GET | `/api/journal-entries` | Journal entries with their lines, newest first (paginated, 25 per page). |
| GET | `/api/journal-entries/{id}` | One journal entry. |
| GET | `/api/reports/inventory-valuation` | Quantity and value per product and warehouse from open batches, plus `total_value`. Optional `?warehouse=MAIN`. |
| GET | `/api/reports/trial-balance` | Debit, credit and normal-side balance per account, totals and a `balanced` flag. |
| GET, POST | `/api/purchase-orders` | List (paginated, `?status=open\|received\|cancelled`) or create: `supplier`, `warehouse`, `lines[]` of `sku`, `quantity`, `unit_cost`, optional `notes`. |
| POST | `/api/purchase-orders/{id}/receive` | The goods arrived: books every line as a receipt. Refused (`409`) if the order is not open. |
| POST | `/api/purchase-orders/{id}/cancel` | Cancel an open order. |
| GET | `/api/reports/buying-needs` | What runs out soon, the suggested quantity, the last supplier and price. Optional `?supplier=SUP-001`. |
| GET | `/api/reports/abc` | Products of the last year by the value that went out, in classes A, B and C. |
| GET | `/api/reports/stock-ageing` | Value of the open batches by how long they have been there. |
| GET | `/api/reports/value-by-month` | Stock value at the end of each of the last six months, with what came in and went out. |
| GET | `/api/reports/low-stock` | Active products at or below their reorder level. |
| GET | `/api/users` | Users with their roles (`users.manage`). |
| POST | `/api/users` | Create a user: `name`, `email`, `password` (8+ characters, letters and numbers), `roles[]`. |
| PATCH | `/api/users/{id}` | Change `name`, `password`, `roles[]` or `is_active`. |
| GET | `/api/roles` | Roles and what each one grants. |

Each endpoint also requires a permission; see [Authentication, roles and permissions](#authentication-roles-and-permissions).

**Language:** send `Accept-Language: ar` to get validation errors and refusals in Arabic; anything else is answered in English. Codes and stored data are never translated.

All stock movement endpoints also accept an optional `reference` (up to 100 characters) and `occurred_at` (a date or date-time; defaults to now). The journal entry is dated from `occurred_at`. It cannot be in the future, and stock cannot leave a warehouse on a day before it arrived there; both are a `422` on `occurred_at`.

**Errors:** `401` without a valid or with an expired token; `403` when the user's roles do not grant the permission or the account is deactivated; `409` when a change or delete would break existing records; `422` for validation errors and for insufficient stock, for example:

```json
{
  "message": "Insufficient stock for PRF-6000-WH in warehouse MAIN: requested 99, available 2.",
  "errors": { "quantity": ["Insufficient stock for PRF-6000-WH in warehouse MAIN: requested 99, available 2."] },
  "available": 2
}
```

### Examples

The demo seeder creates one user per role, all with the password `password`: `demo@example.com` (admin), `storekeeper@example.com`, `accountant@example.com` and `viewer@example.com`; plus warehouses `MAIN` and `WS2`, and twelve products (such as `PRF-6000-WH`, `GLS-4MM` and `HNG-STD`) with half a year of movements. `composer demo` empties the database and creates all of it again. The examples use bash (Git Bash works on Windows).

**Log in**

```bash
curl -s -X POST http://localhost:8000/api/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email": "demo@example.com", "password": "password"}'
# {"token":"1|...","token_type":"Bearer","expires_at":"..."}

TOKEN="paste the token here"
```

**Receive stock**

```bash
curl -s -X POST http://localhost:8000/api/stock/receipts \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d '{"sku": "PRF-6000-WH", "warehouse": "MAIN", "quantity": 10, "unit_cost": "5.00", "reference": "PO-1001"}'
```

The response contains the movement, the batch it created and the journal entry (Dr 1300 Inventory 50.00 / Cr 2100 Accounts Payable 50.00).

**Issue stock**

```bash
curl -s -X POST http://localhost:8000/api/stock/issues \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d '{"sku": "PRF-6000-WH", "warehouse": "MAIN", "quantity": 15, "reference": "SO-2001"}'
```

The response lists the batches consumed and the cost-of-goods-sold entry, as in the [worked example](#how-fifo-costing-works-a-worked-example).

## Dashboard

A Vue.js single-page app (Composition API, Vue Router, Tailwind CSS, built with Vite) served by Laravel at `/`. It uses the same JSON API with a Sanctum token, so it is also a working example of a client for it.

- **Sign in** with any demo role in one click and see the app change: navigation, pages and movement types are shown only when the user's permissions allow them (`GET /api/me`). The API enforces every permission itself; the dashboard only hides what would be refused.
- **Arabic and English**, with full right-to-left layout, light and dark themes, and a quick finder (Ctrl+K) for pages, actions, products and suppliers.
- **Dashboard:** inventory value, the Inventory account balance and a reconciliation check between them; stock against reorder levels, value by product, and the latest movements.
- **Products, categories, warehouses, suppliers and chart of accounts:** list, create, edit and delete, with the reason shown when a delete is refused.
- **Product details:** open batches drawn as one bar cut in the order FIFO will consume them, with the next batch out marked.
- **Stock movements:** receipts, issues, transfers and adjustments in one form that shows how much the chosen warehouse holds before you submit. After saving, it shows the batches consumed (with unit costs) and the journal entry that was posted. Validation and insufficient-stock errors appear next to the field.
- **Purchase orders**, from the buying report or by hand.
- **Journal entries**, **Reports** (stock value, what to buy, ABC, stock age and trial balance), and **Users & roles** for admins.

Source: `resources/js/` (`pages/`, `components/`, `api.js` for the fetch wrapper, `auth.js` for the token and permissions, `router.js` for the route guards, `messages/` for the texts in both languages, `labels.js` for turning codes into words). `kit/` and `resources/css/kit.css` are the shell, colours and translation helper shared with my other projects. `npm run check:i18n` fails when a text is missing in one of the languages; CI runs it.

## Getting started

### Option 1: local PHP with SQLite

Requirements: PHP 8.4 (the locked Symfony 8 components need 8.4.1 or newer) with the `pdo_sqlite` extension, and Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
npm install && npm run build   # the Vue dashboard (needs Node.js 20+)
php artisan serve
```

Open `http://localhost:8000` for the dashboard; the API is at `http://localhost:8000/api`.

### Option 2: Docker with MySQL 8

Requirements: Docker with Docker Compose. The image does not include Node.js, so build the dashboard assets on the host first (`npm install && npm run build`); the project folder, including `public/build`, is mounted into the container.

```bash
docker compose up --build
```

This starts two services:

- `mysql`: MySQL 8.4, published on `localhost:3307` (database `inventory`, user `inventory`, password `secret`) with a health check.
- `app`: PHP 8.4 serving the API on `http://localhost:8000`. It waits until MySQL is healthy, creates `.env` from `.env.example` and generates `APP_KEY` if needed, runs the migrations, and seeds the demo data when the database is empty.

The project directory is mounted into the container, so code changes are picked up without rebuilding. After changing `composer.json`, run `docker compose build` and recreate the container with `docker compose up --build --renew-anon-volumes`. To start from an empty database, run `docker compose down -v`.

## Running the tests

```bash
php artisan test
```

`phpunit.xml` runs the suite against an in-memory SQLite database, so no setup is needed beyond `composer install` and an `.env` file with an `APP_KEY`.

Inside the Docker container the `DB_*` variables point at MySQL, and environment variables take precedence over `phpunit.xml`. To keep the tests away from your development data, override them:

```bash
docker compose exec -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: app php artisan test
```

**Continuous integration:** `.github/workflows/tests.yml` runs the suite on every push and pull request in two jobs: PHP 8.4 with in-memory SQLite, and PHP 8.4 against a MySQL 8 service container, so the migrations and queries are also checked on the database used by the Docker setup.

## Design decisions

- **Money as integers in minor units.** Costs and ledger amounts are stored as unsigned integers (cents) and converted at the API boundary by `App\Support\Money`. Sums are exact; there is no floating-point drift between the stock valuation and the ledger.
- **Movements are append-only.** There is no endpoint to edit or delete a stock movement or journal entry. Mistakes are corrected with a new movement, so the audit trail stays complete. For the same reason, master data that has history can be deactivated but not deleted.
- **Row locks against double consumption.** `InventoryService` loads the open FIFO batches with `lockForUpdate()` inside the transaction, so two concurrent issues cannot consume the same units. (On MySQL and PostgreSQL this is a real row lock; SQLite serialises writes at the database level.)
- **One transaction per movement.** The stock movement, batch updates, allocations and journal entry are written inside a single `DB::transaction`. If any part fails, including posting to the ledger, nothing is saved.
- **A single entry point to the ledger.** `App\Services\Accounting\JournalPoster` is the only code that creates journal entries. It requires at least two lines, each with either a positive debit or a positive credit, and equal totals; otherwise it throws `UnbalancedJournalEntryException`. That exception signals a programming error, so it is deliberately not rendered as a `422`.
- **Batch allocations as an audit trail.** Instead of storing only a running average, every outgoing movement records the exact batches and unit costs it consumed. The cost of any issue can be traced back to the receipts it came from.
- **Business codes, not ids, in the API.** Stock movement requests, the batches endpoint and the valuation filter reference products by `sku` and warehouses by `code`, which is what users and integrating systems actually know, so clients never need to look up database ids before posting a movement.
- **Stock cannot leave before it arrives.** A back-dated issue only sees the batches that were in the warehouse by the end of that day, so inventory is never negative on any day in the ledger. What counts is the date of the movement that brought the batch in, not its receipt date, because a transferred batch keeps the older one.
- **Transfers preserve FIFO age.** A transfer re-opens the consumed batch slices at the destination with their original `unit_cost` and `received_at`, so stock that moves between warehouses keeps its place in the FIFO queue and its value is unchanged.
- **Permissions as data, checks as Gates.** Roles and their grants live in the database (`roles`, `permissions`, `permission_role`, `role_user`), so they can change without a deploy, while each permission name is a Laravel Gate ability declared next to its route. Wildcard grants keep roles short and make new permissions under an existing prefix work without touching the roles.
- **The API is the security boundary.** The dashboard reads the user's effective permissions to hide what they cannot do, but every route checks its permission on the server.
- **Configurable posting accounts.** The account codes used for postings live in `config/accounting.php`, so the module can be pointed at an existing chart of accounts without code changes.

## Roadmap

- Partial deliveries of a purchase order, supplier invoices, and sales documents with revenue postings per customer.
- Returns that restore stock at the original batch cost, using `batch_allocations` to find it.
- Multi-company (multi-tenant) support, with roles scoped per company.
- An audit log of who changed which user's roles.
- Reversing entries for corrections, and period closing.

## Project layout

The map of the code, feature by feature, is in [docs/architecture.md](docs/architecture.md).

| Path | Purpose |
|---|---|
| `app/Services/Inventory/InventoryService.php` | Receipts, issues, transfers, adjustments; FIFO consumption and postings |
| `app/Services/Inventory/StockCard.php`, `StockCountService.php` | The stock card of a product; counting a whole warehouse |
| `app/Services/Accounting/JournalPoster.php` | The only writer to the ledger; enforces balanced entries |
| `app/Services/Purchasing/PurchaseOrderService.php` | Purchase orders, and receiving them into the stock |
| `app/Services/Reports/` | Valuation and trial balance (`ReportService`), what to buy (`BuyingNeeds`), ABC, age and value by month (`StockAnalysis`) |
| `app/Enums/Permission.php`, `app/Models/User.php` | Permission names; hierarchical permission checks |
| `app/Http/Middleware/EnsureUserIsActive.php` | Locks out deactivated users and revokes their token |
| `app/Http/Requests/` | Validation for the stock movement and user endpoints |
| `app/Http/Resources/` | JSON shapes of movements, batches, journal entries and products |
| `config/accounting.php` | Account codes used for postings |
| `database/migrations/2026_12_22_*` | Accounts, journal and inventory tables |
| `database/seeders/` | Chart of accounts, roles and permissions, demo users and data |
| `app/Http/Middleware/SetLocale.php`, `lang/` | Language of the answers (English, Arabic) |
| `resources/js/` | Vue.js dashboard |

## License

Copyright (c) 2026 Faisal Al-Atasi. [All rights reserved](LICENSE): the code is here to read, not to reuse. The IBM Plex fonts in `resources/fonts` have their own license, in the same folder.
