# Inventory Phase 1 — Existing Project Audit

**Status:** COMPLETE — read-only audit and architecture baseline verified on 2026-12-07  
**Workstream:** Inventory Initiative (separate from official Kisan Khata roadmap numbering)  
**Verified branch:** `main`  
**Verified commit:** `1a18ea7eff765904f0920fb88215a83d5279a037`  
**Scope:** Git/CI, database structure, Sales and Sale Revision/API, roles and tenant isolation, financial ledger/payment allocation/late-fee integration, and safe Inventory architecture.

## 1. Executive result

Inventory Phase 1 is complete. The audit identified the existing Financial module as the sole owner of posted Sales, Payments, customer account locking, ledger entries, payment allocation, interest/late-fee calculation and balance projections. The new Inventory module is separate and Product Master has been delivered without adding stock quantities or changing financial posting.

The safe implementation boundary is therefore:

- Inventory owns Products, Categories, Units, Barcodes, and future stock/purchase/batch/movement records.
- Financial owns posted Sale amount, Payment, allocation, ledger, interest/late-fee and customer balance projections.
- Product Master does not create or modify financial transactions.
- Sale/stock coordination is deferred to Inventory Phase 4 and must be designed as an atomic cross-domain workflow before implementation.

This document records the audited baseline and integration constraints; it does not authorize Phase 3 code, migrations or production operations.

## 2. Git, CI and repository state

