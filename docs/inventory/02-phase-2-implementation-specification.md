# Inventory Phase 2 — Product Master + Barcode Implementation Specification

**Status:** COMPLETE — implemented, CI-verified and Product Owner UI-accepted on 2026-12-07  
**Workstream:** Inventory Initiative (separate from official roadmap Phase 2)  
**Implementation authorization:** The documented Phase 2 scope has been implemented and merged to `main`. Production deployment remains a separate release decision.

## 1. Confirmed business rules

| Area | Approved rule |
|---|---|
| Product Code | Optional; unique within a shop when supplied |
| Product Name | One field; preserve exactly what the shopkeeper enters |
| Category | Optional and shop-specific |
| Units | Shop-specific Unit records |
| Standard Units | Provision the approved starter catalogue for every shop |
| Custom Units | Owner/Manager can add shop-specific Units |
| Unit activation | Owner/Manager can enable/disable standard and custom Units for their shop |
| Staff | View/search only; cannot mutate Products, Categories, Units or Barcodes |
| Product write | Owner/Manager only |
| Category / Unit / Barcode management | Owner/Manager only |
| Selling Price | Required and strictly greater than ₹0 |
| Minimum Stock Alert | Optional whole number; fractions rejected |
| Expiry Applicable | Configuration only; no batch/expiry enforcement in this phase |
| Product deactivation | Excluded from future Sale selection; historical references remain |
| Barcode count | 0–100 per Product |
| Barcode uniqueness | Same shop cannot assign the same normalized value to two Products |
| Barcode normalization | Trim outer whitespace; reject embedded whitespace/control characters; preserve leading zeroes, punctuation and case; no UPC-A/EAN-13 auto-conversion |
| Lifecycle | Deactivate rather than hard-delete Product, Category or referenced Unit identities |
| Audit | Audit all meaningful Product, Category, Unit and Barcode changes with actor, timestamp and before/after data |

All permissions are enforced server-side.

## 2. Standard Unit starter catalogue

### Catalogue policy

- Seed these standard Units as shop-owned rows for every existing and newly created shop.
- Owner/Manager can enable or disable each Unit independently for their shop.
- Owner/Manager can add custom Units; Staff can only view active Units.
- A shop's activation state never affects another shop.
- Do not create duplicate rows for synonyms. All Unit display names, including custom Unit names, must be in Hindi. Stable short codes remain language-neutral.
- Short codes are unique within a shop. Do not silently change a code after Products reference the Unit.
- Unit conversion is out of scope. kg and g are separate selectable Units; no conversion is assumed.
- A Unit referenced by a Product cannot be hard-deleted; it can be disabled while historical references remain valid.

### Proposed baseline list

| समूह | इकाई का नाम (हिंदी) | Short Code |
|---|---|---|
| वजन | किलोग्राम | kg |
| वजन | ग्राम | g |
| वजन | मिलीग्राम | mg |
| वजन | क्विंटल | qtl |
| वजन | मीट्रिक टन | t |
| वजन | पाउंड | lb |
| वजन | औंस | oz |
| आयतन | लीटर | L |
| आयतन | मिलीलीटर | mL |
| आयतन | किलोलीटर | kL |
| लंबाई | मीटर | m |
| लंबाई | सेंटीमीटर | cm |
| लंबाई | मिलीमीटर | mm |
| लंबाई | फुट | ft |
| लंबाई | इंच | in |
| क्षेत्रफल | वर्ग मीटर | m2 |
| क्षेत्रफल | वर्ग फुट | ft2 |
| क्षेत्रफल | हेक्टेयर | ha |
| क्षेत्रफल | एकड़ | acre |
| गिनती | नग | pcs |
| गिनती | जोड़ी | pair |
| गिनती | दर्जन | doz |
| गिनती | सेट | set |
| पैकिंग | पैकेट | pkt |
| पैकिंग | बैग | bag |
| पैकिंग | बोरी | sack |
| पैकिंग | डिब्बा | box |
| पैकिंग | बोतल | btl |
| पैकिंग | कैन | can |
| पैकिंग | ड्रम | drum |
| पैकिंग | कार्टन | ctn |
| पैकिंग | बंडल | bdl |
| पैकिंग | रोल | roll |
| पैकिंग | शीट | sheet |
| कृषि | पौधा | plant |
| कृषि | बीज पैकेट | seed-pkt |
| कृषि | ट्रे | tray |
| कृषि | गठ्ठर | bale |

**स्वीकृत नामकरण नियम:** सभी Standard और Custom Unit के display names हिंदी में होंगे। Short Code तकनीकी पहचान के लिए स्थिर और language-neutral रहेंगे। यह सूची starter catalogue है, unit-conversion standard नहीं। बैग और बोरी अलग पैकिंग इकाइयाँ हैं; नग/पीस एक ही इकाई है और उसका नाम **नग** रहेगा।

