# Phase 7A — Inventory Reports: Read-Only Data Contracts

**Status:** Approved specification baseline  
**Base commit:** `15e5aca55af4c9221f0e650dcf0d374e81b7fe24`  
**Scope:** Screen-only Inventory Reports; no CSV, Excel, PDF or print export.

## 1. Purpose and boundaries

Create a report-centric, read-only workspace over existing Inventory records. Reports must not create, update, delete, post, reverse, or repair inventory or financial records. No migrations or changes to the Financial Engine are part of this phase unless a concrete source-data defect is discovered and separately approved.

The reports are projections of persisted records. `StockMovement` is the authoritative immutable stock movement history. Current batch balances remain useful for current-stock snapshots, but must not replace movement history in movement reports.

## 2. Shared contract

### Tenant and authorization
- Resolve the shop from authenticated `CurrentShop` / tenant middleware; never trust a request `shop_id`.
- All primary queries and relationship joins must remain within the current shop.
- Reuse the existing Inventory read permission (`Gate::authorize('viewAny', Product::class)`) for report reads unless the existing policy explicitly differentiates access.
- Report navigation visibility is not a security boundary; every API endpoint must authorize independently.
- No creator-only filtering: reports are shop-wide.
- Staff may view read-only reports wherever the existing Inventory view permission allows; only Owner/Manager write actions remain outside this workspace.

### Dates, search and pagination
- Date query parameters are ISO calendar dates (`YYYY-MM-DD`), inclusive for both `from` and `to`.
- Reject `from > to`; apply date filters in the shop's timezone where timestamps are involved.
- Text search is trimmed, bounded, case-insensitive where supported by the database collation, and limited to fields named by each report contract.
- Standard page sizes: 10, 20, 50, 100; default 20. Stable ordering always includes a unique ID tie-breaker.
- Filters and pagination are applied server-side. Summary aggregates are calculated over the entire filtered result set, never just the current page.
- Empty result sets return a valid empty page and zero-valued summaries.
- Monetary values remain decimal strings (2 fractional digits); quantities retain the product's supported 3-decimal precision. Do not use PHP floats for arithmetic.

### UI
- Add a dedicated Inventory Reports entry/workspace using existing Tabler components and app layout.
- Shared controls: date range where relevant, product/supplier/status/type filters where applicable, search, page size and pagination.
- Summary cards reflect the currently applied filters and refresh with the table.
- All tables have explicit empty states and loading/error feedback.
- Report pages are read-only: no create/edit/post/delete buttons or mutation forms.

## 3. Report definitions

### 3.1 Product & Stock Summary
**Grain:** one row per product in the current shop, including inactive products unless the user selects an explicit status filter.

**Source:** `Product`, its unit, and eligible `ProductBatch.remaining_qty` values. Available stock excludes zero/negative remaining quantities and batches expired as of shop-local today, matching the current product-stock summary semantics.

**Columns:** Product, unit, available quantity, minimum stock, stock status (Low / Adequate / Not configured), product status.

**Filters:** product-name/code search; product status (Active / Inactive / All); low-stock-only toggle.

**Summary:** product count, total available quantity only where aggregation is meaningful by unit; low-stock product count. Do not sum unlike units into one grand quantity.

**Implementation note:** existing `productStockSummary()` has no pagination, search or filters. Extend its read contract or introduce a report query service; preserve its existing consumer compatibility.

### 3.2 Batch-wise Stock
**Grain:** one row per product batch.

**Source:** `ProductBatch` with same-shop Product and Unit.

**Columns:** Product, batch code, received date, manufacturing date, expiry date, remaining quantity, unit, unit cost, expiry state.

**Filters:** product, product search, availability (Available / All), expiry (Active / Expired / Expiring soon / All).

**Summary:** batch count, positive-quantity batch count, expired batch count, expiring-soon batch count. Quantity totals must be grouped by unit; do not combine unlike units.

**Ordering:** product name, dated expiry first (null expiry last), expiry date, received date, batch ID.

### 3.3 Low Stock Report
**Grain:** one row per product configured with a minimum stock threshold and whose eligible available quantity is less than or equal to that threshold.

**Source:** existing `InventoryAlertQueryService::lowStockAlerts()` calculation.

**Columns:** Product, unit, available quantity, minimum stock, shortage quantity (minimum minus available; never negative).

**Filters:** product search; optional product status.

**Summary:** low-stock product count; counts grouped by unit. Do not sum mixed units.

**Note:** preserve current alert semantics, including equality as low stock.

### 3.4 Expiry Report
**Grain:** one row per positive-stock batch that is expired or within its effective alert window.

**Source:** existing `InventoryAlertQueryService::expiryAlerts()`; respect per-product expiry alert days and shop default.

**Columns:** Product, batch, expiry date, remaining quantity, unit, state (Expired / Expiring soon), days until expiry, effective alert days.

**Filters:** product search, state, expiry date range, product.

**Summary:** expired batch count and quantity by unit; expiring-soon batch count and quantity by unit. No combined quantity across unlike units.

### 3.5 Purchase Register
**Grain:** one row per Purchase document; include Draft and Posted records, with status explicit.

