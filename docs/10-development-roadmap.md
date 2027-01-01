# Kisan Khata — Development Roadmap

**Document Version:** 2.2  
**Status:** Approved  
**Delivery Approach:** Incremental Development  
**Architecture:** Modular Monolith  
**Backend:** Laravel 13  
**Database:** MySQL 8.4  
**PHP:** 8.3

---

## 1. Purpose

This roadmap defines the recommended development sequence for Kisan Khata.

Development must proceed in small, independently verifiable phases.

The application must be developed according to the approved product requirements, business rules, accounting engine, database architecture, multi-tenancy, security, UI/UX, API and testing documents.

Do not ask an AI coding agent to build the entire application in one operation.

Every development phase must have:

- Clear objectives.
- Defined scope.
- Dependencies.
- Database changes.
- Implementation tasks.
- Automated tests.
- Security considerations.
- Acceptance criteria.
- Completion status.

## 2. Development Strategy

Use the following development cycle:

1. Inspect the existing codebase.
2. Read relevant approved documentation.
3. Identify dependencies and existing implementation.
4. Prepare a small implementation plan.
5. Identify conflicts with approved architecture.
6. Obtain approval for significant changes.
7. Implement one manageable feature.
8. Write automated tests.
9. Run relevant tests.
10. Review security and tenant isolation.
11. Review database integrity.
12. Update documentation and project status.

### Important implementation rules

- Existing working functionality must not be removed without approval.
- Approved business rules must not be silently changed.
- Financial calculations must remain backend-controlled.
- Database changes must follow the approved database architecture.
- All tenant-owned data must remain isolated by shop.
- Every significant feature must have automated tests.
- Do not claim completion without executing the relevant tests.

## 3. Phase 0 — Existing Project Audit and Foundation

### Objectives

- Inspect the existing Laravel application.
- Confirm PHP, Laravel and MySQL versions.
- Review existing database migrations.
- Review installed packages.
- Review current authentication implementation.
- Review current application structure.
- Review Docker and development environment.
- Identify existing functionality and incomplete modules.
- Establish baseline testing and code quality checks.

### Deliverables

- Existing codebase audit.
- Architecture gap report.
- Development environment verification.
- Baseline test results.
- Initial implementation backlog.

### Acceptance criteria

- Application starts successfully.
- Database connection works.
- Existing migrations are understood.
- Existing tests have been executed.
- Existing functionality is documented.
- No existing feature is accidentally removed.

## 4. Phase 1 — Authentication and Shop Foundation

### Objectives

- Shop Owner registration.
- Shop creation.
- Mobile OTP authentication.
- Email/password authentication.
- User profile.
- Shop profile.
- Owner account setup.
- Authentication security.

### Business rules

- One user belongs to exactly one shop.
- One user has exactly one role.
- Roles are Owner, Manager and Staff.
- No multi-shop switching or membership model.
- Shop user limits:
  - 1 Owner.
  - 2 Managers.
  - 5 Staff.

### Deliverables

- Authentication module.
- Shop module.
- User module.
- OTP verification.
- Email/password login.
- User-shop relationship.
- Authentication tests.

### Acceptance criteria

- Users can authenticate using approved login methods.
- Shop registration creates the correct Owner relationship.
- A user cannot belong to multiple shops.
- User role is enforced.
- OTP expiration and rate limiting work.
- Unauthorized shop access is rejected.

## 5. Phase 2 — Multi-Tenancy Foundation

### Objectives

- Centralized authenticated shop context.
- Tenant-aware models.
- Tenant-aware database queries.
- Tenant authorization.
- Tenant-aware file storage.
- Tenant-aware cache keys.
- Tenant-aware background jobs.

### Deliverables

- CurrentShop or equivalent shop-context abstraction.
- Tenant middleware or equivalent request context.
- Tenant-scoped query mechanism.
- Tenant ownership validation.
- Cross-tenant security tests.

### Acceptance criteria

- Every tenant-owned record is scoped to the authenticated user's shop.
- Client-provided shop IDs cannot bypass authorization.
- Shop A cannot access Shop B data.
- Background jobs establish explicit tenant context.
- Tenant isolation tests pass.

**This phase must be completed before exposing customer and financial modules to multiple shops.**

## 6. Phase 3 — Roles and User Management

**Status: Complete — accepted on `feat/tenant-isolation-foundation` (2026-11-24).**

### Objectives

- Owner-only creation and administration of Manager and Staff accounts.
- Role-based access control for Owner, Manager and Staff.
- User activation, deactivation and reactivation.
- Owner-only Manager/Staff role changes.
- Active-user capacity enforcement and concurrency protection.
- Role-specific customer permissions and Staff visibility for Managers.
- Audit history for user lifecycle and role changes.

### Deliverables

- User management screens.
- User management services.
- Policies and authorization rules.
- Role-specific navigation.
- Role authorization tests.

### Acceptance criteria

- Owner has full permitted shop access and is the only role allowed to administer Manager/Staff accounts.
- Manager can view the Staff list and active/deactivated status only; Manager cannot create, deactivate, reactivate, or change user roles.
- Staff can view, add and edit customer profile information, but cannot delete customers or edit/delete posted financial transactions.
- Manager and Staff cannot edit posted financial transactions.
- Only Owner may initiate an eligible controlled Sale revision or Payment reversal/replacement; direct edits to posted transactions are prohibited.
- Active capacity is limited to one Owner, two Managers, five Staff and eight shop users total.
- Deactivated Manager/Staff accounts release role and total active-user capacity while retaining their accounts and audit history.
- Reactivation is rejected when the target role or total active-user capacity is full.
- Concurrent creation, reactivation and role changes cannot exceed capacity.
- Only Owner can change Manager/Staff roles; role changes enforce destination capacity atomically and are audited.
- The sole active Owner cannot be deactivated or demoted through ordinary shop-user management; ownership transfer remains a separately authorized and audited process.
- User lifecycle and role-change authorization is enforced server-side for both web and API requests.

### Acceptance evidence and implementation boundary

- Owner-only account creation, deactivation, reactivation and Manager/Staff role changes are enforced in application services and policies for Web and API.
- Manager's Staff directory projection contains only `id`, `name`, `role` and `is_active`; Owner-only fields and controls are not exposed to Managers.
- Capacity checks are serialized by a MySQL shop-row lock and execute within the lifecycle transaction.
- Deactivation retains the account and audit history, revokes Sanctum tokens and database sessions atomically, and fails closed for unsupported session configuration.
- Audit history is append-only through Eloquent model and bulk mutation paths and is tenant-scoped and Owner-only.
- Customer-profile permissions and posted Sales/Payments correction permissions are the role contracts for later Customer/Sales/Payments modules. Those domain modules are not part of this Phase 3 implementation; they must enforce ADR-0010 server-side and provide domain-specific tests when introduced. Do not create those modules as part of Phase 3.
- Ownership transfer is expressly excluded from ordinary Phase 3 user administration.

**Verification:** GitHub Actions Laravel CI run #19, [run `45353098904`](https://github.com/thecoderway/kisan-khata/actions/runs/45353098904), commit `d9512f3370bb65f30232e329b745fa2d393a2974`, successful on MySQL 8.4: 90 Pint files; Composer validation and Vite build passed; MySQL row-lock test 1/2 assertions; remaining suite 138/430; combined 139 tests, 432 assertions, zero failures and zero skipped.

## 7. Phase 4 — Customer Management

### Objectives

- Customer creation.
- Customer editing.
- Customer listing.
- Customer search.
- LGD-backed State, District, Subdistrict and Village selectors.
- Shop Profile location editing by the Shop Owner.
- Preselect the shop's current location when creating a customer, while allowing the user to override it.
- Store customer location independently; shop location changes must not modify existing customers.
- Customer details.
- Hindi and English data handling.
- Automatic translation support.

### Customer fields

- Name — required.
- Mobile — optional.
- State, District, Subdistrict and Village LGD codes — optional.
- Address — optional.
- Notes — optional.

### Language requirements

