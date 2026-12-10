# Inventory Phase 3 — Stock Ledger, Purchase and Batch Management Design

**Status:** IMPLEMENTED ON `main` — Purchase workflow locally verified; exact-head CI and local build/format checks green (2026-12-09)  
**Workstream:** Inventory Initiative (separate from official Kisan Khata roadmap numbering)  
**Baseline:** Inventory Phase 1 audit and Phase 2 Product Master on `main`  
**Date:** 2026-12-07

## 1. Purpose and scope

Phase 3 introduces the inventory stock foundation: Opening Stock, Purchase/Stock In, batch records, immutable stock movements, FEFO-ready batch balances, low-stock and expiry alerts, tenant-safe authorization, and concurrency protection.

### Included
- Shop-scoped supplier identity, optional on a Purchase.
- Draft and Posted Purchase documents with multiple Product lines and batch/lot details.
- Purchase GST capture (CGST/SGST/IGST), shop-default and per-Purchase ITC eligibility, invoice totals and ITC-aware inventory cost layers.
- Multiple batches per Product and multiple Products per document.
- Opening Stock documents, supporting multiple documents per Shop.
- Batch quantity, remaining quantity, unit cost, received date, manufacturing date and expiry date.
- Immutable stock movement ledger and a reconciled current-balance projection.
- FEFO eligibility and deterministic allocation contract for future stock-out operations.
- Shop Default and Product-specific expiry-alert days.
- Low-stock and expiry alert queries.
- Authorization, audit, idempotency, tenant isolation, locking and automated test contracts.

### Explicitly excluded
- Product selection or stock deduction in the existing Sale form (Inventory Phase 4).
- Camera/mobile/laptop scanning (Phase 5).
- Customer/Supplier returns, manual adjustments, damaged/expired write-offs and old Sale revision (Phase 6).
- Inventory reporting screens beyond the minimum stock/expiry alert surfaces required by this phase (Phase 7).
- Supplier payable accounts, supplier Payments, purchase accounting, landed-cost allocation and Financial ledger integration. GST capture and ITC-aware inventory costing are included, but do not create supplier payables or Financial ledger entries.
- Any change to Customer balances, Sales amounts, Payments, Payment allocations, financial ledger, late-fee/interest calculations or settlements.
- Production migration, backfill, deployment or release.

## 2. Domain and source-of-truth boundaries

Inventory remains a dedicated domain under `App\\Modules\\Inventory`. Financial remains authoritative for Customer Sales, Payments, allocations, ledger entries, late fees and balance projections.

- Purchase posting changes Inventory stock only.
- Opening Stock changes Inventory stock only.
- Batch cost is inventory valuation metadata only.
- Stock movements are never Financial ledger entries or Payment allocations.
- No Phase 3 operation may create a Customer Payment or mutate a Customer account.
- Existing amount-based Sale API and Sale posting behavior remain unchanged.

The immutable `stock_movements` table is the stock quantity source of truth. Batch remaining quantity and any product-level aggregate are projections maintained in the same database transaction. Reconciliation must be able to recompute each batch balance from its movement history and detect projection drift.

## 3. Approved business rules

| Area | Rule |
|---|---|
| Stock quantity precision | `DECIMAL(18,3)`; values beyond three fractional places are rejected, not silently rounded |
| Batch unit cost | Per Product Unit, `DECIMAL(18,4)`; non-negative |
| Expiry requirement | If Product.expiry_applicable is true, every newly received Batch requires an expiry date |
| Expiry boundary | Batch remains valid through its expiry date in the Shop timezone; it is expired starting the following local calendar day |
| FEFO | Earliest expiry date, then earliest received timestamp/date, then lowest Batch ID |
| No-expiry batches | Eligible after all dated, non-expired batches for stock-out allocation; this fallback is deterministic |
| Negative stock | Reject the complete stock-out operation if eligible quantity is insufficient; no partial commit |
| Purchase states | Draft and Posted; Draft does not affect stock; Posted is immutable |
| Supplier | Optional; supplier payable/accounting and supplier Payments are excluded |
| Opening Stock | Multiple documents per Shop are allowed; a specific Product-Batch may receive its Opening Stock only once |
| Low-stock threshold | Alert when non-expired available quantity is less than or equal to Product.minimum_stock_qty |
| Expiry alert | Shop default plus optional Product-specific override; initial Shop default is 30 days |
| Permissions | Owner/Manager may create and post Opening Stock and Purchase; Staff is view-only for stock, purchases and alerts |
| Corrections | Posted records are not edited/deleted; correction requires a separately audited compensating movement/workflow (manual adjustment UX is Phase 6) |

