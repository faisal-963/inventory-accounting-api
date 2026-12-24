# CRUD API contract (master data)

All endpoints are under `/api`, need a Sanctum token and the permission shown. Lists that paginate return Laravel's standard `{ data, links, meta }`; others return `{ data }`. Validation errors are `422 { message, errors: { field: [..] } }`. A delete or change that would break existing records returns **`409 { message }`** with a human-readable reason.

## Permissions (App\Enums\Permission)

Categories use `products.view` / `products.manage`.

| Role | Grants |
|---|---|
| admin | `*` |
| storekeeper | `products.*`, `warehouses.view`, `suppliers.view`, `purchases.view`, `stock.view`, `stock.receive`, `stock.issue`, `stock.transfer` |
| accountant | `products.view`, `warehouses.view`, `suppliers.*`, `purchases.*`, `accounts.*`, `stock.view`, `stock.adjust`, `journal.view`, `reports.*` |
| viewer | `products.view`, `warehouses.view`, `suppliers.view`, `purchases.view`, `accounts.view`, `stock.view`, `reports.view` |

## Categories — view: products.view, write: products.manage

- `GET /categories` → `{ data: Category[] }` (all, ordered by name)
- `POST /categories` `{ name, description? }` → 201 `{ data: Category }`
- `PUT /categories/{id}` `{ name, description? }` → `{ data: Category }`
- `DELETE /categories/{id}` → 204; **409** if it still has products

`Category = { id, name, description, products_count }`

## Products — view: products.view, write: products.manage

- `GET /products?search=&category_id=&status=active|inactive&low_stock=1&page=` → paginated (25/page). `search` matches sku or name. `status` omitted = all.
- `GET /products/{sku}` → `{ data: Product }`
- `POST /products` `{ sku, name, unit?, category_id?, reorder_level? (int ≥ 0), is_active? }` → 201
- `PUT /products/{sku}` same fields → `{ data: Product }`. Changing `sku` is **409** once the product has movements.
- `DELETE /products/{sku}` → 204; **409** if it has movements ("deactivate it instead").
- `GET /products/{sku}/batches` (permission stock.view) unchanged.

`Product = { id, sku, name, unit, category: {id, name} | null, reorder_level, is_active, quantity_on_hand, stock_value ("0.00"), is_low_stock (bool: reorder_level > 0 && quantity_on_hand <= reorder_level), has_movements (bool) }`

Receipts of an **inactive** product are rejected with 422 on `sku`.

## Warehouses — view: warehouses.view, write: warehouses.manage

- `GET /warehouses` → `{ data: Warehouse[] }` (all, ordered by code)
- `GET /warehouses/{code}` → `{ data: Warehouse }`
- `POST /warehouses` `{ code, name, address?, is_active? }` → 201
- `PUT /warehouses/{code}` same fields. Changing `code` is 409 once it has movements.
- `DELETE /warehouses/{code}` → 204; **409** if it has movements.

`Warehouse = { id, code, name, address, is_active, quantity_on_hand, stock_value, has_movements }`

Receipts and transfers **into** an inactive warehouse are rejected with 422.

## Suppliers — view: suppliers.view, write: suppliers.manage

- `GET /suppliers?search=&page=` → paginated (25/page); search matches code, name, email, phone
- `GET /suppliers/{id}` → `{ data: Supplier }`
- `POST /suppliers` `{ code, name, phone?, email?, address? }` → 201
- `PUT /suppliers/{id}` same fields
- `DELETE /suppliers/{id}` → 204; **409** if it has receipts

`Supplier = { id, code, name, phone, email, address, receipts_count, total_received ("0.00") }`

`POST /stock/receipts` accepts optional `supplier` (supplier **code**). Movements gain `supplier: { code, name } | null`, and `GET /stock/movements` accepts `?supplier=CODE`.

## Chart of accounts — view: accounts.view, write: accounts.manage

- `GET /accounts` → `{ data: Account[] }` flat, ordered by code (the client builds the tree from `parent_code`)
- `POST /accounts` `{ code, name, type: asset|liability|equity|revenue|expense, parent_code? }` → 201. A parent must have the same type.
- `PUT /accounts/{code}` same fields. `code` and `type` cannot change once the account has journal lines (409). A parent cannot be the account itself or one of its descendants (422).
- `DELETE /accounts/{code}` → 204; **409** if it has journal lines, has child accounts, or is a system posting account (config/accounting.php).

`Account = { id, code, name, type, parent_code, debit, credit, balance, is_system, has_entries, children_count }` (money as strings; balance on the normal side)

## Purchase orders — view: purchases.view, write: purchases.manage, receive: stock.receive

- `GET /purchase-orders?status=open|received|cancelled` → paginated `{ data: PurchaseOrder[], links, meta }`
- `POST /purchase-orders` `{ supplier, warehouse, notes?, lines: [{ sku, quantity, unit_cost }] }` → 201. Codes of an active warehouse and active products; a product appears once.
- `POST /purchase-orders/{id}/receive` → the order. Books one receipt per line, all or none, with the order number as reference. **409** if it is not open.
- `POST /purchase-orders/{id}/cancel` → the order. **409** if it is not open.

`PurchaseOrder = { id, number, status, supplier: { code, name }, warehouse, ordered_on, received_at, notes, lines: [{ sku, name, unit, quantity, unit_cost, total }], total }`

## Stock reports — reports.view

- `GET /reports/buying-needs?supplier=` → `{ data: [{ sku, name, unit, on_hand, on_order, reorder_level, per_week, days_left, suggested, supplier, unit_cost }] }`, the most urgent first. `days_left` is null when nothing goes out.
- `GET /reports/abc` → `{ data: { rows: [{ sku, name, unit, quantity, value, share, cumulative, class }], classes: [{ class, products, share }], total_value } }`, over the last year
- `GET /reports/stock-ageing` → `{ data: { ages, rows: [{ sku, name, values, oldest_days }], totals } }`: one value per age group
- `GET /reports/value-by-month` → `{ data: [{ month, in, out, value }] }`, six months, oldest first

## Low stock — reports.view

- `GET /reports/low-stock` → `{ data: [{ sku, name, unit, quantity_on_hand, reorder_level }] }` (active products with reorder_level > 0 and quantity_on_hand <= reorder_level)