- Preserve original entered text.
- Preserve original language.
- Store Hindi translation separately.
- Store English translation separately.
- Allow translation corrections.
- Never overwrite original text with automatic translation.

### Deliverables

- Customer database tables and tenant-scoped location fields.
- Shop Profile location fields and Owner-authorized edit workflow.
- Read-only geographic lookup services/API for cascading selectors.
- Customer model and services.
- Customer policies.
- Customer controllers and API endpoints.
- Customer UI with shop-location preselection and customer override.
- Automatic translation provider integration is excluded from the current Product Owner scope (2026-12-29).
- Customer and geographic hierarchy tests.

### Acceptance criteria

- Authorized users can manage customers.
- Shop Owner can change shop location using hierarchical selectors.
- New customer forms preselect the current shop location where available.
- Users can override or clear customer location.
- Customer location is saved independently and remains unchanged when shop location changes.
- Location hierarchy is validated against the LGD master data.
- Search works in Hindi and English.
- Original and translated text remain separate.
- Tenant isolation is enforced.
- Pagination and filters work.

## 8. Phase 5 — Financial Foundation and Accounting Engine

> **Superseded baseline:** This legacy section is retained for historical roadmap context only. ADR-0012 and Section 24 control Phase 5 scope and behavior. No advances are supported; internal FIFO allocation is required; posted transaction corrections follow controlled revision/reversal workflows.

**This is one of the most critical development phases.**

### Objectives

- Implement financial transaction foundation.
- Implement decimal-safe money handling.
- Implement consolidated customer outstanding.
- Implement ledger entries.
- Implement financial posting.
- Reject excess payments; do not implement customer advance balances.
- Implement audit history.
- Implement idempotency.
- Implement concurrency protection.

### Accounting architecture

The accounting engine must support:

- Sales.
- Payments.
- Consolidated outstanding.
- Interest.
- Excess-payment rejection (no advance balance).
- Settlements.
- Corrections.
- Running customer ledger.

### Consolidated balance rules

- Customer-facing payments remain consolidated and are internally allocated FIFO across eligible Sales.
- A payment first triggers eligible interest calculation through the payment date.
- The received payment is deducted from total payable.
- Remaining balance is carried forward from the payment date.
- New sales preserve their own sale dates.
- Excess payment is rejected in full before posting.
- Multiple payments on the same date must not duplicate interest.

### Deliverables

- Financial transaction services.
- Ledger posting services.
- Consolidated balance calculation.
- Excess-payment rejection.
- Database migrations.
- Audit services.
- Idempotency mechanism.
- Concurrency protection.
- Financial unit and integration tests.

### Acceptance criteria

- Financial posting is atomic.
- Duplicate posting is prevented.
- Monetary calculations use safe decimal arithmetic.
- Consolidated outstanding is correct.
- Excess payments are rejected without creating financial postings.
- Ledger entries reconcile with financial transactions.
- Same-day multiple payments are handled correctly.
- Audit history is preserved.

**Do not begin full production sales and payment workflows until the financial foundation passes its critical tests.**

### Phase sequencing clarification — work delivered early within Phase 5 (2026-11-27)

The official roadmap phase numbers remain unchanged, but some capabilities originally listed under Phases 6–9 were implemented early as part of the Phase 5 financial foundation and Batch 7 workspace/API delivery. Current `main` already contains Sales and Payments posting/list/detail APIs and UI, customer ledger/projection/reconciliation foundations, interest calculation/policy and annual settlement services, and financial authorization/audit endpoints. PRs #53–#56 subsequently refined Sales/Payments customer selection, server-side tables/filters/pagination and asynchronous drawers.

This early implementation does **not** mean formal Phase 6–9 acceptance is complete. After Phase 5 sign-off, the team must map each later-phase deliverable against the existing code and tests, mark already-delivered scope as reused, and implement only genuine gaps. Do not recreate modules or duplicate migrations/services merely to follow the original phase order. Product Owner browser acceptance for Phase 5 remains open until fresh-Shop tenant isolation and role/workflow checks are recorded in `docs/PROJECT-STATUS.md`.

## 9. Phase 6 — Credit Sales

### Objectives

- Sale creation.
- Sale validation.
- Sale posting.
- Sale listing.
- Sale details.
- Crop/season tagging.
- Optional bill upload.
- Owner-authorized correction.

### Sale information

- Customer.
- Sale date.
- Amount.
- Description.
- Optional crop or season tag.

A product category or sale type is not mandatory.

### Deliverables

- Sales module.
- Sale migrations.
- Sale services.
- Sale controllers and API endpoints.
- Sale forms and listing.
- Private bill attachments.
- Audit integration.
- Sales tests.

### Acceptance criteria

- Authorized users can record sales.
- Posted sales update consolidated customer outstanding.
- Original sale date is retained.
- Owner can request a controlled revision for an unlocked Sale; direct edits are prohibited and locked Sales cannot be corrected in the approved scope.
- Manager and Staff cannot edit or delete posted sales.
- Owner corrections retain old and new values in audit history.
- Corrections trigger required recalculation.
- Attachments are private.

## 10. Phase 7 — Payments

### Objectives

- Payment recording.
- Payment processing.
- Payment history.
- Payment receipt upload.
- Consolidated balance update.
- Excess-payment rejection; no advance balance.
- Owner-authorized correction.

### Payment processing flow

1. Validate payment details.
2. Lock or otherwise safely protect the customer's financial account during processing.
3. Calculate eligible interest through the payment date.
4. Determine total payable.
5. Mark the interest checkpoint Settled and recompute total payable.
6. Reject the entire Payment before posting if it exceeds outstanding principal plus posted unpaid interest.
7. Allocate accepted Payment FIFO across oldest eligible Sales, applying the effective per-Sale waterfall.
8. Persist Payment, allocations and ledger postings atomically; reconcile projection and commit.
9. Return the resulting balance.

### Deliverables

- Payments module.
- Payment services.
- Payment controllers and API endpoints.
- Receipt upload.
- Payment history.
- Idempotency integration.
- Audit integration.
- Payment tests.

### Acceptance criteria

- Payments are posted exactly once.
- Customer-facing payments remain consolidated and are internally allocated FIFO across eligible Sales.
- Same-day multiple payments do not duplicate interest.
- Excess payment is rejected; no advance balance is created.
- Concurrent payment requests preserve balance consistency.
- Only Owner may initiate Payment reversal and optional replacement; direct edits to posted Payments are prohibited.
- Corrections preserve immutable audit history.
- Financial balances reconcile.

## 11. Phase 8 — Customer Ledger

### Objectives

- Customer account ledger.
- Opening balance.
- Sales display.
- Payment display.
- Interest entries.
- Settlement entries.
- No advance balance (excess payments are rejected).
- Adjustments and corrections.
- Running balance.
- Date filters.
- Printable ledger.

### Deliverables

- Customer ledger service.
- Ledger UI.
- Ledger API.
- Running balance calculation.
- Printable ledger layout.
- Ledger tests.

### Acceptance criteria

- Ledger displays the complete consolidated account.
- Payments are not shown as allocations against individual sales.
- Carried-forward balance is correct.
- New sales preserve their own dates.
- Running balances are deterministic.
- Ledger matches the accounting engine.
- Hindi and English printing work.

## 12. Phase 9 — Interest Engine

### Prerequisites

- Financial foundation completed.
- Consolidated payment model implemented.
- Interest business rules finalized.
- Interest date-boundary and rounding decisions approved.

### Objectives

- Interest policy management.
- Monthly interest rate.
- Grace period.
- Customer-specific interest rate.
- Capitalization policy.
- Actual-days/30 calculation.
- Calculation history.
- Annual auto settlement.
- Interest transparency.

### Approved delivery batches

1. **Batch 9A — Calculation History API:** secure, tenant-scoped, role-authorized read-only API for interest runs and calculation items, exposing policy version, cutoff date and posted interest. Reads must not recalculate, post or mutate financial records.
2. **Batch 9B — Interest Transparency UI:** customer-wise interest calculation history and a transparent calculation breakdown based on persisted calculation records.
3. **Batch 9C — Regression Coverage:** regression scenarios for grace period, policy changes, capitalization, payment waterfall, rounding and same-day settlement.
4. **Batch 9D — Acceptance:** automated tests, UI verification and financial reconciliation.