## 4. Expiry alert configuration

### Shop default

Add a shop-scoped Inventory Settings record (one row per Shop) with:
- `shop_id` unique and tenant-safe.
- `default_expiry_alert_days` unsigned positive integer, default `30`.
- actor/timestamps consistent with existing audit conventions.

The value is configurable by Owner/Manager. Validate `default_expiry_alert_days` within the inclusive range 1–3650.

### Product override

Add nullable `products.expiry_alert_days`:
- `NULL` means inherit the Shop default.
- Integer from 1 through 3650 means use this Product-specific alert window.
- Product UI should expose “Shop Default” or “Custom Days”.
- The effective value is computed at read time; do not copy the Shop default onto each Product.

Effective window:

`effective_days = product.expiry_alert_days ?? inventory_settings.default_expiry_alert_days`

Changing the Shop default therefore affects only Products inheriting the default. Custom Product settings remain unchanged.

Expiry alerts are informational only. They do not extend batch validity. Expired batches remain ineligible for normal stock-out regardless of alert configuration.

Alert classification uses the Shop's local calendar date:
- Expired: expiry date is before today's Shop-local date.
- Expiring soon: expiry date is from today through today + effective alert days, inclusive.
- Safe: expiry date is later than that window.
- Products with expiry not applicable may still have a batch expiry date if captured, but the Product's applicability rule governs whether a date is mandatory.

## 5. Logical data model

Names are proposed logical names; final Laravel migration names and column conventions must match the repository. Every tenant-owned table carries `shop_id`, a composite unique key `(shop_id, id)`, and composite foreign keys for tenant-owned references. Use InnoDB and explicit indexes.

### 5.1 `suppliers`
- `id, shop_id, name, is_active, created_by, updated_by, timestamps` (minimal approved schema; phone and notes are intentionally omitted).
- Supplier is optional on Purchase.
- No balances, credit terms, supplier payment, or payable ledger in Phase 3.
- Deactivation must not erase historical Purchase references.

### 5.2 `inventory_settings`
- `id, shop_id, default_expiry_alert_days, created_by, updated_by, timestamps`.
- Unique `shop_id`; provision default 30 days when a Shop first uses Inventory settings.
- All reads resolve settings for CurrentShop; client-supplied shop IDs are ignored.

### 5.3 `purchases`
- `id, shop_id, supplier_id nullable, document_number, purchase_date, status, notes nullable, itc_eligible, itc_eligible_snapshot, taxable_total, cgst_total, sgst_total, igst_total, invoice_total, invoice_total_manual, posted_at nullable, posted_by nullable, created_by, updated_by, timestamps`.
- Status: `draft` or `posted`.
- Document number unique per Shop.
- Draft may be edited by authorized Owner/Manager.
- Posting is a one-way state transition; posted header and lines are immutable.
- No total amount is posted to Financial. A display-only purchase value may be derived from quantity × unit cost.

### 5.4 `purchase_items`
- `id, shop_id, purchase_id, product_id, batch_id nullable until posting, batch_code nullable, quantity DECIMAL(18,3), unit_cost DECIMAL(18,4), taxable_amount DECIMAL(18,2), cgst_rate/amount, sgst_rate/amount, igst_rate/amount, manufacturing_date nullable, expiry_date nullable, timestamps`.
- A Purchase may contain multiple lines and Products.
- A Product may occur on multiple lines only when the lines represent distinct batches; duplicate same-batch lines should be consolidated or rejected.
- Product Unit is read from Product Master at entry/posting time; no unit conversion is supported in Phase 3.
- Quantity must be greater than zero; unit cost may be zero but must not be negative.
- For expiry-applicable Products, expiry date is required.

