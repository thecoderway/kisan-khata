# Inventory Initiative — Product Master and Barcode Architecture

**Document status:** PROPOSED — Product Owner approval required  
**Workstream:** Inventory Initiative (separate from the official Kisan Khata roadmap numbering)  
**Audit baseline:** `main` at `d7a24f685c9df34f15b28b33396937a6b6d1209f`  
**Scope covered:** Inventory Audit follow-up and Inventory Phase 2 — Product Master + Barcode Management  
**Implementation status:** Not started. This document does not authorize migrations, application code, or production data changes.

## 1. Numbering and authority

The repository's official `docs/10-development-roadmap.md` uses Phase 2 for the Multi-Tenancy Foundation, which is already complete. The newly discussed stock-management phases must therefore be tracked as a separate **Inventory Initiative**. Within that initiative:

1. Inventory Phase 1 — Existing Project Audit: complete.
2. Inventory Architecture Finalization: this proposal; pending Product Owner approval.
3. Inventory Phase 2 — Product Master + Barcode Management: not started.

This proposal supplements, but does not silently amend, approved Docs 01–10 or accepted ADRs. Where inventory requirements are not yet approved, the items below are recommendations or open decisions—not implemented policy.

## 2. Audit findings relevant to the design

The read-only audit established:

- No existing Product, Category, Unit, Barcode, Purchase, Batch, Stock Movement or Inventory implementation was found in the inspected application, migration, route, resource and test paths.
- Sales are currently amount-based. The `sales` table has no product-line or stock-allocation relationship.
- Sales API and posting logic are owned by `app/Modules/Financial`; `app/Modules/Sales` is currently only a placeholder.
- `FinancialTransactionService::executeForCustomer()` opens a database transaction, locks Customer then CustomerAccount, and executes the idempotent operation inside that transaction (three transaction attempts).
- Tenant ownership is established through `CurrentShop`, `ResolveCurrentShop`, `BelongsToCurrentShop`, `TenantOwnedBuilder`, and composite shop-scoped foreign keys.
- The shared action drawer and asynchronous form submission are governed by ADR-0013 and ADR-0014.
- The current Sale amount is validated as greater than zero. The future product-sale discount rule that permits a final amount of zero conflicts with that existing rule and remains a separate Product Owner decision.

These findings support a separate Inventory domain and prohibit treating the existing financial Sale amount as a stock balance or product line.

## 3. Product goals and Phase 2 boundary

Phase 2 will create a shop-scoped Product Master and allow manual Barcode management.

### Included

- Product create, list, search, view and edit.
- Optional Product Code, unique within the shop when supplied (proposed interpretation; confirm below).
- Optional shop-managed Product Category.
- Required Unit selected from an approved Unit Master.
- Required Selling Price.
- Optional Minimum Stock Alert quantity (configuration only; live alerts require stock balances and are outside this phase).
- Expiry Applicable flag (configuration only; batch expiry enforcement is a later phase).
- Active / Inactive product state.
- 0–100 barcodes per Product.
- Barcode add, remove and lookup; duplicate barcode cannot be assigned to another Product in the same shop.
- Server-side authorization, tenant isolation, auditability, validation and automated tests.

### Explicitly excluded

- Opening Stock, Purchase, Supplier Accounts or Supplier Payments.
- Batch creation, batch balances, expiry-date enforcement and FEFO.
- Stock movement ledger, stock deduction, returns and stock adjustments.
- Sale Form product selection or changes to financial Sale posting.
- Camera scanning, Quagga2/ZXing selection, QR pairing, laptop/mobile scanner sessions or video streaming. Those belong to the later Scanner phase; Phase 2 only stores and resolves decoded/manual barcode values.
- Automatic changes to existing Sales, Payments, Customer Accounts, ledger entries, interest calculations or settlements.

## 4. Proposed domain boundaries

Use the existing Laravel Modular Monolith and introduce a dedicated Inventory domain. Do not put Product or Barcode logic inside the Financial module.