**Source:** `Purchase` and persisted supplier snapshot/relationship, item count and invoice total.

**Columns:** document number, purchase date, supplier, status, item count, invoice total, ITC eligibility, creator, poster/post date where available.

**Filters:** inclusive purchase-date range, supplier, status, search by document number or supplier.

**Summary:** document count, posted purchase count, draft count, invoice total. Invoice totals are shown as persisted; do not recompute tax or alter purchase values.

**Important:** drafts are not posted stock. The report must clearly distinguish them; stock movement totals only include posted movements.

### 3.6 Stock Movement Register
**Grain:** one row per immutable `StockMovement`.

**Source:** `StockMovement`, joined to same-shop Product, Batch and actor.

**Columns:** effective date/time, product, batch, movement type, direction, quantity, source document reference, actor.

**Filters:** inclusive effective-date range in shop timezone, product, batch, movement type, direction, search across product/batch/source reference.

**Summary:** movement count; inward and outward quantities grouped by unit and movement type. Net quantity is only calculated within the same product/unit grouping.

**Movement types:** opening stock in, purchase in, sale out, customer return in, supplier return out, adjustment in/out, damage out, expiry out.

**Ordering:** effective timestamp descending, then movement ID descending.

### 3.7 Customer & Supplier Return Register
**Grain:** one row per posted return document; draft documents may be shown only if the status filter explicitly includes Draft.

**Sources:** `CustomerReturn` and `InventorySupplierReturnDocument`.

**Customer return columns:** return number/date, sale number/date, customer, return amount, cash refund amount, credit adjustment amount, status, item count, total returned quantity.

**Customer return filters:** return-date range, customer, sale, status, search by return/sale number or customer.

**Supplier return columns:** document number/date, supplier snapshot, status, item count, total returned quantity, linked purchase references.

**Supplier return filters:** return-date range, supplier, status, search by return/purchase reference or supplier.

**Summary:** document count, returned quantity grouped by unit; customer returns additionally show return amount, cash refund and credit adjustment totals. Supplier returns have no payable/payment/financial-ledger totals because supplier returns are stock-only.

**Important:** customer-return financial amounts are display-only facts from the return record; do not post or recalculate them. Supplier returns remain stock-only.

### 3.8 Adjustment & Damage / Expiry Write-off Register
**Grain:** one row per posted adjustment or write-off document; Draft may appear only when explicitly selected.

**Sources:** `InventoryAdjustmentDocument`, `InventoryWriteOffDocument`, and their items.

**Adjustment columns:** document number/date, reason, item count, total inward quantity and total outward quantity (grouped by unit), creator, poster.

**Write-off columns:** document number/date, type (Damage / Expiry), product, batch, quantity, reason, creator, poster.

**Filters:** date range, document type, reason/type where available, product search, status.

**Summary:** document count, inward/outward adjustment quantities by unit, damage quantity by unit, expiry quantity by unit.

**Important:** these are stock-only registers. Never create financial expense or ledger entries from report reads.

## 4. Existing API baseline and identified gaps

Existing routes are under authenticated Sanctum + tenant middleware:

- `GET /api/v1/inventory/product-stock-summary`
- `GET /api/v1/inventory/batches`
- `GET /api/v1/inventory/stock-movements`
- `GET /api/v1/inventory/alerts/low-stock`
- `GET /api/v1/inventory/alerts/expiry`
- `GET /api/v1/inventory/purchases`
- `GET /api/v1/inventory/supplier-returns`
- `GET /api/v1/inventory/adjustments`
- `GET /api/v1/inventory/write-offs`
- `GET /api/v1/customer-returns`

The existing APIs already authorize read access, but contracts are not yet report-complete:
- Product summary and alert endpoints currently return unpaginated collections without search/filter summary metadata.
- Batch endpoint supports product, availability, expiry and pagination, but not search or filtered summary metadata.
- Stock movements support product, batch, type, date range and pagination, but not text search or summary metadata.
- Purchases support status/date range and pagination, but not supplier/search/summary.
- Supplier returns support status and pagination only; date/supplier/search/summary are missing.
- Customer returns support sale/customer/date range and pagination; search/status/summary are missing.
- Adjustment and write-off registers support status and pagination; date/product/search/summary are missing.
- Existing stock workspace currently exposes operational panels rather than a dedicated report-centric workspace.

## 5. Delivery sequence

1. **7A — Contracts (this document):** report grain, source, columns, filters, summaries, tenant and UI rules.
2. **7B — Read APIs:** implement report query services/endpoints, filters, full-filter aggregates and stable pagination; add feature tests.
3. **7C — Screens:** dedicated read-only Tabler Inventory Reports workspace, responsive tables, summary cards and filters.
4. **7D — Acceptance:** tenant isolation, Staff read access, role checks, filter correctness, totals independent of pagination, empty states, Pint, full Laravel tests, frontend tests/build and GitHub CI.

## 6. Explicit exclusions

- CSV, Excel, PDF, print and download/export.
- Any stock, purchase, sale, return, adjustment, write-off or financial posting.
- Any Financial Engine, allocation, interest, customer balance or cash movement changes.
- Historical record rewriting, recalculation or repair.
- Cross-unit quantity aggregation.