### 5.5 `opening_stock_documents` and `opening_stock_items`
- Header: `id, shop_id, document_number, stock_date, status, notes nullable, posted_at, posted_by, created_by, timestamps`.
- Item: `id, shop_id, opening_stock_document_id, product_id, batch_id nullable until posting, batch_code nullable, quantity DECIMAL(18,3), unit_cost DECIMAL(18,4), manufacturing_date nullable, expiry_date nullable, timestamps`.
- Multiple documents per Shop are permitted.
- Each item creates or references one concrete Product-Batch identity. Opening quantity is accepted once for that batch identity; a later receipt for the same batch is a separate receipt movement, not a second opening entry.
- Draft does not affect stock. Posted document and items are immutable.
- Opening Stock is an Inventory baseline event, not a Customer balance or Financial opening balance.

### 5.6 `product_batches`
- `id, shop_id, product_id, batch_code nullable, received_at, manufacturing_date nullable, expiry_date nullable, unit_cost DECIMAL(18,4), created_from_type, created_from_id, created_from_line_id, created_by, timestamps`.
- A Batch belongs to exactly one Product and one Shop.
- Batch identity must be stable. For a manufacturer batch code, trim leading/trailing whitespace only; preserve case and all remaining characters. Enforce case-sensitive uniqueness for the resulting Product + batch code within the Shop. The same code may be used by a different Product. If the trimmed code is empty or no manufacturer code is supplied, assign an internal generated batch identifier.
- A Batch is created only as part of posting an Opening Stock or Purchase receipt.
- Batch metadata is not silently rewritten after posting; corrections use compensating/audited records.
- Product Unit is inherited from Product Master; changing a Product Unit is blocked once any stock movement exists for that Product.

### 5.7 `stock_movements`
- `id, shop_id, product_id, batch_id, movement_type, direction, quantity DECIMAL(18,3), effective_at, source_type, source_id, source_line_id, idempotency_key, actor_id, metadata JSON nullable, created_at`.
- Quantity is always positive; direction is `in` or `out`.
- Phase 3 movement types include `opening_stock_in` and `purchase_in`. Reserve future types for Phase 4/6 without implementing their workflows now.
- Source references identify the originating posted document line. Unique source-line/movement-type constraints prevent duplicate posting.
- Movement rows are append-only: no update/delete. Corrections are new compensating movements with explicit source/reason in a later approved workflow.
- Add indexes for `(shop_id, product_id, effective_at, id)`, `(shop_id, batch_id, effective_at, id)`, and source/idempotency lookup.
- Do not rely on polymorphic references alone for tenant safety; validate source ownership in the application transaction and use concrete foreign keys where practical.

### 5.8 Balance projections
- `product_batches.remaining_qty DECIMAL(18,3)` may be maintained as a locked projection, or use a dedicated `stock_balances` table keyed by `(shop_id, batch_id)`.
- One projection strategy must be selected during implementation; do not maintain duplicate competing balances.
- Update projection in the same transaction as the movement insert.
- Reconciliation formula per batch: `opening + SUM(in movements) - SUM(out movements) = remaining quantity`.
- Product available quantity is derived from non-expired batch balances; never treat the projection as more authoritative than movement history.

## 6. Posting workflows

### 6.1 Purchase
1. Owner/Manager creates a Draft Purchase and adds one or more Product/batch lines.
2. Validate CurrentShop, active Product, current Product Unit, quantity precision, non-negative cost, batch identity and expiry rules.
3. Posting request carries an idempotency key.
4. Begin DB transaction; lock affected Product rows in ascending ID order.
5. Revalidate Product activity, Unit, expiry applicability and all line values under lock.
6. Create or resolve Batch identities; insert one `purchase_in` movement per posted line.
7. Update batch balance projection in the same transaction.
8. Mark Purchase and all lines Posted with actor/time; append audit event; commit.
9. Any failure rolls back the document state, batches, movements, balances and audit event together.

### 6.2 Opening Stock
The same transactional posting pattern applies, with `opening_stock_in` as the movement type. The application must enforce one opening event for each Product-Batch identity. Multiple Opening Stock documents are allowed for distinct batches. A later quantity correction is not a second Opening Stock entry; it requires a separately approved Stock Adjustment workflow.