| Check | Verified result |
|---|---|
| Main HEAD | `1a18ea7eff765904f0920fb88215a83d5279a037` |
| Latest main CI | Laravel CI run [47781739471](https://github.com/thecoderway/kisan-khata/actions/runs/47781739471) |
| CI result | Completed — success; job “Tests, formatting and frontend build” succeeded |
| Open pull requests | None at audit time |
| Local main synchronization | Product Owner supplied terminal output confirming clean `main`, synchronized to the same commit |
| Local migration/build | `migrate --force`: nothing to migrate; `optimize:clear`: completed; Vite build: succeeded |
| Main branch protection | GitHub API reports `protected=false`; required status checks are not enforced by branch protection |

CI success is evidence for the current committed code. It does not mean branch protection is enabled or that production deployment has occurred.

## 3. Existing database and domain structure

### 3.1 Financial tables and relationships

The audited schema includes the following relevant financial records:

- `sales`: shop/customer-scoped posted Sale identity, date, positive DECIMAL amount, payment choice/status, financial transaction link and posting metadata.
- `sale_revisions`: append-only revision history with revision number, old/new values, correction reason, actor and timestamp.
- `payments`: shop/customer-scoped posted receipts, including normal, sale-day automatic, reversal/replacement linkage and financial transaction reference.
- `payment_allocations` and `payment_allocation_items`: internal allocation records and component-level allocation/reversal details.
- `financial_transactions` and idempotency records: authoritative posting transaction boundary.
- `ledger_entries`: append-only customer ledger debit/credit entries with effective date, deterministic sequence and source links.
- Customer account/projection and interest calculation/settlement records: derived balances and persisted late-fee/interest history.

The `sales` schema has no Product line, quantity, batch or stock-allocation relationship. A Product is not currently a Sale line and a Sale amount is not a stock balance.

### 3.2 Inventory tables now present after Phase 2

The Phase 2 migration creates:

- `units`
- `product_categories`
- `products`
- `product_barcodes`

No Purchase, Batch, Stock Movement, stock balance, return or stock adjustment table is part of the delivered Phase 2 schema.

## 4. Sales, Sale Revision and API audit

Relevant implementation paths:

- [Sale API controller](../../app/Modules/Financial/Presentation/Controllers/Api/SaleController.php)
- [Sale posting service](../../app/Modules/Financial/Application/SalePostingService.php)
- [Sale revision service](../../app/Modules/Financial/Application/SaleRevisionService.php)
- [Sale migration](../../database/migrations/2026_11_26_000001_create_sales_table.php)
- [Sale revision migration](../../database/migrations/2026_11_26_000002_create_sale_revisions_table.php)

Findings:

1. Sale API is amount-based. It validates customer, Paid/Unpaid choice, sale date, positive amount and description; it does not accept Product lines or quantities.
2. Sale posting goes through `SalePostingService` and the shared financial transaction boundary. It posts the authoritative principal debit and rebuilds the customer balance projection.
3. A Paid Sale creates a linked `SALE_DAY_AUTO` Payment atomically; this is not a normal cash collection.
4. `SaleRevisionService` currently supports a controlled description-only revision. Sale amount and sale date are immutable under the current approved scope. Revisions are reasoned, numbered and audited; later normal Payment or completed annual settlement can lock a Sale against revision.
5. Direct posted Sale mutation is prohibited outside the controlled service.
6. Product line additions/changes and stock reversal for old Sales are not implemented; the user's Inventory Phase 6 scope will require a separately designed controlled revision and stock reversal workflow.

**Boundary:** Do not add Product fields to the existing Sale API or mutate posted Sale rows as a shortcut during Phase 3. Phase 4 must define a coordinated posting contract and preserve the current Sale amount/ledger semantics.

## 5. Roles, permissions and Shop tenant isolation

The existing foundation derives shop context from the authenticated user through `CurrentShop` and tenant middleware. Tenant-owned models use the project's tenant-aware model/builder conventions, and composite `(shop_id, id)` foreign keys protect cross-shop relationships at the database layer.

Phase 2 Product Master adds resource-specific authorization and tenant checks. The current Product Master contract is:

- Owner/Manager: create and manage Products, Categories, Units and Barcodes; change Product Selling Price.
- Staff: view/search Products and view allowed Unit/Category data; no Product Master mutations.
- Inventory records derive `shop_id` from CurrentShop; client-supplied shop ownership is not authoritative.
- Product, Unit, Category and Barcode references are shop-scoped and cross-shop substitutions are rejected.

Relevant regression coverage includes [ProductMasterApiTest](../../tests/Feature/Inventory/ProductMasterApiTest.php), including cross-shop Unit/Category rejection and Staff write denial. Every future stock, purchase, batch and movement endpoint must repeat resource-level tenant and role checks; the foundation alone is not sufficient evidence for new resource isolation.

## 6. Financial ledger, Payment Allocation and Late Fee integration points

Relevant implementation paths:

- [Financial transaction boundary](../../app/Modules/Financial/Application/FinancialTransactionService.php)
- [Sale posting](../../app/Modules/Financial/Application/SalePostingService.php)
- [Payment posting](../../app/Modules/Financial/Application/PaymentPostingService.php)
- [Interest/late-fee calculation service](../../app/Modules/Financial/Application/InterestCalculationService.php)
- [Interest arithmetic kernel](../../app/Modules/Financial/Application/InterestCalculationKernel.php)

Audited behavior:

1. `FinancialTransactionService::executeForCustomer()` validates actor/customer ownership, opens a database transaction, locks Customer then CustomerAccount, reserves idempotency and executes the posting operation inside that boundary with transaction retries.
2. Sale posting writes the principal ledger debit and rebuilds the customer projection. Paid Sale additionally posts the linked `SALE_DAY_AUTO` Payment and corresponding ledger credit.
3. Normal Payment posting calculates eligible late fee/interest through the Payment date, enforces payable limits, allocates accepted funds FIFO across eligible Sales using the approved per-Sale waterfall, writes Payment/allocation/ledger/audit records and rebuilds projections atomically.
4. Interest/late-fee calculation is event-driven by normal Customer Payment and the configured annual auto-settlement dates; it is not a stock or inventory calculation.
5. Ledger and Payment allocation records are financial source-of-truth records. Inventory stock movements must not be represented as financial ledger entries or Payment allocations.

### Required future integration safeguards

- Purchase/Stock In must update Inventory stock records only; it must not create customer Payments or alter customer balances.
- Batch cost is inventory valuation metadata unless a separately approved accounting feature is designed. Do not post it into the customer ledger.
- FEFO allocates physical stock by eligible batch/expiry, not financial Payment allocation.
- Phase 4 Sale integration must preserve the existing customer/account lock order and idempotency/transaction semantics. It must coordinate stock deduction and financial Sale posting atomically, with a documented cross-domain lock order and rollback tests.
- Stock returns/adjustments and old Sale revisions must be separately audited and must not rewrite historical financial ledger entries.
- No inventory operation may recalculate, capitalize, reverse or otherwise mutate late-fee/interest history.

## 7. Safe Inventory architecture baseline

Approved/implemented boundary:

- Dedicated `App\\Modules\\Inventory` domain; Product Master logic does not live in `App\\Modules\\Financial`.
- Shop-scoped Product, Category, Unit and Barcode records with tenant-safe references and audited mutations.
- Financial Sale remains authoritative for customer payable amount.
- Inventory stock quantity and financial customer balance remain separate ledgers/projections.
- Existing Sales, Payments, ledger, Payment allocation and late-fee services are reused, not duplicated.

Still to be designed and approved for Inventory Phase 3:

- Opening Stock semantics and opening-stock source/audit record.
- Purchase and supplier scope (supplier is optional in the previously discussed product rules, but purchase document semantics still need a phase-specific contract).
- Batch identity, quantity/remaining quantity, cost precision, expiry handling and immutable movement references.
- Stock ledger event types, reversal/correction rules and reconciliation equations.
- FEFO eligibility, tie-break ordering, expired/no-expiry product behavior and partial-batch allocation.
- Negative-stock prevention and concurrency lock order for Product/Batch/Stock Balance.
- Low-stock and expiry alert thresholds, date boundaries and UI behavior.

These are Phase 3 design decisions; they are not implied to be implemented by Product Master.

## 8. Phase 1 acceptance checklist

- [x] Current Git, CI, open PR and local synchronization evidence reviewed.
- [x] Existing Financial and Inventory database table boundaries documented.
- [x] Sale API, posting path and controlled Sale Revision behavior reviewed.
- [x] Roles, tenant context, Product Master authorization and cross-shop safeguards reviewed.
- [x] Ledger, Payment Allocation, idempotency, concurrency and late-fee integration points identified.
- [x] Separate Inventory architecture and Phase 3/4 safety boundaries documented.

**Phase 1 result: COMPLETE.** No Phase 3 code or database migration was performed as part of this audit.

