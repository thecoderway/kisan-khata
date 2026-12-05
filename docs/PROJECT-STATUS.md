
## 38. Inventory Initiative — Existing Project Audit and Product Master Architecture proposal (2026-12-05)

**Workstream status:** Inventory Phase 1 Existing Project Audit COMPLETE. Inventory Phase 2 Product Master + Barcode Management is NOT STARTED. Inventory Architecture is documented as PROPOSED and awaits Product Owner approval.

**Repository/CI baseline inspected:** main at d7a24f685c9df34f15b28b33396937a6b6d1209f. GitHub reported only main as a branch, no open PRs, and the latest Laravel CI run #2508 (ID 47131611365) completed successfully. This is a GitHub snapshot; local workspace synchronization is not independently re-verified by this documentation task.

### Existing Project Audit findings

- Read-only inspection found no implemented Product, Product Category, Unit, Barcode, Purchase, Batch, Stock Movement or Inventory domain in the inspected application, migration, route, resource and test paths.
- Existing Sales are amount-based and the sales table has no product-line or stock-allocation relationship.
- Sale API and posting behavior live under app/Modules/Financial; app/Modules/Sales remains a placeholder.
- FinancialTransactionService::executeForCustomer() wraps the financial operation in DB::transaction(), locks Customer then CustomerAccount, executes the idempotent operation inside the transaction and configures three transaction attempts.
- Tenant foundation uses CurrentShop, ResolveCurrentShop, BelongsToCurrentShop, TenantOwnedBuilder and composite shop-scoped database constraints.
- Existing Sale amount validation requires a positive amount. The proposed product-sale rule allowing a zero final amount conflicts with the current financial rule and remains a separate unresolved approval item.

### Inventory architecture proposal

The proposal is in docs/inventory/01-product-master-barcode-architecture-proposal.md on the documentation branch. It proposes a separate Inventory domain, with Product Master and manual Barcode management as the first implementation scope. It excludes purchases, stock balances, batches, FEFO, Sale integration, camera scanning, returns and adjustments.

The proposal defines logical Product, Product Category, Unit and Product Barcode entities; tenant-safe relationships; the existing drawer/API conventions; audit expectations; Product Master and Barcode acceptance tests; and the decisions that require Product Owner approval. The proposal does not authorize migrations or application code.

### Approval gates

Before Inventory Phase 2 implementation:
1. Approve or amend the proposed domain model and scope.
2. Decide whether Product Code is optional or required, Unit Master ownership/customization and the allowed unit list, quantity precision, Product name language/storage, Barcode normalization, and zero-price Product behavior.
3. Approve the full Owner/Manager/Staff permission matrix for Product creation/editing, Categories and Barcodes. The confirmed rule remains: Owner and Manager may change Product Selling Price; Staff may not.
4. Approve audit scope and the Product deactivation behavior.
5. Convert the approved design into a migration specification, API contract and detailed test plan.

**No application code, migration, database record or production data was changed for this Inventory Initiative documentation proposal.** The official roadmap numbering in docs/10-development-roadmap.md is unchanged: its Phase 2 remains the already completed Multi-Tenancy Foundation. Inventory work is tracked separately to avoid changing historical phase references.