### 6.3 Draft and Posted rules
- Drafts may be edited or discarded by Owner/Manager, with audit for meaningful changes.
- Only Draft can transition to Posted.
- A repeated Post request with the same idempotency key returns the original result and creates no additional movement.
- A second distinct Post request against an already Posted document is rejected as a state conflict.
- Posted headers, lines, batch receipt facts and movements are immutable.

## 7. FEFO and stock availability contract

Phase 3 establishes the reusable batch eligibility/allocation service contract; Phase 4 will invoke it when Sale product lines are integrated.

Eligible batches for a Product:
1. Belong to CurrentShop and requested Product.
2. Have positive remaining quantity.
3. Are not expired as of Shop-local date.
4. Are ordered by expiry date ascending, then received timestamp ascending, then Batch ID ascending.
5. Batches without expiry date sort after dated, non-expired batches.

Allocation accepts Product + requested quantity and returns an ordered list of batch/quantity slices. It must not mutate stock unless invoked inside a later approved stock-out transaction. If aggregate eligible quantity is insufficient, return a domain-level insufficient-stock result and make no changes. Multi-product allocation must be deterministic and all-or-nothing.

## 8. Low-stock and expiry alert queries

- Low-stock quantity = sum of positive remaining quantities from non-expired batches for the Product.
- If Product.minimum_stock_qty is NULL, no low-stock alert is generated.
- Alert when available quantity is less than or equal to the configured threshold.
- Expiry alert is batch-specific and uses Product override or Shop default.
- Alert queries are strictly shop-scoped and must exclude inactive Products from future Sale selection; whether inactive Products remain visible in historical stock/alert screens must preserve audit visibility.
- Alerts are derived/read-only; they do not create stock movements.

## 9. Permissions and audit

| Action | Owner | Manager | Staff |
|---|---:|---:|---:|
| View Products, batches, stock and alerts | Yes | Yes | Yes |
| View Purchase / Opening Stock history | Yes | Yes | Yes |
| Create/edit Draft Purchase | Yes | Yes | No |
| Post Purchase | Yes | Yes | No |
| Create/edit Draft Opening Stock | Yes | Yes | No |
| Post Opening Stock | Yes | Yes | No |
| Manage Inventory Settings | Yes | Yes | No |
| Manage Suppliers | Yes | Yes | No |

All writes derive `shop_id` from CurrentShop. Every route and service validates actor role and ownership; hidden UI controls are not authorization. Audit records include actor, Shop, action, entity, before/after values or event metadata, reason where applicable, and timestamp. Stock movement history is append-only.

## 10. Transaction safety, lock order and idempotency

- Use MySQL 8.4 / InnoDB transactions.
- For multi-Product documents, lock Product rows in ascending Product ID order.
- Then lock existing Batch rows in deterministic FEFO order (expiry, received_at, ID) when allocating stock out.
- Do not lock Customer or CustomerAccount during Phase 3; no Financial service is called.
- All stock mutations, movement inserts, projection updates, document state transitions and audit writes commit or roll back together.
- Implement Inventory-specific idempotency; do not expand or alter Financial IdempotencyService allowlists as a shortcut.
- Retry only recognized deadlock/serialization failures with a bounded retry count consistent with repository conventions.
- Validate quantity precision before persistence; never round a quantity silently.
- Database constraints must enforce positive movement quantity, valid direction/status and tenant-safe foreign keys wherever supported by MySQL 8.4.
- Avoid inconsistent lock ordering between Purchase/Opening Stock posting and future Sale stock-out. Phase 4 must reuse the same Product-first ordering and document cross-domain lock order before code changes.

## 11. Product Master lifecycle guards

- Product Unit cannot change after the Product has any stock movement/batch history; no unit conversion is in scope.
- Product deactivation must not erase stock. A Product with positive stock cannot be deactivated until a separately approved stock disposition workflow exists; until then, block deactivation and explain why.
- Turning Expiry Applicable ON requires all existing batches to have expiry dates; otherwise block and direct the operator to resolve them through an approved correction path.
- Turning Expiry Applicable OFF does not delete existing expiry dates; expiry-based sale eligibility remains enforced for batches that carry an expiry date.
- A Product with stock cannot be hard-deleted.
- Product-specific expiry alert days can be changed without changing batch validity or movement history.