Suggested namespace boundaries (final paths may follow the repository's established conventions):

- `app/Modules/Inventory/Domain` — domain rules and value objects.
- `app/Modules/Inventory/Application` — Product and Barcode services.
- `app/Modules/Inventory/Infrastructure` — persistence integrations where needed.
- `app/Modules/Inventory/Presentation/Controllers` — Web/API controllers.
- `app/Models/Product.php`, `ProductCategory.php`, `ProductBarcode.php`, and `Unit.php` only if consistent with current cross-module model conventions.
- Dedicated policies and request validators; controllers must remain thin.

All Product Master operations must be independent of Financial posting. Later Sale integration will call an explicit Inventory application service from a coordinated posting workflow; it must not directly mutate Product rows to represent stock.

## 5. Proposed data model

The following is a logical proposal, not a final migration specification.

### 5.1 `product_categories`

Purpose: optional shop-specific categories.

Proposed fields:
- `id`
- `shop_id`
- `name`
- `is_active`
- `created_by`, `updated_by` (where supported by the project's audit conventions)
- timestamps

Proposed constraints:
- Unique category name per shop (case/Unicode normalization policy must be defined).
- Composite unique `(shop_id, id)` for tenant-safe references.
- Product category references must use `(shop_id, category_id)`.
- Do not hard-delete a category while Products reference it; deactivate it or require reassignment.

### 5.2 `units`

Purpose: controlled Unit Master referenced by Products.

Recommended starting approach: a global reference table with stable codes and localized display labels, seeded with the initially approved units (for example bag, kg, litre and packet). It would not carry `shop_id`. This avoids duplicate spellings and inconsistent unit identities across shops.

This is only a recommendation. Whether shops may define custom units, whether units are global or shop-specific, and the initial full unit list require approval before schema design is frozen.

### 5.3 `products`

Purpose: shop-owned product identity and selling configuration.

Proposed fields:
- `id`
- `shop_id`
- `category_id` nullable
- `unit_id`
- `product_code` nullable
- `name`
- `selling_price DECIMAL(15,2)`
- `minimum_stock_qty` nullable (precision is an open decision)
- `expiry_applicable BOOLEAN`
- `is_active BOOLEAN`
- `created_by`, `updated_by`
- timestamps

Proposed constraints and behavior:
- Composite unique `(shop_id, id)`.
- Unique `(shop_id, product_code)`; nullable Product Codes may be repeated as NULL under MySQL semantics.
- Composite shop/category foreign key; Unit references the approved global or shop-scoped Unit Master as decided.
- Product creation and updates derive `shop_id` from authenticated CurrentShop; clients cannot submit or change it.
- Selling Price uses MySQL DECIMAL and decimal-safe validation; never PHP float for authoritative monetary values.
- Product name is searchable. Product Code and Barcode are additional lookup keys.
- Duplicate Product names are not automatically prohibited unless the Product Owner explicitly requests that rule.
- Deactivation is the safe lifecycle operation. Hard deletion should not be exposed as a normal Product action because later purchases, batches and Sales will reference Product identity.
- Minimum Stock Alert is stored configuration only in this phase; no alert is claimed until stock balances exist.
- Expiry Applicable is stored configuration only in this phase; expiry validation belongs to batch/purchase and Sale allocation phases.

### 5.4 `product_barcodes`

Purpose: one Product may have zero to one hundred Barcode values.

Proposed fields:
- `id`
- `shop_id`
- `product_id`
- `barcode_value`
- `normalized_value` (exact normalization contract to be approved)
- optional `symbology`
- `created_by`
- timestamps

Proposed constraints and behavior:
- Composite foreign key `(shop_id, product_id)` to `products(shop_id, id)`.
- Unique `(shop_id, normalized_value)`, preventing one Barcode from being assigned to two Products in the same shop.
- A Product may have no Barcode.
- Enforce the 100-Barcode limit in a transaction while locking the parent Product row, so concurrent requests cannot exceed the cap.
- Barcode values are stored as strings; never cast them to integers because leading zeroes are significant.
- Manual entry and lookup are in scope. Camera decoding and device pairing are not.
- Barcode normalization must not silently merge distinct symbologies. In particular, UPC-A/EAN-13 equivalence and Code 128 case handling require a scanner-phase compatibility decision.

## 6. Tenant isolation and database integrity

Every tenant-owned Inventory row must follow the existing tenant conventions:

1. Include non-null `shop_id`.
2. Use the `BelongsToCurrentShop` pattern and tenant-aware builder where appropriate.
3. Derive ownership from authenticated CurrentShop; never trust request `shop_id`.
4. Add composite `(shop_id, id)` unique keys and composite foreign keys for tenant-owned relationships.
5. Use restrictive foreign-key deletion behavior for records that may become historical references.
6. Validate both tenant ownership and resource authorization; one does not replace the other.
7. Test fail-closed behavior when tenant context is absent and cross-shop ID substitution.
8. Do not use unscoped raw query-builder paths for tenant-owned data without an explicit reviewed tenant predicate.

The Unit Master is global only if the Product Owner approves that model. Global reference data must not accidentally be treated as shop-owned.

## 7. Authorization — confirmed rule and unresolved permissions

Confirmed requirement:
- Owner and Manager may change Product Selling Price.
- Staff may not change Product Selling Price.
- Price authorization must be enforced server-side for both Web and API; hiding or disabling a field is not sufficient.
- A price change must preserve an audit record of actor, timestamp and old/new values (recommended control; confirm whether the existing generic audit facility is the required mechanism).

Not yet specified and therefore not assumed:
- Who may create Products.
- Who may edit Product Name, Product Code, Category, Unit, Minimum Stock Alert and Expiry Applicable.
- Who may activate/deactivate Products.
- Who may create/edit/deactivate Categories.
- Who may add/remove Barcodes.
- Whether Staff may view/search Products.

A role-permission matrix must be approved before implementing Product policies or exposing write controls. Do not infer that Owner/Manager have every permission merely from their ability to change price.

## 8. Web UI and API proposal

### Web UI

- Add a Product Management workspace using the existing Blade, Tabler, Alpine.js and Vite stack.
- Use the shared right-side action drawer for ordinary create/edit actions, following ADR-0013 and ADR-0014.
- Keep listing context, filters and pagination after drawer success.
- Use Hindi-friendly labels and mobile-responsive layouts.
- Product list should support search by Product Name, Product Code and Barcode; filters may include Category and Active/Inactive status.
- Product form should expose only fields authorized for the current role. Server validation remains authoritative.
- Barcode management may be a section within Product detail/edit context; do not create a separate scanner page in this phase.

### API

Proposed versioned endpoints (exact route naming to align with existing API conventions):
- `GET /api/v1/products` — tenant-scoped search/list.
- `POST /api/v1/products` — create.
- `GET /api/v1/products/{product}` — detail including permitted barcode metadata.
- `PATCH /api/v1/products/{product}` — update permitted fields.
- `POST /api/v1/products/{product}/barcodes` — add barcode.
- `DELETE /api/v1/products/{product}/barcodes/{barcode}` — remove barcode.
- Optional Category endpoints if Category CRUD is approved.

All endpoints require the existing authenticated API ability and CurrentShop resolution. Product and Barcode IDs must be resolved through tenant-scoped queries and policies. Return minimal, explicit response resources; never accept client-supplied shop ownership or authoritative role data.

## 9. Audit and lifecycle

- Record Product Selling Price changes with actor, timestamp, old value and new value.
- Preserve Product identity; prefer Active/Inactive over deletion.
- Preserve barcode assignment history if required for audit; at minimum, removal must be authorized and logged.
- A failed Product/Barcode operation must not leave a partial write or misleading audit record.
- Product Master changes must not rewrite future or past financial Sales. Future Sale items must snapshot the applied Product Selling Price when Sale integration is approved.
- Product Master price changes must never alter historical Sale item prices.

The precise audit table/service and whether all Product field changes—not only price—require audit events must be decided during implementation planning.

## 10. Phase 2 acceptance criteria

Phase 2 is complete only when all approved criteria pass:

### Product Master
- Authorized user can create a valid Product in the current shop.
- Required fields and decimal price validation are enforced server-side.
- Optional Product Code is unique within the shop when supplied.
- Duplicate Product Code in another shop is allowed.
- Product Category and Unit references are validated and tenant-safe as applicable.
- Search returns matching Product Name and Product Code.
- Active/Inactive state is persisted and correctly displayed.
- Minimum Stock Alert and Expiry Applicable values are stored without pretending that stock/expiry processing already exists.

### Barcode
- Product can have zero Barcodes.
- Product can have up to 100 Barcodes.
- Attempt to add the 101st Barcode is rejected, including concurrent requests.
- Duplicate Barcode on another Product in the same shop is rejected.
- The same Barcode value may be used by a different shop.
- Leading zeroes are preserved.
- Manual Barcode lookup resolves only a Product belonging to the current shop.
- Removing a Barcode cannot affect another Product or shop.

### Security and regression
- Owner/Manager can change Selling Price; Staff cannot.
- All other role permissions match the approved matrix.
- Cross-shop Product, Category and Barcode access is rejected.
- No CurrentShop context fails closed.
- Product operations do not create Financial Transactions, Ledger Entries, Payments or Stock Movements.
- Existing Sales, Payments, Customer Ledger, interest and settlement tests remain green.
- Relevant Pint, backend tests and frontend build pass in CI.

## 11. Decisions required from Product Owner

The following must be resolved before migrations and Product policies are implemented:

| ID | Decision | Recommended starting point |
|---|---|---|
| INV-D01 | Product Code required or optional? | Optional; unique per shop when supplied |
| INV-D02 | Unit Master global or shop-specific? | Global controlled master initially; no custom units until approved |
| INV-D03 | Full allowed Unit list and localized labels? | Approve a short controlled list before seeding |
| INV-D04 | Quantity precision for Minimum Stock Alert? | Decide supported precision and integer-only units before schema |
| INV-D05 | Product name language/storage? | Store the entered Hindi or English name as one searchable value; no automatic translation in this phase |
| INV-D06 | Who may create/edit non-price Product fields? | Explicit Owner/Manager/Staff matrix required |
| INV-D07 | Who may manage Categories and Barcodes? | Explicit role matrix required |
| INV-D08 | Product deactivation behavior? | Inactive Products unavailable to new operational selection later; historical references remain visible |
| INV-D09 | Price audit mechanism and scope? | Append old/new/actor/time for every price change |
| INV-D10 | Barcode normalization and symbology equivalence? | Preserve exact string after safe whitespace trimming; defer UPC/EAN equivalence until scanner compatibility is tested |
| INV-D11 | Category deletion? | Restrict deletion while referenced; allow deactivation |
| INV-D12 | Selling Price lower bound? | Positive DECIMAL amount; confirm whether zero-price Products are ever valid |

The approved requirement that Owner/Manager may change Selling Price and Staff may not is not open for reconsideration here; it is treated as confirmed.

## 12. Dependencies and later Inventory phases

- Inventory Phase 3 (Stock Ledger, Purchase, Batches and FEFO) depends on stable Product and Unit identity.
- Inventory Phase 4 (Existing Sale Form integration) depends on Product Master and stock allocation services. It must preserve the existing financial Sale amount as the authoritative customer-ledger amount.
- Inventory Phase 5 (Mobile/Laptop Scanner) depends on Barcode storage and real-device evaluation of scanner libraries; no library is selected by this proposal.
- Returns, adjustments, historical Sale product revisions and reports remain later phases.
- The existing Financial module remains authoritative for customer principal, payments, late fees, capitalization and settlements.

## 13. Approval gate

This document is a proposal only. Product Owner approval is required for:
1. The proposed Product/Category/Unit/Barcode domain model.
2. The open decisions in Section 11.
3. The role-permission matrix.
4. The Phase 2 acceptance criteria.

After approval, prepare the detailed migration specification, API contracts, UI behavior and test cases. Only then begin Inventory Phase 2 implementation. Do not run migrations or alter application code before that approval.

## 14. Related project documents

- `docs/PROJECT-STATUS.md`
- `docs/01-product-requirements.md`
- `docs/02-business-rules.md`
- `docs/04-database-architecture.md`
- `docs/05-multi-tenancy.md`
- `docs/06-security.md`
- `docs/07-ui-ux-guidelines.md`
- `docs/08-api-architecture.md`
- `docs/09-testing-strategy.md`
- `docs/10-development-roadmap.md`
- `docs/decisions/ADR-0002-shared-database-tenancy.md`
- `docs/decisions/ADR-0010-user-lifecycle-and-role-permissions.md`
- `docs/decisions/ADR-0013-asynchronous-action-drawer-form-submission.md`
- `docs/decisions/ADR-0014-application-wide-right-side-drawer-standard.md`
