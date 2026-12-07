# Inventory Initiative — Product Master and Barcode Architecture

**Document status:** APPROVED — Product Owner approval recorded; implementation delivered  
**Workstream:** Inventory Initiative (separate from the official Kisan Khata roadmap numbering)  
**Audit baseline:** Inventory Phase 1 audit completed; latest implementation verification on `main` commit `1a18ea7eff765904f0920fb88215a83d5279a037`  
**Scope covered:** Inventory Phase 1 Existing Project Audit, architecture boundary, and Inventory Phase 2 Product Master + Barcode Management  
**Implementation status:** Inventory Phase 1 COMPLETE; Inventory Phase 2 COMPLETE / accepted for delivered scope. Inventory Phase 3 is not started.

## 1. Numbering and authority

The repository's official `docs/10-development-roadmap.md` uses Phase 2 for the Multi-Tenancy Foundation, which is already complete. The newly discussed stock-management phases must therefore be tracked as a separate **Inventory Initiative**. Within that initiative:

1. Inventory Phase 1 — Existing Project Audit: complete.
2. Inventory Architecture Finalization: approved by Product Owner; Hindi Unit display names required.
3. Inventory Phase 2 — Product Master + Barcode Management: not started.

This approved proposal supplements, but does not silently amend, approved Docs 01–10 or accepted ADRs. Any future scope change or unresolved business rule must be referred to the Product Owner before implementation.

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
- Optional Product Code; when supplied, it must be unique within the shop. (CONFIRMED)
- Optional shop-managed Product Category; only Owner and Manager may create, edit or deactivate Categories. (CONFIRMED)
- Required Unit selected from the shop's own Unit Master; each shop can create and manage its own Units. (CONFIRMED)
- Required Selling Price.
- Optional Minimum Stock Alert quantity (configuration only; live alerts require stock balances and are outside this phase).
- Expiry Applicable flag (configuration only; batch expiry enforcement is a later phase).
- Active / Inactive product state.
- 0–100 barcodes per Product; only Owner and Manager may add or remove Barcodes. (CONFIRMED)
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

Approved approach: Units are shop-specific. The `units` table must carry `shop_id`, and Unit references from Products must be tenant-safe through a composite `(shop_id, unit_id)` foreign key. Each shop receives the approved standard starter catalogue as shop-owned Unit rows. Owner/Manager can activate or deactivate each standard Unit for that shop and can create additional custom Units; Staff can view available Units but cannot manage them. Deactivation prevents selection for new Products but does not invalidate historical Product references. Unit display names must be Hindi; short codes remain stable and language-neutral. Names/codes must be unique within a shop under the agreed normalization policy. A Unit referenced by a Product must not be hard-deleted.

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
- `minimum_stock_qty` nullable, unsigned whole-number quantity (fractional values rejected)
- `expiry_applicable BOOLEAN`
- `is_active BOOLEAN`
- `created_by`, `updated_by`
- timestamps

Proposed constraints and behavior:
- Composite unique `(shop_id, id)`.
- Unique `(shop_id, product_code)`; nullable Product Codes may be repeated as NULL under MySQL semantics.
- Composite shop/unit foreign key to the shop-owned Unit Master.
- Product creation and updates derive `shop_id` from authenticated CurrentShop; clients cannot submit or change it.
- Selling Price uses MySQL DECIMAL and decimal-safe validation; it must be strictly greater than ₹0; never use PHP float for authoritative monetary values.
- Product has exactly one name field, stored exactly as entered by the shopkeeper (Hindi, English or another supported script); no duplicate language-specific name fields or automatic translation in this phase. Product name is searchable. Product Code and Barcode are additional lookup keys.
- Duplicate Product names are not automatically prohibited unless the Product Owner explicitly requests that rule.
- Deactivation is the safe lifecycle operation. An inactive Product must not appear in any future Sale Product Selection. Historical references remain viewable. Hard deletion should not be exposed as a normal Product action because later purchases, batches and Sales will reference Product identity.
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
- Approved initial Barcode normalization: store the original value as a string; trim leading/trailing whitespace; reject empty values and any embedded whitespace/control characters; do not strip punctuation or alter case; preserve leading zeroes; treat Code 128 values as case-sensitive; do not automatically convert UPC-A to EAN-13 or merge UPC-A/EAN-13 values. Keep symbology metadata optional. Revisit symbology equivalence only if real scanner testing demonstrates a safe need.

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