## 3. Logical database design

Every tenant-owned table has non-null shop_id, follows CurrentShop and tenant-aware model conventions, has composite (shop_id, id) uniqueness, and uses composite foreign keys for tenant-owned relationships. Never accept shop_id from request payloads.

### 3.1 units

Suggested columns: id, shop_id, name, unit_code, unit_group, is_standard, is_active, created_by, updated_by, timestamps.

Constraints and behavior:
- Unique (shop_id, unit_code) and shop-scoped name uniqueness.
- Standard seed is idempotent per shop and must not reset an Owner/Manager's is_active choice on reseed/deployment.
- Custom Unit creation and Unit activation/deactivation require Owner/Manager.
- Staff sees active Units in normal Product forms.
- A referenced Unit identity cannot be hard-deleted or silently changed.

### 3.2 product_categories

Suggested columns: id, shop_id, name, is_active, created_by, updated_by, timestamps.

Constraints and behavior:
- Unique normalized Category name per shop.
- Composite unique (shop_id, id); Product category reference is nullable and composite (shop_id, category_id).
- A Category referenced by Products cannot be hard-deleted; deactivate instead.
- Inactive Categories cannot be assigned to new/updated Products; existing Products retain their reference until reassigned.

### 3.3 products

Suggested columns: id, shop_id, category_id nullable, unit_id, product_code nullable, name, selling_price DECIMAL(15,2), minimum_stock_qty nullable unsigned integer, expiry_applicable, is_active, created_by, updated_by, timestamps.

Constraints and behavior:
- Unique (shop_id, product_code); null remains optional.
- Composite FKs to same-shop Category and Unit.
- Selling price strictly > 0; decimal-safe validation/storage, never PHP float for authoritative money.
- Minimum Stock Alert is nullable and whole-number only; >= 0.
- Exactly one Product Name, stored as entered; no automatic transliteration or language-specific duplicate columns.
- Product Code is trimmed and uniqueness is shop-scoped; do not silently rewrite user input.
- Duplicate Product names are allowed.
- Inactive Product remains readable in historical/admin contexts but is excluded from active lookup and future Sale selection.
- No hard-delete endpoint.

### 3.4 product_barcodes

Suggested columns: id, shop_id, product_id, barcode_value, normalized_value, optional symbology, created_by, timestamps.

Constraints and behavior:
- Composite FK (shop_id, product_id) to Product.
- Unique (shop_id, normalized_value).
- Store Barcode as string; preserve leading zeroes, punctuation and case.
- Reject empty string, embedded whitespace and control characters; trim only outer whitespace.
- Do not equate UPC-A and EAN-13 automatically.
- Add operation locks parent Product row, counts assigned Barcodes in the same transaction, and rejects the 101st.
- Remove operation writes a durable audit event in the same transaction, then removes the active assignment row so the value may later be reassigned. Audit history preserves actor, time, value and former Product association.
- Camera decoding and device pairing are out of scope.

### 3.5 Audit integration

Reuse existing audit infrastructure only after confirming it stores entity type/ID, action, actor, timestamp and before/after values for all required entities. If it cannot, add a dedicated append-only Inventory audit table. Do not create duplicate audit systems.

Required events: Product create/edit/price/lifecycle; Category create/edit/lifecycle; Unit create/edit/lifecycle; Barcode add/remove. Audit failure rolls back the corresponding business write.

## 4. Authorization matrix

| Action | Owner | Manager | Staff |
|---|---:|---:|---:|
| View/search Products | Yes | Yes | Yes |
| Create/edit/activate/deactivate Product | Yes | Yes | No |
| Change Selling Price | Yes | Yes | No |
| View Categories | Yes | Yes | Yes |
| Create/edit/deactivate Category | Yes | Yes | No |
| View active Units | Yes | Yes | Yes |
| Add custom Unit | Yes | Yes | No |
| Enable/disable standard or custom Unit | Yes | Yes | No |
| Edit Unit name/code | Yes | Yes | No |
| Add/remove Barcode | Yes | Yes | No |

A disabled Unit cannot be selected for a new Product. Existing Product references remain intact. Editing a Product that uses a disabled Unit may retain that unchanged reference, but must require an active replacement if the Unit is changed.

## 5. API contract proposal

All endpoints require authenticated app ability and CurrentShop middleware. Resolve IDs through tenant-scoped queries and policies.

### Products
- GET /api/v1/products — search/list; search, category_id, status and pagination filters.
- POST /api/v1/products — create.
- GET /api/v1/products/{product} — detail.
- PATCH /api/v1/products/{product} — update.
- POST /api/v1/products/{product}/activate — activate.
- POST /api/v1/products/{product}/deactivate — deactivate.

