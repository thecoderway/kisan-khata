# Inventory Phase 6 — Returns, Adjustments and Old Sale Revision

**Status:** Product Owner-approved specification; implementation partially delivered and CI-verified as of 2026-12-11  
**Baseline:** `main` at `67bf1c30818fbd79ec01af15c32bebcecfe7aaee`  
**Workstream:** Inventory Initiative (separate from official roadmap phase numbering)  
**Date:** 2026-12-10

## 1. Purpose and boundaries

Deliver audited correction workflows on top of the existing immutable stock movement ledger. Reuse the current `StockMovementPostingService`, batch projection synchronization, tenant-aware models, document numbering/idempotency conventions and reconciliation service. Do not create a second stock balance engine.

The following already exist and must not be rebuilt:
- Customer Return, including partial returns, financial settlement choices, stock dispositions, eligibility, history and reconciliation.
- Sale Product-line revision with compensating stock movements.
- Immutable stock movements, batch-level ledger balance and stock reconciliation.

Phase 6 fills the remaining gaps: manual stock adjustment, supplier return, independent damage/expiry write-off, and a narrowly scoped audit of Old Sale Revision limitations.

No Phase 6 workflow may change Customer balances, Sale principal, Payments, Payment allocations, Financial ledger, late fees/interest or settlements.

## 2. Approved authorization

| Role | Read | Create / post |
|---|---:|---:|
| Owner | Yes | Yes |
| Manager | Yes | Yes |
| Staff | Yes | No |

Enforce this server-side for every API action. Derive Shop from authenticated CurrentShop; never accept client-supplied `shop_id`. Reject cross-Shop Product, Batch, Supplier, Purchase and document references.

## 3. Manual Stock Adjustment

### 3.1 Adjustment directions

- Increase: `adjustment_in`.
- Decrease: `adjustment_out`.

Every adjustment requires Product, positive quantity (DECIMAL(18,3)), effective timestamp, reason and actor. Quantity precision beyond three decimal places is rejected. Decreases must be fully covered by the selected Batch's ledger balance; no negative stock or partial posting.

### 3.2 Increase into an existing Batch

- User selects an existing Batch belonging to the selected Product and current Shop.
- Post `adjustment_in` against that Batch.
- Preserve Batch Code, dates, unit cost and all historical metadata; do not edit the existing Batch.
- This option is available only when the physical goods can be positively identified as that exact Batch. UI must not silently infer the Batch.

### 3.3 Increase as a new Adjustment Batch

- Create a new Batch with `remaining_qty = 0`; stock enters only through the immutable movement.
- Record Batch Code (optional, following existing batch identity rules), received/effective date, manufacturing date (optional), expiry date where Product requires it, and unit cost (DECIMAL(18,4), non-negative).
- Use a distinct `created_from_type` / source reference for the Adjustment document and line.
- Enforce the existing Product+Batch identity and cost-layer uniqueness conventions. Do not merge distinct cost layers.
- Post `adjustment_in` to the new Batch in the same transaction as document posting.
- Do not mutate Product selling price or Purchase records.

### 3.4 Posting contract

Use Draft -> Posted, immutable after posting. Reserve idempotency for the complete document request; same key + same payload replays the original result, changed payload conflicts. Lock document, Products in ascending ID, then Batches in ascending ID. Persist the document, lines, Batch creation (if applicable), movements and Posted state atomically. Reconcile batch projections from movements.

## 4. Independent Damage / Expiry Write-off

- Separate audited write-off document with one or more Product/Batch lines.
- Damage uses `damage_out`; expiry uses `expiry_out`.
- Each line requires a positive quantity and reason; the document requires effective date and actor.
- Validate Product/Batch ownership and available ledger quantity under locks; reject the complete document if any line is insufficient.
- Write-off is Draft -> Posted and immutable; posting and movement creation are atomic and idempotent.
- Expired disposition is not a Saleable return and never increases available stock.
- Customer Return's existing Damaged/Expired disposition remains unchanged; do not duplicate or reroute that workflow.