## 12. API contract outline

Exact route names follow current API conventions during implementation. Proposed operations:

| Operation | Method | Contract |
|---|---|---|
| Inventory settings read/update | GET / PATCH | Return Shop default; Owner/Manager may update positive day count |
| Supplier directory/manage | GET / POST / PATCH | Shop-scoped; Owner/Manager writes |
| Purchase directory/create | GET / POST | Paginated, searchable; create Draft |
| Purchase detail/update | GET / PATCH | Draft only; tenant-scoped |
| Purchase post | POST | Idempotency key; atomic stock-in |
| Opening Stock directory/create | GET / POST | Create Draft document |
| Opening Stock detail/update | GET / PATCH | Draft only |
| Opening Stock post | POST | Idempotency key; one opening per Product-Batch |
| Batch directory/detail | GET | Shop-scoped; filters by Product, expiry and availability |
| Stock availability | GET | Available, expired and total quantities clearly distinguished |
| Low-stock alerts | GET | Threshold and non-expired quantity |
| Expiry alerts | GET | Expired / expiring-soon / safe classification |
| Stock reconciliation | GET | Read-only discrepancy report; no automatic repair |

All list endpoints require pagination and server-side search/filtering. All write endpoints validate role, tenant ownership, state transition and idempotency. API response quantities use decimal strings to avoid floating-point ambiguity.

## 13. Test and acceptance plan

### Schema and tenant integrity
- Every tenant-owned table has shop-scoped unique/FK constraints.
- Cross-Shop Supplier, Product, Purchase, Batch and source references are rejected.
- MySQL 8.4 migration tests verify InnoDB, decimal precision, check constraints and indexes.

### Purchase and Opening Stock
- Draft creation/edit does not affect stock.
- Posting adds exactly the line quantity to the correct batch.
- Multiple products and batches post atomically.
- Invalid line or failure injection rolls back document, batch, movement, projection and audit.
- Multiple Opening Stock documents work for distinct Product-Batch identities.
- Duplicate Opening Stock for the same Product-Batch is rejected.
- Posted document edit/delete and duplicate posting are rejected.
- Repeated same idempotency key does not duplicate movements.

### Batch, expiry and FEFO
- Expiry-required Product rejects missing expiry.
- Expiry date is valid through Shop-local expiry date and expired the following day.
- FEFO order and tie-breakers are deterministic.
- Expired batches are excluded; no-expiry batches follow dated eligible batches.
- Partial-batch allocation spans batches correctly.
- Insufficient stock rejects the complete allocation with no partial mutation.
- Shop timezone boundaries are tested.

### Alerts and Product guards
- Shop default starts at 30 days.
- Product NULL override inherits Shop default.
- Product custom days override Shop default.
- Changing Shop default affects inherited Products only.
- Low-stock threshold uses non-expired available quantity and <= comparison.
- Product Unit change, deactivation and Expiry Applicable transitions obey stock-history guards.

### Authorization, concurrency and reconciliation
- Staff can read but cannot create/edit/post/manage settings/suppliers.
- Owner/Manager can perform permitted operations.
- Cross-Shop access returns safe denial/not-found behavior.
- Concurrent posting of same document cannot duplicate stock.
- Concurrent receipts and future stock-outs cannot produce negative balances.
- Multi-Product operations use deterministic Product lock order.
- Movement sum reconciles to batch projection; deliberate projection corruption is detected.
- All inventory tests run against MySQL 8.4, not SQLite-only substitutes.

## 14. Implementation sequence proposal

1. Migration/model foundation: settings, suppliers, purchase/opening documents and lines, batches, movements and chosen balance projection.
2. Domain services: quantity validation, batch identity, movement writer, inventory idempotency and audit.
3. Purchase Draft/Post workflow.
4. Opening Stock Draft/Post workflow.
5. Read APIs: batches, available stock, low-stock and expiry alerts.
6. FEFO eligibility/allocation service contract (no Sale integration).
7. Reconciliation command/read API and MySQL concurrency tests.
8. UI, pagination, filters, responsive states and browser acceptance.
9. Documentation/status closeout and CI acceptance.