Search matches Product Name, Product Code and Barcode within current shop. Inactive Products are excluded by default; management listing may explicitly request them.

### Categories
- GET /api/v1/product-categories
- POST /api/v1/product-categories
- PATCH /api/v1/product-categories/{category}
- POST /api/v1/product-categories/{category}/activate
- POST /api/v1/product-categories/{category}/deactivate

### Units
- GET /api/v1/units — active Units by default; Owner/Manager may request inactive Units.
- POST /api/v1/units — create custom Unit.
- PATCH /api/v1/units/{unit} — edit permitted metadata.
- POST /api/v1/units/{unit}/activate
- POST /api/v1/units/{unit}/deactivate

### Barcodes
- POST /api/v1/products/{product}/barcodes — add.
- DELETE /api/v1/products/{product}/barcodes/{barcode} — remove assignment with audit.
- GET /api/v1/products/lookup?barcode=... — current-shop lookup; inactive Products are not returned for future selection.

Never accept shop_id, role, actor ID or audit metadata from clients. Exact response resource shapes and validation messages are to be specified in implementation.

## 6. Web UI specification

### Product workspace
- Add Products section using existing Blade/Tabler workspace conventions.
- Mobile-friendly Hindi UI.
- Search Product Name, Product Code and Barcode.
- Filter Category and Active/Inactive.
- Use existing pagination conventions.
- Create/edit in shared right-side action drawer; preserve list state after success.
- Staff can view/search and see details, but no write controls.
- Owner/Manager see permitted create/edit/lifecycle and price controls.

### Product form
- Product Name: required, one field.
- Product Code: optional.
- Category: optional, active same-shop Categories only.
- Unit: required, active same-shop Units only.
- Selling Price: required, > ₹0, two decimal places.
- Minimum Stock Alert: optional, whole number >= 0.
- Expiry Applicable: Yes/No.
- Active/Inactive: Owner/Manager controlled.

### Unit settings
- Show standard and custom Units with Active/Disabled state.
- Owner/Manager toggle each Unit independently for their shop.
- Owner/Manager add custom Unit (name, short code, optional group).
- Staff views active Units only.
- Prevent disabling or changing a Unit in a way that corrupts existing Product references.

### Categories and Barcodes
- Owner/Manager create/edit/activate/deactivate Categories.
- Category deactivation preserves existing Product references.
- Product detail/drawer shows assigned Barcodes.
- Owner/Manager manually add/remove Barcodes.
- Show duplicate and 100-limit errors inline.
- No camera permission or scanner UI in this phase.

## 7. Migration and rollout sequence

1. Verify shop creation/provisioning lifecycle and existing audit service/schema.
2. Add shop-scoped Units and Categories with composite unique keys.
3. Add Products and Product Barcodes with tenant-safe composite FKs and restrictive delete behavior.
4. Add/adapt audit persistence only after schema review.
5. Backfill standard Unit rows for every existing shop idempotently; preserve active/disabled choices on rerun.
6. Ensure new-shop provisioning creates standard Units transactionally and idempotently.
7. No migrate:fresh, destructive reset or production data rewrite. Migration down strategy must not silently delete tenant-created custom Units or Product data.
8. Deploy migrations before enabling UI routes; verify counts and tenant ownership.
9. Do not introduce stock balances, opening stock or Sale integration.

## 8. Transaction, concurrency and idempotency

- Product create/update and audit write are atomic.
- Category and Unit mutations and audit are atomic.
- Barcode add locks Product row, validates active status and tenant ownership, counts Barcodes, checks normalized uniqueness, inserts and audits in one transaction.
- Barcode remove locks Product and Barcode rows, verifies association, writes removal audit and removes assignment in one transaction.
- Database unique constraints are authoritative for race conditions; translate conflicts to field-level validation.
- Keep lock order documented and consistent.
- Product Master operations do not call FinancialTransactionService or mutate financial tables.

## 9. Test and acceptance plan

### Product
- Owner/Manager create/edit/activate/deactivate succeeds.
- Staff read/search succeeds; Staff writes return 403.
- Missing Product Name/Unit rejected.
- Product Code null/empty allowed; duplicate in same shop rejected; same code in another shop allowed.
- Selling Price zero, negative, malformed and excessive precision rejected; valid positive decimal accepted.
- Minimum Stock Alert fractional, negative and malformed values rejected; whole number accepted.
- Hindi Unicode Product Name is stored exactly as submitted.
- Inactive Product excluded from active lookup; historical detail remains available to authorized shop users.