## 5. Supplier Return

- Separate Supplier Return document, Draft -> Posted, immutable.
- Must reference a Shop-owned Supplier and the original received Product Batch; where linked Purchase provenance exists, preserve Purchase and Purchase Item references.
- Post `supplier_return_out` against the selected Batch; validate available ledger quantity under locks.
- No Supplier payable, supplier payment, purchase-accounting or Financial ledger entries are introduced.
- Supplier Return must not change Customer balances, payments or late fees.

**Resolved Product Owner policy (2026-12-11):** Supplier Return is permitted only for Batches created by a posted Purchase. Opening Stock Batches and adjustment-created Batches are ineligible. The selected Purchase must belong to the same Shop and its Supplier must match the Supplier Return document. New Supplier Returns may select active Suppliers only; an inactive Supplier cannot be newly selected. Historical Supplier Return and Purchase records must continue displaying the original Supplier name/details after deactivation. The existing approved Phase 3 design continues to exclude supplier payables, supplier payments and Financial ledger entries.

## 6. Old Sale Revision audit and constraints

- Do not rebuild the existing Sale Revision service or UI.
- Audit current revision eligibility, original batch lineage, compensating movement behavior, Customer Return lock, and financial-event locks.
- Preserve all original Sale item snapshots and stock movements.
- A Customer Return continues to prohibit subsequent Sale Revision.
- Do not expand revision to Sale amount, Sale date, Payment, allocation, ledger or late-fee changes without a separate approved decision.
- Implement only demonstrable missing behavior that is already covered by approved requirements; unresolved policy gaps require Product Owner approval.

## 7. Shared integrity requirements

- Append-only Stock Movement; never update/delete posted movements.
- `product_batches.remaining_qty` remains a projection, never the source of truth.
- All writes are transactional, retry-safe, idempotent and concurrency-safe.
- Lock in deterministic order: document, Products ascending, Batches ascending; verify compatibility with the existing lock order before coding.
- No negative stock; no partial multi-line posting.
- Shop-local date/time handling; preserve both effective time and posted time.
- Every document records actor, reason, status, posted_at and posted_by.
- Audit all draft changes and posting actions using established project conventions.
- Do not accept client-supplied actor, Shop, movement direction, movement type, source references or status as authoritative.
- Preserve Customer Return, Purchase, Opening Stock, Sale Posting and Sale Revision behavior.

## 8. Proposed API/UI surfaces

Exact route naming must follow the existing versioned inventory API conventions discovered during implementation.

- Adjustment register, draft create/detail, post.
- Supplier Return register, draft create/detail, post.
- Damage/Expiry Write-off register, draft create/detail, post.
- Shared document history/detail; Staff read-only.
- Inventory workspace navigation and forms using existing Tabler patterns and asynchronous drawer conventions.

No camera/scanner work is included; Inventory Phase 5 remains unauthorized.

## 9. Test matrix

For each document type:
1. Owner can create and post.
2. Manager can create and post.
3. Staff can read but cannot create, edit or post.
4. Cross-Shop Product/Batch/Supplier/Purchase/document references are rejected without mutation.
5. Missing/invalid reason, quantity, date and required batch metadata are rejected.
6. Quantity precision > 3 decimals is rejected.
7. Insufficient stock rejects the entire document and leaves no partial movements.
8. Same idempotency key and same payload replays; changed payload conflicts.
9. Concurrent posting cannot oversell a Batch or duplicate movements.
10. Posted documents and movements cannot be edited/deleted.
11. Batch projection equals immutable ledger after posting.
12. Financial tables and Customer projections remain unchanged.

Additional cases:
- Adjustment into an existing Batch preserves all original Batch metadata.
- New Adjustment Batch starts at zero and receives stock only through `adjustment_in`; required expiry is enforced.
- New Adjustment Batch cost is non-negative and uses four-decimal precision.
- Damage and Expiry write-offs create the correct movement type and decrease only the selected Batch.
- Supplier Return records source provenance and creates only `supplier_return_out`.
- Old Sale Revision regression covers quantity reduction/increase, FEFO/lineage, Customer Return lock, financial-event lock and reconciliation.