## 15. Final technical decisions and remaining implementation planning

The Product Owner has explicitly approved the following final technical decisions:

1. **Batch balance projection:** use `product_batches.remaining_qty DECIMAL(18,3)`; movement history remains the source of truth. Update both atomically. Do not add a separate `stock_balances` table.
2. **Manufacturer batch code:** trim leading/trailing whitespace only; preserve case and remaining characters; enforce case-sensitive uniqueness within the same Product and Shop. The same code may appear on a different Product. Blank/missing manufacturer codes receive an internal generated batch identifier.
3. **Document numbers:** Purchase uses `PUR-YYYY-000001`; Opening Stock uses `OPN-YYYY-000001`. Sequences are separate per Shop, document type and calendar year. Generated numbers are immutable.
4. **Expiry alert days:** valid inclusive range is 1–3650 days. Shop default starts at 30 days; Product `NULL` inherits the Shop default.
5. **Purchase unit cost:** zero is allowed; negative values are rejected. Cost precision remains `DECIMAL(18,4)` per Product Unit.

## 16. Implementation record and closeout

The approved Phase 3 foundation is implemented on `main`:

- MySQL migration, tenant-safe schema, Eloquent models and append-only stock movement protections.
- Purchase and Opening Stock Draft/Post APIs, immutable posted records, transactional posting and idempotent replay.
- Product batch identity, received quantity projections, FEFO eligibility/allocation, expiry and low-stock alerts.
- Shop/Product expiry alert settings, stock ledger reconciliation, Supplier directory and audit events.
- Owner/Manager write access and Staff read-only access.
- Inventory workspace for documents, batches, movements, alerts, settings, reconciliation and suppliers.

Implementation choices confirmed in code:
- Supplier schema is intentionally minimal: name and active state only; no phone/notes, payables or supplier payments.
- `product_batches.remaining_qty` is the sole balance projection; immutable movements remain authoritative.
- Document numbering uses per-Shop, per-type, per-year sequences.
- Purchase supplier selection accepts only active Suppliers from CurrentShop; deactivated Supplier references remain visible in posted Purchase history.

Closeout acceptance still requires:
1. Supplier lifecycle, Staff read-only, audit, cross-Shop isolation and historical Purchase reference regression tests.
2. Final CI success on the exact resulting `main` commit.
3. Manual browser smoke verification of the Inventory workspace and responsive interactions.

Phase 4 Sale integration, Phase 5 camera/barcode scanning, Phase 6 returns/adjustments/write-offs and Phase 7 reporting remain out of scope. No Financial ledger, Customer balance, Payment, allocation, or late-fee/interest behavior is changed by Phase 3.


## 17. As-built GST/ITC behavior and Purchase workflow verification (2026-12-09)

### GST and ITC decisions implemented

- Inventory Settings stores a Shop-level default ITC eligibility choice. A Purchase records its own eligibility choice, allowing an authorized Owner/Manager to override the Shop default for that document.
- Purchase lines retain taxable amount and CGST, SGST and IGST rates/amounts. Purchase header retains taxable total, tax totals and invoice total. The invoice total is calculated from taxable value plus tax unless the operator explicitly marks and enters a manual invoice total.
- Taxable line value is quantity × entered base unit cost, rounded to two decimal places using decimal arithmetic and HALF_UP. GST amounts are calculated from the taxable line value and their respective rates.
- When ITC is eligible, inventory unit cost remains the base unit cost because eligible input tax is not part of inventory cost. When ITC is not eligible, the line's GST is allocated per unit and added to inventory unit cost.
- The ITC eligibility value is snapshotted when the Purchase is posted. A later change to the Shop default does not revalue or rewrite a previously posted Purchase or its batch cost.
- A Product + manufacturer batch identity may have separate batch cost layers when the resulting inventory unit costs differ. Batch cost-layer uniqueness includes unit cost; the same manufacturer batch code can therefore be represented at distinct inventory costs without merging unlike costs.
- GST capture and ITC treatment affect Inventory valuation only. They do not create Supplier Payables, Supplier Payments, Customer ledger entries, Customer balances, Payment allocations, late fees or interest entries.
- The implementation migration is `2026_12_08_000001_add_purchase_gst_itc_and_cost_layers.php`; the manual invoice-total flag is added by `2026_12_08_000002_add_manual_invoice_total_flag.php`.