### Units and Categories
- Existing shops receive one copy of each standard Unit.
- New shops receive standard Units automatically.
- Seeding/retry does not duplicate Units or reset disabled states.
- Owner/Manager add custom Units and toggle standard/custom Unit states.
- Staff cannot mutate Unit or Category.
- Cross-shop Unit/Category substitution rejected in application and database layers.
- Disabled Unit cannot be selected for a new Product.
- Existing Product's disabled Unit reference remains unchanged.
- Referenced Unit/Category cannot be hard-deleted.
- Duplicate Unit code/name and Category name rejected within a shop.

### Barcode
- Zero Barcodes valid; 1–100 valid; 101st rejected.
- Concurrent add requests cannot exceed 100.
- Same-shop duplicate rejected, including race condition.
- Same barcode in different shops accepted.
- Leading zeroes, punctuation and case preserved.
- Outer whitespace trimmed; internal whitespace/control chars rejected.
- UPC-A and EAN-13 not silently merged.
- Removal writes audit history and frees active assignment value.
- Inactive Product not returned from future-selection lookup.

### Tenant, audit and regression
- Missing CurrentShop fails closed.
- Cross-shop IDs cannot be read or mutated.
- Request-supplied shop_id, actor ID or role cannot override context.
- Every approved mutation creates audit with actor/time/before-after data.
- Audit failure rolls back business write.
- Product Master operations do not create Sales, Financial Transactions, Payments, Ledger Entries or Stock Movements.
- Existing financial tests, Pint and frontend build remain green.

## 10. Explicit non-goals

No purchases, suppliers, batches, expiry enforcement, FEFO, stock balance, stock ledger, Sale product lines, financial amount changes, stock deduction, returns, adjustments, camera scanner or QR pairing.

## 11. Approval checklist

Product Owner approval recorded for:
1. Standard Unit starter catalogue and Hindi display names with language-neutral short codes in Section 2 — APPROVED.
2. Logical schema, API contracts, UI behavior and migration rollout — APPROVED.
3. Existing-shop backfill and new-shop provisioning strategy — APPROVED.
4. Test and acceptance criteria — APPROVED.

The Product Owner has approved this implementation specification, including Hindi Unit display names. This authorizes implementation within the documented scope; production migration, destructive database operations and production deployment still require separate explicit approval.


## 11. As-built delivery and acceptance record — 2026-12-07

### 11.1 Implemented components

The approved Phase 2 scope is delivered in the dedicated `App\\Modules\\Inventory` module:

- Domain models: Product, ProductCategory, Unit and ProductBarcode, with tenant-aware persistence.
- Application services: SaveProduct, ManageCategory, ManageUnit, ManageProductBarcodes, ProductDirectoryQuery, ProvisionShopUnits and InventoryAudit.
- Web workspace and API controllers/resources/requests for Product, Category, Unit and Barcode operations.
- Migration: `2026_12_05_000001_create_inventory_product_master_tables.php`.
- Tables: `products`, `product_categories`, `units` and `product_barcodes`.
- Shop-specific Hindi standard Unit catalogue is provisioned for existing shops and new shops; provisioning is idempotent and preserves shop activation choices.
- Product search covers Product Name, Product Code and Barcode. Product management uses the shared workspace/drawer and searchable Category/Unit selectors.
- Product and reference lifecycle changes, price changes and Barcode add/remove operations are recorded through the existing audit log.
- Barcode values remain strings, preserve leading zeroes/case/punctuation, and active values are unique within a shop. Removed assignments retain history and can be reassigned.

### 11.2 Verification evidence

- Exact merged `main` commit: `1a18ea7eff765904f0920fb88215a83d5279a037`.
- GitHub Actions Laravel CI: [run 47781739471](https://github.com/thecoderway/kisan-khata/actions/runs/47781739471), completed successfully on the exact `main` commit. The workflow job for tests, formatting and frontend build succeeded.
- `tests/Feature/Inventory/ProductMasterApiTest.php` contains eight feature test methods; the exact-head full CI workflow passed.
- Product Owner browser verification confirmed Product form Category and Unit selectors behave like the searchable Customer selector.
- Local verification reported by the Product Owner: `git status` clean, local `main` at the same commit, migrations up to date (`Nothing to migrate`), `optimize:clear` successful and `npm run build` successful.

### 11.3 Acceptance boundary

Phase 2 acceptance covers Product Master and manual Barcode management only. It does not implement stock quantities or any of the following: Opening Stock, Purchase, Suppliers, Batches, batch cost, expiry enforcement, Stock Ledger/Movements, FEFO, low-stock/expiry alerts from live stock, negative-stock prevention, Sale Form product selection, stock deduction, camera scanning, QR pairing, returns or adjustments.

No existing Sale, Payment, Payment Allocation, Customer Ledger, financial transaction, projection or late-fee/interest record is created or changed by Product Master operations. No production deployment is claimed.

**Inventory Phase 2 result: COMPLETE / accepted for the documented delivered scope. Inventory Phase 3 remains NOT STARTED and requires its own reviewed design/approval gate.**