## 7. Authorization — approved role rules

Confirmed requirement:
- Owner and Manager may change Product Selling Price.
- Staff may not change Product Selling Price.
- Price authorization must be enforced server-side for both Web and API; hiding or disabling a field is not sufficient.
- A price change must preserve an audit record of actor, timestamp and old/new values (recommended control; confirm whether the existing generic audit facility is the required mechanism).

The following role rules are now approved:
Confirmed role rules:
- Staff is view-only for Product Master: may view/search Products but cannot create, edit, activate or deactivate them.
- Owner and Manager may create/edit Products and manage Product lifecycle.
- Only Owner and Manager may create/edit/deactivate Categories.
- Only Owner and Manager may add/remove Barcodes.
- Owner and Manager may change Product Selling Price; Staff may not.

Unit management follows the same Owner/Manager write and Staff view-only boundary. Owner/Manager can add custom Units and activate/deactivate standard Units for their own shop. Staff can only view Units available to that shop.

The confirmed role-permission matrix for Phase 2 is: Owner and Manager may create, edit, activate and deactivate Products; Staff may view/search Products only. Only Owner and Manager may create, edit or deactivate Categories, manage Units, and add/remove Barcodes. Owner and Manager may change Product Selling Price; Staff may not. Enforce every permission server-side.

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
- Preserve Product and Category identity; use Active/Inactive lifecycle controls rather than hard deletion. A Category referenced by Products can be deactivated but not hard-deleted.
- Standard Units can be disabled per shop without deleting the underlying shop-owned Unit row; custom Units follow the same restriction when referenced by Products.
- Audit all meaningful Product, Category, Unit and Barcode changes: create, field updates, price changes, activation/deactivation, barcode addition/removal, and Unit activation/deactivation. Each event records actor, timestamp, entity, action and relevant before/after values. Reuse the existing audit infrastructure if it meets these requirements; do not create duplicate audit systems.
- Preserve barcode assignment history; removal is a logical deactivation/removal event, not loss of audit history.
- A failed Product/Barcode operation must not leave a partial write or misleading audit record.
- Product Master changes must not rewrite future or past financial Sales. Future Sale items must snapshot the applied Product Selling Price when Sale integration is approved.
- Product Master price changes must never alter historical Sale item prices.

The exact existing audit service/table integration must be verified during implementation planning. The audit scope itself is approved: all meaningful Product, Category, Unit and Barcode changes must be traceable with actor, timestamp and relevant before/after values.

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

| ID | Decision | Status / approved rule |
|---|---|---|
| INV-D01 | Product Code | **APPROVED:** Optional; unique within the shop when supplied. |
| INV-D02 | Unit ownership | **APPROVED:** Shop-specific Units; each shop can create its own Units. |
| INV-D03 | Unit list and localized labels | **APPROVED:** Seed the agreed standard starter catalogue per shop; all Unit display names must be in Hindi. Stable short codes remain language-neutral. Owner/Manager can enable/disable each standard Unit for that shop and add custom Units. Staff is view-only. |
| INV-D04 | Minimum Stock Alert quantity precision | **CONFIRMED:** Whole numbers only; schema and validation must reject fractional alert quantities. This does not decide precision for future sale quantities. |
| INV-D05 | Product name language/storage | **CONFIRMED:** One Product Name field only; store exactly what the shopkeeper enters (Hindi, English or another supported script). No duplicate Hindi/English fields or automatic translation in this phase. |
| INV-D06 | Product permissions | **APPROVED:** Owner/Manager can create and edit Products; Staff is view-only. |
| INV-D07 | Category and Barcode permissions | **APPROVED:** Only Owner/Manager can manage Categories and Barcodes. |
| INV-D08 | Product deactivation | **APPROVED:** Inactive Products are excluded from future Sale Product Selection; historical references remain viewable. |
| INV-D09 | Audit scope | **APPROVED:** Audit all meaningful Product, Category, Unit and Barcode changes, including actor, timestamp and relevant before/after values; reuse existing audit infrastructure where suitable. |
| INV-D10 | Barcode normalization and symbology equivalence | **APPROVED:** Trim outer whitespace; reject internal whitespace/control characters; preserve string, leading zeroes, punctuation and case; Code 128 is case-sensitive; do not auto-convert or merge UPC-A/EAN-13. |
| INV-D11 | Product/Category/Unit lifecycle | **APPROVED:** No normal hard-delete for Product, referenced Category or referenced Unit. Deactivate instead; preserve historical references. Categories in use can be deactivated but not deleted. |
| INV-D12 | Selling Price lower bound | **CONFIRMED:** Selling Price must be greater than ₹0. Zero is invalid. |