Begin Phase 9 with a read-only audit of the existing interest models, calculation runs/items, policy versioning, calculation/posting services, cutoff semantics, ledger links, APIs, UI, authorization, tenant isolation and tests. Reuse existing foundations; do not create a second interest engine or duplicate calculation history. Preserve approved calculation rules. No production operation or deployment is included.

### Approved calculation basis

`Interest = Eligible Base × (Monthly Rate / 100) × (Eligible Days / 30)`

### Interest calculation events

Interest calculation must occur on:

1. Customer payment.
2. Two configured annual auto-settlement dates.

It must not be repeatedly posted by an ordinary daily/monthly background interest job.

### Deliverables

- Interest policy models.
- Policy versioning.
- Interest calculation service.
- Interest posting service.
- Interest calculation history.
- Owner-only policy management.
- Interest API.
- Interest tests.

### Acceptance criteria

- Calculations are deterministic.
- Actual elapsed days are used.
- Grace period is respected.
- Historical policies are preserved.
- Capitalized and separate interest configurations work correctly.
- Same-date payment and auto settlement do not duplicate interest.
- Interest calculations are explainable.
- Boundary and rounding tests pass.

## 13. Phase 10 — Crop-Season Settlement

**Status: REMOVED FROM CURRENT PRODUCT SCOPE — 2026-12-29.** The Product Owner has removed Crop-Season Settlement from the active product plan. Do not schedule, estimate, branch, design, implement, migrate or change financial data for this phase unless the Product Owner explicitly reopens the scope. The historical scope notes below are retained only for traceability. The existing annual-interest settlement engine must not be treated as crop-season settlement.

### Objectives

- Settlement preparation.
- Settlement calculation.
- Full settlement.
- Partial settlement.
- Carry-forward to next crop season.
- Settlement history.
- Audit history.

### Deliverables

- Settlement module.
- Settlement services.
- Settlement ledger entries.
- Settlement API.
- Settlement UI.
- Settlement tests.

### Acceptance criteria

- Full settlement is handled correctly.
- Partial settlement retains the remaining balance.
- Carry-forward preserves outstanding.
- Previous financial history remains intact.
- Interest is calculated according to approved rules.
- Duplicate settlements are prevented.
- Settlement operations are auditable.

## 14. Phase 11 — Reports, Printing and Exports

**Status: COMPLETE / ACCEPTED — 2026-11-28.** Batches 11A–11E are implemented, merged and accepted by the Product Owner. All exact-head CI checks and user-confirmed browser, print/PDF, CSV, security and reconciliation acceptance checks passed. Phase 10 remains deferred and is not a prerequisite for these non-settlement reports. A Crop-Season Settlement Report remains excluded until Phase 10 is explicitly reactivated and delivered.

### Objectives

- Shop-wide Customer Outstanding Report.
- Sales Register / Sales Summary Report.
- Payment Register / Collection Summary Report.
- Interest Calculation / Posted Interest Report.
- Customer Ledger print and downloadable statement improvements where needed.
- PDF print/export for approved report types.
- CSV export and an evaluated Excel-compatible export path.
- Consistent date, customer, status and payment-method filters where relevant.

### Existing capability review (2026-11-27)

- Sales API already provides tenant-scoped listing, customer/date/search filters, stable sorting and pagination.
- Payments API already provides tenant-scoped listing, customer/date/method/search filters, stable sorting and pagination.
- Customer Ledger API already returns consolidated customer-facing payment rows and principal/interest running balances; its ledger view has a Print/PDF action using the existing browser print flow and fetches all ledger pages for a statement.
- Interest Calculation History API already provides customer-scoped run/item history, date filters and pagination from persisted calculation records.
- Financial workspace already has Sales, Payments, Ledger, Interest, Reconciliation and Audit sections.
- No dedicated shop-wide reporting module, aggregate report endpoints, general report centre, CSV/XLSX export workflow or server-generated PDF reporting service was found in the inspected current-main routes/controllers/views/assets.
- `composer.json` currently requires Laravel, Sanctum and Brick Math; no dedicated PDF or Excel/XLSX export package is currently declared. Do not add a package until format, security, operational and maintenance needs are evaluated and approved.

### Delivered batch record (all batches accepted 2026-11-28)