### Purchase workflow verification

- Product Owner confirmed on 2026-12-09 that the local Purchase workflow is verified, including the previously reported new-purchase save path after applying the pending GST/ITC migration.
- The missing local `purchases.itc_eligible` column was caused by the pending migration, not a frontend/Pint defect. Running the normal `php artisan migrate` applied the schema change; no fresh/rollback migration was used.
- Local verification evidence supplied by Product Owner: Vite production build passed; Pint passed all 280 files; `php artisan optimize:clear` completed; Purchase workflow subsequently confirmed working.
- Exact current `main` baseline at verification: `276a0bd7b863ac0a854ad1ff1891419210f8215f`; GitHub Laravel CI run [48305419224](https://github.com/thecoderway/kisan-khata/actions/runs/48305419224) completed successfully.
- This is local development verification only. It does not claim production migration, deployment or release.

### Inventory workspace usability closeout

- Initial workspace opens on **चेतावनियाँ**.
- Navigation order is: चेतावनियाँ, उपलब्ध स्टॉक, खरीद, ओपनिंग स्टॉक, स्टॉक हिसाब, स्टॉक मिलान, सप्लायर, सेटिंग.
- Available-stock filters use shopkeeper-facing labels/help text for expiry and stock status; Inventory Settings are grouped into readable sections.
- Purchase Register displays Supplier; Opening Stock Register intentionally has no Supplier column or Supplier field.
- Batch details expand inline beneath the corresponding Product row; the detail table has explicit readable contrast.
- These are presentation/workspace changes only; stock calculations, GST/ITC formulas, FEFO ordering, APIs and Financial rules are not changed by the usability refinements.

### Next workstream gate

Inventory Phase 4 — Existing Sale Form Integration is the next planned scope. Begin with a read-only audit of current Sale form/API/posting/revision behavior, Product availability API, FEFO service, stock movement transaction/lock order, authorization and tenant constraints. Produce a gap matrix and implementation/test plan before changing code. Do not alter existing amount-only Sale behavior, Customer balances, Payments, FIFO allocation or late-fee/interest rules without separate explicit Product Owner approval.


## 18. Phase 3 as-built closeout and Phase 4 integration note (2026-12-10)

This section supersedes the earlier prospective statements in this design that Phase 4 Sale integration remains out of scope or that Phase 3 closeout is still awaiting implementation. Those statements described the design-time gate before implementation.

**Inventory Phase 3 status: COMPLETE / accepted for delivered scope.** The Opening Stock, Purchase, batch, immutable stock movement, FEFO, expiry/low-stock alert, reconciliation, supplier and GST/ITC inventory-valuation workflows described above are implemented on `main`. The Product Owner confirmed the local Purchase workflow.

**Inventory Phase 4 status: COMPLETE / Product Owner accepted 2026-12-10.** The existing Sale form supports optional Product lines while preserving amount-only Sales. Product totals and discounted final amount behavior, FEFO stock deduction, controlled Product-line Sale Revision and compensating Stock Return / additional FEFO Stock Out are implemented. Original movements and Sale item snapshots remain preserved. Product-only inventory revisions do not redefine Customer balances, Payments, FIFO allocations, late fees or interest.

**Verification:** Exact-head GitHub Actions CI run [48517677564](https://github.com/thecoderway/kisan-khata/actions/runs/48517677564) passed on `9b9de2549309aca2a22e46ed973d3d34a339defc`, including PHP formatting, frontend unit tests/build, MySQL row-lock integration and the remaining Laravel suite. Product Owner confirmed manual Phase 4 testing works correctly. No production deployment or release is claimed.

**Phase 5 approval gate:** Mobile/Laptop Barcode Scanner remains NOT STARTED and NOT AUTHORIZED. No scanner implementation, camera permissions, scanning dependency, migration or implementation branch may begin until explicit Product Owner permission is received.