The approved requirement that Owner/Manager may change Selling Price and Staff may not is not open for reconsideration here; it is treated as confirmed.

## 12. Dependencies and later Inventory phases

- Inventory Phase 3 (Stock Ledger, Purchase, Batches and FEFO) depends on stable Product and Unit identity.
- Inventory Phase 4 (Existing Sale Form integration) depends on Product Master and stock allocation services. It must preserve the existing financial Sale amount as the authoritative customer-ledger amount.
- Inventory Phase 5 (Mobile/Laptop Scanner) depends on Barcode storage and real-device evaluation of scanner libraries; no library is selected by this proposal.
- Returns, adjustments, historical Sale product revisions and reports remain later phases.
- The existing Financial module remains authoritative for customer principal, payments, late fees, capitalization and settlements.

## 13. Approval gate

The Product Owner has approved the following business rules: optional Product Code; shop-specific Units; standard Unit catalogue provisioned per shop with Owner/Manager controls to enable/disable standard Units and add custom Units; Staff view-only; Owner/Manager-only Product, Category, Unit and Barcode management; inactive Products excluded from future Sale selection; integer-only Minimum Stock Alert; one Product Name stored exactly as entered; Selling Price strictly greater than ₹0; approved Barcode normalization rules; deactivation instead of hard deletion for historical Product/Category/Unit identities; and full audit of meaningful Product, Category, Unit and Barcode changes.

The Product Owner has approved the overall Product Master + Barcode architecture and implementation specification, with the explicit localization requirement that all standard Unit display names are Hindi. Short codes remain stable and language-neutral. Implementation may proceed only within this approved scope and the repository's normal implementation workflow; no production migration, destructive database operation or production deployment is authorized by this approval.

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


## 12. Delivered implementation status — 2026-12-07

Inventory Phase 1 audit and Inventory Phase 2 Product Master + Barcode Management are complete for their approved scopes. The detailed Phase 1 findings and current Financial/Inventory integration boundaries are recorded in `00-phase-1-existing-project-audit.md`.

The Product Master implementation is present on `main` commit `1a18ea7eff765904f0920fb88215a83d5279a037`. It includes shop-scoped Products, Categories, Units and Barcodes; standard Hindi Unit provisioning; Owner/Manager write permissions and Staff read-only access; Product/Barcode APIs and workspace UI; search by Product Name, Product Code and Barcode; audited lifecycle operations; and tenant-safe database relationships.

Verification:
- Exact `main` CI run [47781739471](https://github.com/thecoderway/kisan-khata/actions/runs/47781739471) completed successfully.
- `ProductMasterApiTest` contains eight feature test cases in the merged code; exact-head CI passed.
- Product Owner confirmed the final searchable Category and Unit selectors and Product Master UI behavior.
- Product Owner supplied local verification: clean/synchronized `main`, no pending migrations, cache clear successful and Vite production build successful.

The delivered scope does **not** include Opening Stock, Purchase, Batches, Stock Ledger/Movements, FEFO, stock deduction, expiry enforcement, alerts based on actual stock, returns, adjustments, camera scanning, QR pairing or Sale Form integration. Those remain in their assigned later Inventory phases. No production deployment is claimed.