**11A — Report definitions and read-only data contracts (COMPLETE; PR #76 merged)**
- Confirm report columns, date semantics, status treatment, totals, grouping and role visibility.
- Map each metric to existing posted financial records / immutable ledger data and existing policy-calculation records.
- Define as-of outstanding semantics and treatment of reversals/replacements before coding.
- Produce sample report layouts and reconciliation equations; no writes or new accounting calculations.

**11B — Core financial report APIs and report centre UI (COMPLETE; PR #77 merged)**
- Implement read-only, tenant-scoped endpoints and UI for Customer Outstanding, Sales, Payments and Interest reports.
- Reuse existing policies, tenant context, financial records and calculation history; do not duplicate posting or interest engines.
- Add filters, deterministic sorting, pagination, empty states and totals/summary metadata.

**11C — Print and PDF output (COMPLETE; PR #78 merged)**
- Provide Hindi/English print layouts with shop/customer/date context, generated-at metadata and page numbering.
- Reuse the existing customer-ledger print conventions where appropriate.
- Decide browser-print-to-PDF versus server-generated PDF only after reviewing fidelity, page breaks, fonts, large reports and deployment constraints. No PDF library is pre-approved.

**11D — CSV and Excel-compatible export (COMPLETE; PR #79 merged)**
- Add authorized exports using the same validated filters and report definitions as on-screen results.
- Stream or chunk large datasets; enforce export limits/rate controls and prevent formula injection in CSV-compatible output.
- Evaluate native CSV plus XLSX library options; record the package/dependency decision before adding dependencies.

**11E — Reconciliation, security and acceptance (COMPLETE; PR #80 merged)**
- Verify tenant isolation, Owner/Manager/Staff visibility, date boundaries, reversals/replacements, zero/empty datasets and large-data behavior.
- Reconcile report totals to authoritative ledger/account records and persisted interest calculation/posting records.
- Verify exports match on-screen filters and totals, Hindi/English rendering, stable ordering and no financial writes.
- Run full regression suite and obtain Product Owner browser acceptance.

### Scope boundaries and dependencies

- Phase 10 Crop-Season Settlement Report is deferred with Phase 10; do not create placeholder settlement totals or infer crop-season balances.
- No new financial transaction types, ledger entries, interest postings or account projection mutations are permitted in Phase 11.
- Reports are read-only projections over existing financial source records. Any metric that cannot be reconciled to a defined source must be blocked pending an approved definition.
- Do not infer historical/as-of balances from current projections without a validated ledger-based method.
- Subscription/billing reports belong to Phase 12 unless separately approved.

### Acceptance criteria

- Every report is tenant-scoped and server-authorized; cross-shop access is denied.
- Role visibility follows existing approved policies and is tested for Owner, Manager and Staff.
- All monetary totals use decimal-safe arithmetic; no PHP floats for authoritative money.
- Report definitions, inclusive/exclusive date boundaries, reversal handling and as-of semantics are documented and tested.
- Totals reconcile to authoritative ledger/accounting records and persisted interest records.
- PDF/print and CSV/XLSX outputs match the same filters, rows and totals shown on screen.
- Hindi and English output is readable and correctly paginated.
- Large datasets are streamed/chunked safely with deterministic ordering and explicit limits.
- Read-only report viewing/export does not create or mutate financial records.
- Existing Sales, Payments, Ledger, Interest and reconciliation workflows continue to pass regression tests.

### Phase 11 final acceptance record

- PR #76 (11A) merge commit: `c8a2d67de0860bea7c00fb46d7bda7b9e7534327`.
- PR #77 (11B) merge commit: `cdcb371c8277c9000af150289a5ded4b130cd6fa`.
- PR #78 (11C) merge commit: `a2c208652cf178e9e8c171e427b53d97362dd5db`.
- PR #79 (11D) merge commit: `45297d6aeec6d25c6c4e58054cb5492adba0f56c`.
- PR #80 (11E) merge commit: `05d8ac8b0a11ba5591de77f4792ba85cbbbfb715`.
- Product Owner confirmed report UI, pagination, PDF/print, CSV export, formula-injection protection, negative decimal preservation, tenant/role security, ledger/report reconciliation and read-only behavior.
- Phase 11 introduces no new financial transaction types, ledger/interest postings, projection repairs or schema changes.
- Phase 10 Crop-Season Settlement remains deferred; do not start without explicit reactivation.
- Phase 11 acceptance does not imply production migration, deployment or release.

## 15. Phase 12 — Subscription System

**Status: COMPLETE / PRODUCT OWNER ACCEPTED — 2026-12-24.** Implementation, CI validation and manual browser acceptance are complete for the approved initial subscription model. Detailed acceptance evidence: [Phase 12 closeout](subscriptions/12f-acceptance-closeout.md).

### Delivered scope

- Shop-level subscription plans and Super Admin plan management.
- Owner subscription page and active-plan visibility.
- Global trial duration setting (Days / Months / 0); one free trial per shop.
- Default active plan selection at registration; Premium is the currently selected default.
- Manual UPI payment submission by shop owner (UTR/reference and private screenshot), followed by Super Admin review, approval or rejection. No payment gateway is integrated.
- Monthly and annual paid subscriptions, renewal and subscription history.
- Exact expiry enforcement with **no grace period** for trial or paid subscriptions.
- Expired shops become read-only; existing data and supported exports remain accessible, and owners can log out.
- Web/API write restrictions, staff/manager access boundaries, auditability and automated regression coverage.

### Approved operational configuration at acceptance

- Premium: active and default; ₹299 monthly / ₹2,999 annual.
- Standard and Free Trial catalogue plans: inactive.
- Global free-trial duration: 3 months.
- Zero-day trial setting means no trial access and does not consume the shop's one-time trial eligibility.
- Trial and paid subscription expiry are exact; no additional grace days.
- Manual UPI verification is the initial payment workflow. Live payment-gateway integration and production payment operations are excluded.

### Acceptance evidence

- Subscription foundation, plan management, owner UI, manual UPI workflow and expiry enforcement merged into `main`.
- Expiry/read-only/export/logout acceptance tests added and CI-verified (PR #178).
- Global trial duration and no-grace rules delivered (PR #179).
- Subscription plan form rendering/layout corrections delivered (PRs #180 and #181).
- Product Owner reports the complete subscription workflow is working correctly and explicitly accepts it on 2026-12-24. On 2026-12-29, the Product Owner additionally confirmed UPI configuration and end-to-end manual subscription payment workflow testing are complete and working.
- This acceptance does not claim production deployment, live payment-gateway integration, or completion of Phase 14 Production Readiness.

## 16. Phase 13 — API Finalization and Android Readiness

The API foundation should be implemented alongside the relevant backend modules. This phase verifies the complete API contract and Android readiness.

### Objectives

- Verify API versioning.
- Verify authentication.
- Verify customer APIs.
- Verify sales APIs.
- Verify payment APIs.
- Verify ledger APIs.
- Verify interest and settlement APIs.
- Verify file APIs.
- Verify API documentation.
- Verify Android-compatible token authentication.

### Deliverables

- Versioned REST API.
- API documentation.
- OpenAPI/Swagger specification, where adopted.
- API integration tests.
- Android integration readiness report.

### Acceptance criteria

- Web and Android clients use the same business logic.
- Financial calculations remain backend-controlled.
- API tenant isolation is verified.
- API authorization is verified.
- Idempotency works for financial endpoints.
- API tests pass.

## 17. Phase 14 — Production Readiness

**Current status: OPEN.** The production/security release gate remains incomplete. The current Product Owner checklist is recorded in the final “Current Product Owner Scope Update” section below.

### Objectives

- Production hosting.
- HTTPS.
- Environment configuration.
- Database backup.
- Encrypted off-site backup.
- Restore testing.
- Error monitoring.
- Application logging.
- Security review, including F-05 per-device token revocation, F-06 tamper-resistant audit logs and F-02 production environment security. F-03 Shop App security headers/Alpine CSP migration is complete through PR #240.
- Comprehensive role authorization, authenticated API-write, private-file and export security testing.
- Branch protection and required CI-check verification.
- Performance review.
- Deployment procedure.
- Recovery procedure.

### Deliverables

- Production environment.
- Deployment documentation.
- Backup automation.
- Restore procedure.
- Monitoring and alerting.
- Security review report.
- Release checklist.

### Acceptance criteria

- Production configuration is secure, including secrets, HTTPS and trusted-proxy topology.
- Security headers/CSP cover the Shop App and are verified against the production frontend.
- Per-device token revocation and tamper-resistant audit-log controls are verified.
- Role, API-write, private-file and export security tests pass.
- Branch protection and required CI checks are verified.
- Backups run successfully.
- Restore procedure has been tested.
- Tenant isolation is verified.
- Critical automated tests pass.
- Monitoring is operational.
- Deployment and recovery procedures are documented.

## 18. Phase 15 — Android Application

Android development begins after the backend API and financial behavior are stable.

### Objectives

- Android authentication.
- Customer management.
- Sales recording.
- Payments.
- Customer ledger.
- Interest information.
- Settlements.
- Reports.
- Bill and receipt uploads.
- Hindi and English UI.

### Deliverables

- Native Android application.
- API integration.
- Secure token storage.
- Mobile UI.
- Android integration tests.

### Acceptance criteria

- Android uses the same backend accounting engine.
- Android cannot independently modify authoritative balances.
- User permissions match backend roles.
- Tenant isolation remains enforced.
- Financial workflows work consistently across web and Android.

Offline synchronization is not part of the initial release. It requires a separate architecture and approval.

## 19. Indicative Development Schedule

The following estimates are planning estimates for one experienced Laravel developer. They are not delivery guarantees.

| Development area | Estimated duration |
|---|---:|
| Project audit and foundation | 3–5 days |
| Authentication and shop foundation | 5–8 days |
| Multi-tenancy | 4–7 days |
| Roles and user management | 3–5 days |
| Customer management | 4–7 days |
| Financial foundation | 7–12 days |
| Credit sales | 4–7 days |
| Payments | 5–8 days |
| Customer ledger | 4–7 days |
| Interest engine | 7–12 days |
| Crop-season settlement | 4–8 days |
| Reports and exports | 4–8 days |
| Subscription system | 5–8 days |
| API finalization | 4–7 days |
| Production readiness | 5–10 days |
| Android application | Separate estimate |

Some tasks can run in parallel after their dependencies are stable.

The actual duration depends on existing code quality, integration complexity, testing depth and unresolved business decisions.

## 20. AI-Assisted Development Rules

When using Claude Code or another AI coding agent:

1. Work on one phase at a time.
2. Provide the relevant approved documentation.
3. Ask the agent to inspect existing code before modifying it.
4. Require an implementation plan.
5. Review database migrations.
6. Review financial calculations independently.
7. Require automated tests.
8. Run tests before accepting implementation.
9. Review authorization and tenant isolation.
10. Do not allow silent changes to approved architecture.
11. Require a summary of changed files.
12. Require evidence of test execution.
13. Update project documentation after completion.

AI-generated code must be reviewed before merging.

## 21. Release Milestones

### Milestone A — Secure Shop and Customer Foundation

- Authentication.
- Shop registration.
- Multi-tenancy.
- Roles.
- Customer management.

### Milestone B — Basic Financial Ledger

- Financial foundation.
- Credit sales.
- Consolidated payments.
- Customer ledger.
- Excess-payment rejection; no advance balance.

### Milestone C — Financial Automation

- Interest engine.
- Interest policies.
- Annual auto settlement.
- Crop-season settlement is outside the current Product Owner scope (2026-12-29).
- Financial reports.

### Milestone D — Commercial SaaS Release

- Subscription system.
- Data exports.
- Production hosting.
- Backup and recovery.
- Security and performance review.

### Milestone E — Mobile Expansion

- Finalized API.
- Android application.
- Mobile workflows.
- Future offline architecture, subject to separate approval.

## 22. Roadmap Completion Rules

A phase is complete only when:

- Approved scope is implemented.
- Relevant automated tests exist.
- Relevant tests have actually passed.
- Tenant isolation is verified.
- Authorization is verified.
- Financial integrity is verified where applicable.
- Security review is completed.
- Documentation is updated.
- Acceptance criteria are met.
- `docs/PROJECT-STATUS.md` is updated.

A phase must not be marked complete merely because code has been written.

## 23. Change Management

If implementation reveals a conflict or missing requirement:

1. Stop the affected implementation.
2. Document the conflict.
3. Identify impacted approved documents.
4. Explain the technical and business consequences.
5. Obtain approval for the proposed change.
6. Update the relevant documentation.
7. Resume implementation only after approval.

This prevents implementation decisions from silently changing the product.

---

## 24. Phase 5 Financial Rules and Delivery Baseline (2026-11-25)

ADR-0012 is the controlling Product Owner decision for Phase 5 financial behavior. This section and ADR-0012 supersede conflicting older roadmap statements.

### Phase 5 — Financial Foundation
- Decimal-safe INR money, customer account, append-only ledger and balance projections.
- Paid/Unpaid Sale posting; Paid creates an equal linked automatic Payment atomically.
- Consolidated normal Customer Payments with internal FIFO allocation across Sales.
- FIFO Sale order first, then Shop Principal First / Interest First waterfall within each Sale.
- Reject excess Payment; no customer advances.
- Effective-dated Shop/Customer interest policy, Shop capitalization default OFF, Customer override, 30-day Shop grace period and Sale Date Day 0.
- Actual Days / 30; HALF_UP two-decimal posted interest; [start inclusive, end exclusive) interval.
- Annual Interest Auto Settlement defaults 30 March and 30 October; Payment precedes settlement on a shared date.
- Immutable financial history, reversal-based Payment correction, Sale edit locks, audit, idempotency, tenant isolation and concurrency protection.
- MySQL 8.4 integration tests for transaction rollback, locking, FIFO, rounding, interval boundaries and reconciliation.

### Implementation sequence
1. Phase 5.1 Financial core and money/ledger foundation.
2. Phase 5.2 Tenant integrity, locking, idempotency, balance projection and reconciliation.
3. Phase 5.3 FIFO allocation and per-Sale waterfall.
4. Phase 5.4 Effective-dated interest policy and calculation foundation.
5. Phase 5.5 Annual settlement and full MySQL 8.4 acceptance suite.

### Explicit scope boundaries
- No advances, daily/monthly interest posting jobs or Customer-specific grace-period override.
- Locked historical Sales cannot be exceptionally corrected in the current approved scope; stop and seek separate approval and workflow design.
- Crop-season settlement accounting remains a separate design decision.
- Phase 5 read-only technical audit is complete. Groups 1–8 schema/model foundation are merged; financial services and acceptance workflows remain incomplete. Implementation proceeds in approved focused batches. Database migrations and deployment require separate explicit Product Owner approval.

## Phase 5 — Batch 6 implementation status (2026-11-26)

Historical Batch 6 delivery note (superseded by Section 25): Batch 5 Annual Interest Auto Settlement merged through PR #40; Batch 6 Ledger Projection & Reconciliation merged through PR #41. See [Batch 6 design and implementation contract](phase-5-batch-6-ledger-projection-reconciliation.md). Batch 6 centralizes ledger-derived balance projections, provides a read-only reconciliation report and a separately invoked repair path, and passed its MySQL 8.4 integration checks. No new migration, database backfill, production migration or deployment is authorized or included.


---

## 25. Phase 5 — Current merged delivery and acceptance gate (2026-11-27)

This section supersedes historical Phase 5 implementation-status statements in earlier sections wherever they describe Phase 5 as not started or Batches 6/7 as still open. The approved financial business rules in ADR-0012 and the scope boundaries in Section 24 remain unchanged.

### Merged implementation baseline

Phase 5 implementation and automated acceptance through Batch 8.8 are merged into `main`. Batch 8.7 merged in PR #49 at `a67edfaacfc660ce0ecc9bae88ffa3e01307e5f4`; Batch 8.8 merged in PR #50 at `c740e44434071062c4cb8eac546f375a7e234126`.

| Batch | Scope | Delivery |
|---|---|---|
| 5 | Annual Interest Auto Settlement | PR #40 merged |
| 6 | Ledger Projection & Reconciliation | PR #41 merged |
| 7 | Financial Authorization, APIs & UI | PR #43 merged |
| 8.2 | Projection repair lock ordering and recurring settlement calendar validation | PR #44 merged; merge commit `a187480a4cdf132a1ffe6b3af4a8ac185b4b226d` |
| 8.3 | Lock-first, atomic projection repair through the authenticated API endpoint | PR #45 merged; merge commit `bc9afb78811ca28d2238506bcba6ec1154ad05d7` |
| 8.4 | Documentation/release-gate synchronization | PR #46 merged; merge commit `a97cf7f9272e5a3d880a0a74ff23d43f633e9c3c` |
| 8.5 | Repair rollback/audit atomicity and reconciliation authorization regressions | PR #47 merged; merge commit `5f98e0d4cdd3cf11eb3786004cac3a359aacb18c` |
| 8.7 | End-to-end Sale/Payment/interest/ledger workflow, rollback and correction-authorization acceptance | PR #49 merged; merge commit `a67edfaacfc660ce0ecc9bae88ffa3e01307e5f4` |
| 8.8 | MySQL 8.4 concurrent Payment, Sale-versus-Payment FIFO and same-day Payment/annual settlement acceptance | PR #50 merged; merge commit `c740e44434071062c4cb8eac546f375a7e234126` |

Batch 8.3 specifically removes the controller's pre-lock reconciliation read and outer transaction, performs lock-first repair/reconciliation in one transaction, and records the repair audit callback before commit. Its deterministic MySQL concurrency regression test exercises the authenticated API path while a financial posting holds the account lock.

Batch 8.7 adds the consolidated workflow test for Sale, sale-day automatic Payment, normal Payment/FIFO, annual interest settlement and ledger reconciliation; failure-injection rollback checks; and Owner/Manager/Staff/cross-Shop Payment correction authorization checks.

Batch 8.8 adds three real MySQL 8.4 concurrency scenarios. The tests observe database lock waits using independent connections: competing Payments cannot overdraw payable; a Payment waiting on a concurrent Sale allocates FIFO against the committed Sale set; and a Payment racing same-day annual settlement does not cause duplicate interest. See [Batch 8.8 acceptance evidence](phase-5-batch-8-8-financial-posting-concurrency-acceptance.md).

### CI evidence

- Batch 8.3: [CI run 45868343441](https://github.com/thecoderway/kisan-khata/actions/runs/45868343441) passed MySQL row-lock integration, remaining Laravel tests, formatting, Composer validation and Vite production build.
- Batch 8.5: [CI run 45872271027](https://github.com/thecoderway/kisan-khata/actions/runs/45872271027) passed MySQL row-lock integration, remaining Laravel tests, Pint, Composer validation and Vite production build.
- Batch 8.7: feature-head CI runs [45876775514](https://github.com/thecoderway/kisan-khata/actions/runs/45876775514) and [45876767753](https://github.com/thecoderway/kisan-khata/actions/runs/45876767753) passed; post-merge `main` CI runs [45877841024](https://github.com/thecoderway/kisan-khata/actions/runs/45877841024) and [45877068509](https://github.com/thecoderway/kisan-khata/actions/runs/45877068509) also passed.
- Batch 8.8: [CI run 45879804264](https://github.com/thecoderway/kisan-khata/actions/runs/45879804264) passed Composer validation, Pint, Vite production build, MySQL 8.4 concurrency integration and the remaining Laravel suite. Post-merge `main` CI [45880048532](https://github.com/thecoderway/kisan-khata/actions/runs/45880048532) completed successfully on merge commit `c740e44434071062c4cb8eac546f375a7e234126`.

### Remaining Phase 5 acceptance

Automated functional, authorization, rollback, tenant-isolation and MySQL concurrency acceptance for the implemented Phase 5 scope is merged and CI-verified. The remaining Phase 5 sign-off item is Product Owner browser/UI smoke acceptance for the financial Sales, Payments, Customer Ledger, Interest Settings and Reconciliation workflows, including Owner/Manager/Staff visibility and denial paths. Browser automation is not configured; CI does not claim browser-level acceptance.

Operational environment configuration, backup/restore evidence, monitoring and deployment/recovery procedures belong to **Phase 14 — Production Readiness**, not Phase 5 functional completion. Repository branch-protection and required-check settings remain unknown because the current GitHub integration cannot inspect repository administration settings; a repository administrator must verify them before release.

### Explicit safety boundary

No production database migration, production data mutation, backfill, deployment or release is claimed. Any migration execution or deployment requires separate explicit Product Owner approval. Green CI and merged PRs do not imply production release approval.


---

## 25. Product Owner acceptance — Phases 5, 6 and 7 (2026-11-27)

The Product Owner formally accepted **Phase 5 — Financial Foundation**, **Phase 6 — Credit Sales**, and **Phase 7 — Payments** as complete for the delivered scope on 2026-11-27.

- Phase 5 financial foundation, automated acceptance through Batch 8.8, Batch 7C combined lifecycle acceptance, and local UI smoke acceptance are accepted.
- Phase 6 Sale posting/list/details and controlled correction/audit/authorization safeguards were delivered early within Phase 5 batches and are accepted as the delivered Credit Sales scope.
- Phase 7 consolidated Payment posting, FIFO, interest integration, excess-payment rejection, reversal/replacement, Payment history, audit/authorization/idempotency/concurrency safeguards were delivered early within Phase 5 batches and are accepted as the delivered Payments scope.
- Reuse the merged implementation. Do not duplicate existing posting, FIFO, interest, ledger, projection, reconciliation, correction, API or UI foundations.
- This is Product Owner functional acceptance, not production migration, deployment or release authorization.

### Phase 8 — Customer Ledger implementation plan

Phase 8 must start with a read-only audit of existing ledger schema, ledger-entry source links, query/service, API, UI, projections, reconciliation, opening/carry-forward semantics, same-date ordering, filters, role authorization, tenant isolation, and Hindi/English print support.

The implementation target is a complete customer-wise consolidated chronological ledger with:
- opening/carry-forward balance shown according to existing approved semantics;
- Sale, consolidated Payment, Interest, Settlement and approved correction/adjustment entries;
- deterministic debit, credit and running balance;
- date filters and pagination;
- customer ledger API and responsive UI;
- Hindi and English printable output;
- reconciliation with authoritative ledger and customer projection.

Payments must remain one consolidated customer-facing ledger entry; internal FIFO allocations must not appear as separate customer Payments. Reuse the existing append-only ledger and projection/reconciliation engine. Do not create a second ledger, duplicate balance calculator or new posting rules.

Before coding, resolve any missing opening-balance or adjustment semantics with the Product Owner. PDF/Excel exports remain aligned to Phase 11 unless separately approved; crop-season settlement remains Phase 10. No production database operations or deployment are included.

Proposed batches: **8A** read-only audit/gap matrix; **8B** deterministic ledger query and running balance; **8C** UI/date filters/pagination; **8D** Hindi/English print; **8E** automated, security, reconciliation, browser and print acceptance.

Phase 8 Batch 8A begins in read-only mode. No code or database changes until its audit report is reviewed and implementation is authorized.


## 26. Current implementation reconciliation (2026-12-03)

This is the current delivery-status overlay for the phase descriptions above. Older phase sections and dated implementation notes are retained for traceability; they must not be read as current pending-work statements when a later accepted status record supersedes them.

### Verified delivery since Phase 11 closeout

- **Dashboard financial summary cards:** delivered and merged to `main` through PR #116 (`a4def9d4cc0a82bcaaca63f6a72bcdb57e7bb0c2`).
- **New Sale customer search UI:** corrected and merged in commit `edd46b5`; the API returned active customer options while the select control remained visually hidden.
- **Customer form simplification:** create/edit presents one required customer-name input; separate Hindi/English name fields were removed. Hidden language default remains Hindi. Automatic transliteration and speech entry are not claimed as implemented.
- **Village master data:** committed MP source CSV and migration-driven import are the current approach; a fresh schema migration loads the dataset without a manual phpMyAdmin import. See Document 11 for exact source and safeguards.

### Current phase direction

- **Phase 11 current UI scope:** the standalone Financial Report Centre was retired on 2026-12-03 (commit `b92db45`, PR #113). Sales and Payment Registers remain active with their own summaries and filtered print/CSV actions (PR #112). The historical Phase 11 acceptance record remains valid for the delivered scope at that time, but retired report pages must not be described as currently available.

- Phases 5–9 and 11 remain accepted for their delivered scopes as recorded in `docs/PROJECT-STATUS.md`.
- Phase 10 Crop-Season Settlement remains deferred and must not be resumed without explicit Product Owner reactivation.
- Phases 12–15 remain future work; existing versioned API foundations do not imply production or Android readiness.
- Dashboard Financial Summary Cards are merged through PR #116. Customer settlement-history grouping is merged through PR #115 (`09124651`); record implementation/automated-coverage evidence without inferring separate browser acceptance. Any follow-up must be audited against current code/tests to avoid duplicating existing behavior.

### Delivery and merge gate

Green CI is necessary but not sufficient for merge. The Product Owner must explicitly approve merging each PR. After merge, synchronize local `main`, remove the temporary feature branch locally and remotely, and confirm no unintended open PR remains.


---

## 27. Inventory Initiative — separate workstream status (updated 2026-12-20)

The Inventory Initiative uses its own phase numbering and does not replace or renumber the official Kisan Khata roadmap phases above.

| Inventory phase | Scope | Status |
|---|---|---|
| Phase 1 | Existing Project Audit: Git/CI, database, Sales/Sale Revision/API, roles/tenant isolation, ledger/payment allocation/late-fee integration and safe architecture plan | **COMPLETE** — see `docs/inventory/00-phase-1-existing-project-audit.md` |
| Phase 2 | Product Master and Barcode Management | **COMPLETE / accepted for delivered scope** — see `docs/inventory/02-phase-2-implementation-specification.md` |
| Phase 3 | Stock Ledger, Purchase and Batch Management | **COMPLETE / accepted for delivered scope on 2026-12-10** — see `docs/inventory/03-phase-3-stock-ledger-purchase-batch-design.md` and Project Status §42 |
| Phase 4 | Existing Sale Form Integration | **COMPLETE / Product Owner accepted on 2026-12-10** — optional Product Sale lines, totals/discount cap, FEFO stock-out, controlled Product-line revisions and compensating stock movements; see Project Status §42 |
| Phase 5 | Mobile Camera Barcode Scanner | **COMPLETE / Product Owner manually accepted on 2026-12-17** — mobile direct camera scan adds products to the active New Sale; scanner controls are disabled on laptop/desktop; no laptop-mobile pairing or QR relay. See Project Status §45. |
| Phase 6 | Returns, Adjustments and Old Sale Revision | **COMPLETE / Product Owner accepted (2026-12-29)** — posting/history workflows and consolidated Inventory–Financial regression, including Customer Return, Supplier Return, Stock Adjustment, Damage/Expiry Write-off and Sale Revision interactions, are confirmed complete. Detailed business boundaries remain in `docs/inventory/04-phase-6-implementation-specification.md`; see Project Status §48. |
| Phase 7 | Inventory Reports and UI | **COMPLETE / ACCEPTED / CLOSED (2026-12-12)** — ten read-only report views; exact-head CI and Product Owner browser acceptance recorded in `docs/inventory/06-phase-7-acceptance-closeout.md`. Product Owner reconfirmed Inventory Reports manual testing on 2026-12-20. |
| Phase 8 | Regression Testing and Final Release | **Inventory regression/acceptance COMPLETE (Product Owner confirmed 2026-12-29)**. This closes the Inventory regression gate only; whole-application security and production release-readiness checks remain open. See Project Status §48. |

### Completion evidence and boundaries

- Phase 1 audit findings and the safe Financial/Inventory boundary are recorded in the Inventory audit report.
- Phase 2 Product, Category, Unit and Barcode implementation is merged to `main` commit `1a18ea7eff765904f0920fb88215a83d5279a037`; exact-head Laravel CI run [47781739471](https://github.com/thecoderway/kisan-khata/actions/runs/47781739471) passed.
- Product Owner browser acceptance and local synchronization/build evidence are recorded in `docs/PROJECT-STATUS.md`.
- Phase 2 does not include Opening Stock, Purchase, Batch, stock movement, FEFO, expiry enforcement, stock alerts, Sale integration, camera scanning, returns or adjustments.
- Inventory stock quantities/movements remain separate from Financial customer balances, Payment allocations, ledger entries and late-fee/interest records.
- Phase 3 requires a read-only review of current merged code and approved architecture, a detailed design/decision list, automated test plan and explicit Product Owner approval before implementation. No Phase 3 migration or code is authorized by this status entry.

**Official roadmap numbering remains unchanged.** The official roadmap's Phase 2 continues to mean Multi-Tenancy Foundation; “Inventory Phase 2” is a distinct workstream label.


### Inventory Phase 4 closeout and Phase 5 approval gate (historical — 2026-12-10)

Inventory Phases 3 and 4 were recorded as complete for their delivered scopes in `docs/PROJECT-STATUS.md` §42. The Phase 5 restriction below was the approval state on 2026-12-10 and was subsequently superseded by explicit Product Owner authorization, implementation, merge and manual acceptance recorded in Project Status §45.


### Inventory Phase 6 implementation progress (2026-12-11)

The Phase 6 implementation was partially delivered on `main` at the time of this entry. This entry is superseded by Section 44 below: Supplier Return register/form UI and all three Draft Save controls are now delivered and manually confirmed. Consolidated regression review and complete Product Owner acceptance remain outstanding. Do not mark Phase 6 complete.


## 44. Inventory Phase 6 — Supplier Return UI and draft-save verification update (2026-12-11)

This section supersedes the earlier Section 43 statement that Supplier Return was API/backend-only.

**Verified repository baseline:** `main` at `67bf1c30818fbd79ec01af15c32bebcecfe7aaee`. Exact-head GitHub Actions CI run [48731937525](https://github.com/thecoderway/kisan-khata/actions/runs/48731937525) completed successfully. The Product Owner supplied local terminal evidence of a successful fast-forward sync (`main...origin/main = 0 0`) and successful Vite production build.

### Updated delivered scope

- Manual Stock Adjustment backend/API and Inventory workspace UI, including Draft save.
- Independent Damage/Expiry Write-off backend/API and Inventory workspace UI, including Draft save.
- Supplier Return backend/API, persistence, register/form UI and Draft save. The approved Purchase-only source rule and active-Supplier selection rule remain enforced.
- The Product Owner manually confirmed all three Draft Save actions work.
- Additional API regression assertions verify Stock Adjustment, Damage/Expiry Write-off and Supplier Return do not create or mutate `financial_transactions`, `ledger_entries` or `customer_accounts`.

### Remaining acceptance boundary

- The local production frontend build is confirmed; this does not substitute for the full local Laravel test suite or Pint. Exact-head CI is green.
- Complete end-to-end browser acceptance of posting and history behavior remains pending; only the three Draft Save actions are explicitly confirmed by the Product Owner in this update.
- Consolidated Inventory + Financial regression review remains pending, including Customer Return and Sale Revision interactions.
- Phase 6 remains **IN PROGRESS** and is not declared complete.

No production migration, production data mutation, deployment or release is claimed.


## 28. Application-wide Mobile-First UX initiative — accepted (2026-12-20)

**Status: COMPLETE / Product Owner manually accepted.** This is a cross-cutting UX workstream, not a new official roadmap phase and not a change to the approved business rules.

The Product Owner confirmed the final mobile-first audit across Customer, Sales, Payment, Customer Ledger, financial reconciliation/audit and drawers, late-fee workflows, Staff management/activity, Shop Profile and Inventory management pages. Inventory manual testing was explicitly confirmed for Units, Categories, Product Master, Stock Management and Inventory Reports. The existing Tabler theme was retained.

### Merged implementation evidence

Recent merged PRs include #123 and #149–#160:
- #123 — Sale detail, return and revision drawers.
- #149–#152 — Customer Ledger, reconciliation and financial audit UX.
- #153–#155 — Staff management, password visibility fix and staff activity history.
- #156 — Shop Profile.
- #157–#158 — Late-fee settings/drawers and redundant financial refresh control removal.
- #159–#160 — Inventory Categories and Units.

The authoritative PR links, exact merged status and acceptance boundary are recorded in [Project Status §46](PROJECT-STATUS.md) and [Mobile-First Acceptance Closeout](ui/08-mobile-first-acceptance-closeout.md).

### Separation of acceptance gates

- Mobile-first presentation/usability acceptance is complete for the manually tested scope.
- Inventory Phase 6 business-workflow acceptance remains open until posting/history and Inventory–Financial regression behavior are explicitly accepted.
- Inventory Phase 7 Reports is accepted and closed.
- Official roadmap Phases 12–15 remain future work; official Phase 10 remains deferred.
- No production deployment or release is implied.


### Current Inventory workstream status reconciliation — 2026-12-29

The Product Owner confirmed Inventory Phase 6 posting/history workflows and consolidated Inventory–Financial regression, and Inventory Phase 8 regression acceptance, complete on 2026-12-29. These current statuses supersede older dated progress notes that recorded those gates as pending. The acceptance is scoped to the Inventory workstream and does **not** declare the overall application production-ready or released. See `docs/PROJECT-STATUS.md` §48 and `docs/inventory/04-phase-6-implementation-specification.md`.


---

## 29. Current Product Owner Scope Update — 2026-12-29

This section records the Product Owner's current ordered release-readiness queue. It supersedes earlier roadmap notes wherever they conflict with the selected execution order. Historical delivery records remain for traceability.

### Current execution order

1. **F-05 — Per-device Token Revocation**
   - Device identification metadata for issued Sanctum tokens.
   - Safe authenticated device/token listing.
   - Revoke one selected device and revoke all other devices.
   - Strict token ownership/authorization and no raw bearer-token exposure.
   - Automated tests for ownership, selective revocation, revoke-other-devices and unauthorized requests.

2. **F-06 — Audit Log Tamper Resistance**
   - Audit important audit-event write coverage.
   - Add a tamper-evident hash-chain with explicit ordering/concurrency handling.
   - Add a verification command/mechanism.
   - Detect and report integrity failures.
   - Automated tests for mutation, deletion and hash mismatch.
   - Production runtime database least-privilege permissions are configured under F-02. Hash-chain detection alone is not protection against a privileged database administrator rewriting the complete chain without an independently protected checkpoint.

3. **F-02 — Production Environment Security**
   - Production .env, protected APP_KEY/secrets and APP_DEBUG=false.
   - HTTPS termination and documented proxy topology; trust only known proxies and required forwarded headers.
   - Secure cookies, production database credentials/network restrictions and filesystem permissions.
   - Safe logging/error handling and monitoring.
   - Encrypted backups and a successful restore test.
   - Safe deployment and recovery procedures.
   - Preserve the local-only bootstrap/app.php trusted-proxy configuration; do not commit it.

4. **Production Deployment**
   - Begin only after F-05, F-06 and F-02 have been implemented/reviewed and the release gate is approved.
   - Controlled migrations, production asset build, cache/config setup and post-deployment verification.
   - Verify HTTPS, authentication, subscription access, critical shop workflows, monitoring and backup/restore.
   - Deployment and production data changes require explicit Product Owner approval.

5. **Email SMTP Configuration — post-deployment**
   - Configure production SMTP and sender identity after deployment.
   - Verify password-reset email and registration/email-verification delivery end to end.
   - This is a post-deployment environment configuration task, not pre-deployment feature development.

### Completed / not part of this queue

- **F-03 — Shop App security headers and Alpine CSP migration:** complete through PR #240, merged at 1ef6050105c02d01ae80b6493bc370502564fc84; CI passed and Product Owner manual browser smoke testing was accepted.
- Dependency security scanning through PR #226 is implemented for its documented scope.
- UPI configuration and end-to-end manual subscription payment workflow testing are confirmed working.

### Other roadmap work and scope boundaries

- Voice Assistant integration, Phase 13 API finalization/Android readiness and Phase 15 native Android remain separately tracked roadmap work; they are not inserted into this five-step release-readiness sequence.
- Live SMS provider integration / OTP message delivery, automatic translation provider integration, Phase 10 Crop-Season Settlement and customer financial “छूट / बकाया माफ” adjustment feature remain outside current product scope unless the Product Owner explicitly reopens them.
- No production deployment or release is implied by this roadmap update.


## 50. F-05 / F-06 implementation boundary and production-only deferrals — 2027-01-01

This section supersedes the execution-status checkboxes in Section 49 where they conflict.

- [x] **F-05 — Per-device Token Revocation:** merged in PR #245 and manually accepted by the Product Owner. The device list, single-device revoke, revoke-other-devices, ownership boundaries and current-device protection were browser-tested.
- [ ] **F-06 — Audit Log Tamper Resistance:** application implementation and automated CI coverage are prepared in PR #247 (branch security/f06-hmac-audit-chain, latest reviewed commit bebf27930c175f52baac0dfc82fb8631055d411f). PR #247 remains open/draft and must pass final review and explicit merge approval. Do not mark F-06 fully complete until the production-only controls below are evidenced.
- [ ] **F-02 — Production Environment Security:** next implementation workstream after F-06 code review/merge. Keep the local-only Cloudflare trustProxies change in bootstrap/app.php uncommitted.
- [ ] **Production Deployment** and [ ] **Email SMTP Configuration (post-deployment):** retain the existing order in Section 49.

### Items that require a real production environment

Do not block local code review/CI on tasks that cannot be performed yet. Track these as a separate production deployment acceptance checklist:

1. Generate and store AUDIT_LOG_HMAC_KEY and historical key versions in production secret management; test access, backup and rotation/recovery.
2. Create separate production runtime and migration MySQL users; apply grants against the final schema; inspect effective privileges and prove runtime audit UPDATE/DELETE/TRUNCATE/DDL denial plus normal app-write and chain append/head-update functionality.
3. Provision persistent proof storage outside the database and preferably outside the database host/security boundary; configure credentials/mounts, retention, backup and restore verification.
4. Configure and monitor production scheduler and queue workers; alert on failed chain verification, proof submission/upgrade failures and unavailable proof storage.
5. Back up production, pause all audit-producing web/queue/scheduled processes, run the maintenance-mode resumable legacy audit-chain initialization, verify it, then resume traffic. This must be a controlled, approved cutover.
6. Create a real production checkpoint, wait for calendar aggregation, verify the proof against the configured Bitcoin Core node, and independently verify the proof from a separate environment.
7. Complete a production database + proof-artifact restore exercise and record evidence before release approval.

These are **PENDING — PRODUCTION DEPLOYMENT**. No production key, grant, migration/backfill, external proof, Bitcoin verification, restore test or deployment has been performed. See docs/security/F06-AUDIT-LOG-TAMPER-RESISTANCE.md for exact commands, safety boundaries and grant template.

### Work that can proceed now

Proceed with source-level F-06 review and CI fixes in PR #247, then F-02 code/documentation preparation. Do not attempt to simulate production privileges or claim external proof readiness using local-only credentials/storage. Production acceptance remains a release gate, not a reason to hold the application-side code in an indefinitely open development loop.


## 51. F-02 Production Environment Security — source preparation — 2027-01-01

**Status: IN PROGRESS — documentation/source review only; production acceptance remains pending.** This section supersedes the F-02 execution-status wording in earlier dated sections where they conflict; historical records remain for traceability.

- Added `docs/security/F02-PRODUCTION-ENVIRONMENT-SECURITY.md` on branch `security/f02-production-environment-hardening`. It defines production environment values, HTTPS/proxy trust, database identity/network boundaries, filesystem/process/logging controls, encrypted backups, restore requirements, deployment/rollback preparation and production-only acceptance.
- Reviewed `config/app.php`, `config/session.php`, `config/database.php`, `config/filesystems.php`, `.env.example`, `docker-compose.yml`, `docker/nginx/default.conf` and the F-06 deployment boundary.
- Source findings: APP_DEBUG defaults false when unset; secure session cookies default based on APP_ENV but must be explicitly enabled and verified in production; a separate `mysql_migrations` connection exists but does not provision identities or isolate credentials; audit proof storage is configured as local storage and is not inherently off-host.
- The checked-in `.env.example` remains a local development template. Do not change local Docker settings or local `.env` as part of F-02 preparation.
- The local-only Cloudflare `trustProxies` modification in `bootstrap/app.php` must remain uncommitted and must not be copied as a wildcard production proxy policy.
- No production host, secrets, DB grants, encrypted backup, restore drill, production migration, data mutation or deployment has been created or executed. These remain explicit release-gate items.

### Next steps

1. Complete review of the F-02 checklist and implement only source-level gaps that are safe and testable without altering local development behavior.
2. Add automated checks for production-safe configuration defaults where they can be tested without real secrets or infrastructure.
3. Open a PR, run CI and review it before merge.
4. Complete real proxy, TLS, DB grants, secret storage, backup/restore, monitoring and recovery checks only after infrastructure exists and with explicit Product Owner approval.
5. Production deployment remains a separate approval gate; Email SMTP remains post-deployment.


## 52. F-02 Production Environment Security — production logging defaults — 2027-01-01

**Status: MERGED — PR #250; CI green; production acceptance remains pending.**

- Updated `config/logging.php` so standard file, daily, monthly, Papertrail, stderr, syslog and errorlog channels default to `warning` when `APP_ENV=production` and `LOG_LEVEL` is unset.
- Non-production environments retain the existing `debug` fallback. Explicit `LOG_LEVEL` overrides remain supported; Slack retains its existing `critical` fallback when no global level is supplied.
- Added `tests/Feature/Configuration/LoggingConfigurationTest.php` to cover production/local/testing defaults, explicit overrides and Slack's existing fallback.
- No `.env`, Docker, database, proxy, infrastructure or production settings were changed.
- Production must still explicitly configure and verify `LOG_LEVEL`, protected log collection, access controls and retention.

### Validation and remaining acceptance

- Focused logging configuration tests and Pint passed; PR #250 merged and CI passed.
- Production log collection, retention, access controls and monitoring remain infrastructure acceptance items.


## 53. F-02 Production Environment Security — database username defaults — 2027-01-01

**Status: IMPLEMENTED ON DEVELOPMENT BRANCH; review/CI/merge pending; production acceptance remains pending.**

- Updated the `mysql`, `mariadb`, `pgsql` and `sqlsrv` connection defaults in `config/database.php`.
- When `APP_ENV=production`, a missing `DB_USERNAME` now defaults to an empty string rather than `root`. A missing `APP_ENV` also uses the production-safe default.
- Non-production environments retain the existing `root` fallback; explicitly configured `DB_USERNAME` values remain authoritative.
- The separate `mysql_migrations` connection was not changed.
- Added `tests/Feature/Configuration/DatabaseConfigurationTest.php`: 4 focused tests / 16 assertions passed. Pint and `git diff --check` passed.
- Local `.env`, Docker database, database contents and local-only proxy configuration were not changed.
- This source-level default does not create database identities or grant restrictions. Production runtime/migration identities, effective grants, network restrictions and TLS remain pending.

### Next steps

1. Review the complete branch diff and focused test.
2. Open a PR and confirm CI.
3. Merge only after review and explicit approval.
4. Complete real database identity/grant and infrastructure acceptance only in an authorized production/staging environment.