## 10. Delivery sequence

1. Manual Stock Adjustment (existing Batch increase, new Adjustment Batch increase, decrease).
2. Independent Damage/Expiry Write-off.
3. Supplier Return under the resolved Purchase-only / active-Supplier policy above.
4. Old Sale Revision gap audit and only approved missing behavior.
5. Consolidated Inventory + Financial regression, Pint and frontend build.

Update the roadmap and Project Status only when the relevant scope is actually implemented, CI-verified and Product Owner accepted. No production release is implied.


## 11. Implementation progress — 2026-12-11

**Status: PARTIALLY IMPLEMENTED; not a Phase 6 closeout.** The following scope is present on `main` at `67bf1c30818fbd79ec01af15c32bebcecfe7aaee`. Exact-head GitHub Actions CI run [48731937525](https://github.com/thecoderway/kisan-khata/actions/runs/48731937525) completed successfully. The Product Owner also confirmed locally that all three Draft Save actions work and supplied a successful fast-forward sync (`0 0`) and Vite production build on this baseline.

### Delivered and CI-verified

- Manual Stock Adjustment API and Inventory workspace UI: existing-Batch increase, new Adjustment Batch increase, decrease, draft/post workflow and audited stock movements.
- Independent Damage/Expiry Write-off API and Inventory workspace UI, with separate movement types and posting workflow.
- Supplier Return API, persistence and Inventory workspace register/form UI: Purchase-batch-only eligibility, posted Purchase provenance, matching Supplier, active Supplier requirement for new returns, and stock-only posting with no Supplier payable/payment or Financial ledger entries.
- All three draft-save controls were manually confirmed by the Product Owner: Stock Adjustment, Damage/Expiry Write-off and Supplier Return.
- Sale Revision regression coverage for rejected empty product-line revision, Owner-only authorization (Manager/Staff denied), Customer Return dependency, duplicate idempotency retry, and cross-Shop Product rejection.
- Existing Sale Revision implementation remains limited to Product-line corrections and compensating stock movements; financial Sale amount/date, Payment, allocation, Customer Ledger and late-fee/interest logic remain outside this workstream.

### Remaining work / acceptance boundary

- Run the consolidated Inventory + Financial regression review across Customer Return, Sale Revision, Stock Adjustment, Damage/Expiry Write-off and Supplier Return.
- Product Owner acceptance of complete end-to-end posting workflows (beyond the confirmed Draft Save actions) remains pending.
- Phase 6 must remain **IN PROGRESS** until the consolidated regression review and Product Owner acceptance are complete.
- No production migration, production data mutation, deployment or release is claimed.


## 12. Phase 6 acceptance closeout — 2026-12-29

**Status: COMPLETE / Product Owner accepted.** On 2026-12-29, the Product Owner confirmed the complete Phase 6 posting/history workflows and consolidated Inventory–Financial regression acceptance. This supersedes the dated Section 11 progress snapshot, which correctly recorded the implementation as partial at that earlier baseline.

Accepted workflow scope includes:

- Stock Adjustment: draft, posting, stock movement/history and validation behavior.
- Damage/Expiry Write-off: draft, posting, immutable movement/history and stock reduction.
- Supplier Return: posted-Purchase-batch-only source, matching Supplier, active-Supplier selection for new documents, stock-only posting and no supplier payable/Financial ledger entry.
- Customer Return interactions with Inventory stock and existing financial behavior.
- Controlled Sale Revision interactions, including compensating stock movement and the approved Customer Return / financial-event restrictions.
- Consolidated regression confirming Inventory posting and history do not corrupt Customer balances, Payment allocation, Financial ledger, interest or late-fee behavior.

This closeout records the Product Owner's acceptance. It does not invent a new business rule, claim a new independent test run, or imply production deployment. Automated CI evidence remains tied to the merged implementation commits and the repository workflow history. Inventory Phase 8 regression acceptance is separately recorded in Project Status §48.
