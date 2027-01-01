# Kisan Khata — Project Status

**Last Updated:** 2027-01-01
**Status Snapshot Base:** `main` at `1ef6050105c02d01ae80b6493bc370502564fc84` (PR #240 merged; CI passed; Product Owner browser smoke acceptance recorded).
**Documentation update:** Phase 11 Reports, Printing and Exports (Batches 11A–11E) was completed and accepted on 2026-11-28; its standalone Financial Report Centre was later retired on 2026-12-03. Current Sales and Payment Register capabilities are distinguished from the historical Report Centre delivery below. The Product Owner's 2026-12-29 scope update removes Crop-Season Settlement, live SMS provider integration, automatic translation provider integration and the deferred customer financial write-off feature from the active product plan.
**Project Status:** Phase 12 Subscription System is merged and manually accepted; UPI configuration and the real subscription payment workflow are confirmed working. Financial Phases 5–9, Inventory Phases 1–8 and application-wide mobile-first UX are accepted for their documented scopes. The current release-readiness execution queue is exactly five items, in the Product Owner's chosen order: F-05 Per-device Token Revocation → F-06 Audit Log Tamper Resistance → F-02 Production Environment Security → Production Deployment → Email SMTP Configuration (post-deployment). F-03 security headers/Alpine CSP work is complete through PR #240 and is not pending. Other longer-term roadmap work remains separately tracked and is not part of this five-step execution sequence. No production deployment or release is claimed.
**Release:** Not released; no production deployment is claimed.

## 1. Source of truth and mandatory project rules

The authoritative baseline is the approved **Docs 01–10** together with accepted ADRs in `docs/decisions/`; ADR-0012 is the controlling Product Owner decision for Phase 5 financial rules and supersedes conflicting earlier statements. The roadmap in `docs/10-development-roadmap.md` defines the official phase numbering and sequence. This status file records evidence-based progress; it does not replace or silently amend approved requirements.

These rules are mandatory for all future work, including AI-assisted work:

1. **Document-first:** Before planning or changing code, read the relevant approved PRD, Business Rules, Accounting Engine, Database, Multi-Tenancy, Security, UI/UX, API and Testing sections, the applicable roadmap phase, and all relevant ADRs.
2. **Inspect before implementing:** Audit the existing code, migrations, routes, policies, tests and dependencies. Do not assume a feature is absent or complete from a status label alone.
3. **No silent scope or policy changes:** Do not invent business rules, defaults, permissions, pricing, calculations or architecture. If a requirement is missing, ambiguous or conflicts with an ADR/document, stop the affected work, explain the conflict and obtain Product Owner approval. Update the authoritative document/ADR before implementation.
4. **Small, reviewable delivery:** Work on a dedicated feature/documentation branch, implement one independently verifiable scope at a time, and submit a PR. Do not merge until the Product Owner explicitly approves the merge, even when CI is green and GitHub reports the PR mergeable.
5. **Security and tenancy by design:** Derive tenant context from authenticated membership; never trust client-supplied `shop_id` or role. Enforce authorization server-side and test cross-tenant access for every tenant-owned feature.
6. **Financial integrity:** Follow Docs 02/03/04 and accepted ADRs exactly. Use decimal-safe arithmetic and MySQL DECIMAL; never PHP floats for authoritative money. Financial posting must be transactional, idempotent, concurrency-safe and auditable. Customer-facing payments remain consolidated; internal FIFO allocation across Sales is required under ADR-0012.
7. **Tests are evidence:** Add relevant automated tests and actually run them. Never claim tests, builds, migrations or acceptance criteria passed without observed output.
8. **Review all changes:** Report changed files, migrations, security implications, test output and known limitations. Preserve existing working functionality unless explicitly approved otherwise.
9. **Documentation stays synchronized:** Update the relevant technical document and this status file in the same delivery whenever implementation changes documented behavior or verified progress. Distinguish implemented, tested, accepted and production-configured states.
10. **Approval gates:** Ask before significant architecture/business changes and PR creation when not already authorized. Never merge a PR until the Product Owner explicitly approves that merge, even when CI is green and GitHub reports it mergeable. Live SMS provider integration is outside the current product scope and must not be added unless the Product Owner explicitly reopens that scope.

If any future instruction conflicts with these rules or approved documentation, do not guess; surface the conflict and ask for a decision.

## 2. Approved baseline

| Document | Subject | Baseline |
|---|---|---|
| 01 | Product Requirements | Approved v2.0 |
| 02 | Business Rules | Approved v2.0 |
| 03 | Accounting Engine | Approved v2.0 |
| 04 | Database Architecture | Approved v2.0 |
| 05 | Multi-Tenancy | Approved v2.0 |
| 06 | Security | Approved v2.0 |
| 07 | UI/UX Guidelines | Approved v2.0 |
| 08 | API Architecture | Approved v2.0 |
| 09 | Testing Strategy | Approved v2.0 |
| 10 | Development Roadmap | Approved v2.0 |
| 11 | Geographic Master Data and Import Runbook | Added 2026-11-24 |

Accepted ADRs: ADR-0001 Modular Monolith; ADR-0002 Shared Database Multi-Tenancy; ADR-0003 Web-First, API-Ready Architecture; ADR-0004 Consolidated Customer Ledger and Payments (superseded in part by ADR-0012); ADR-0005 User, Shop and Role Relationship; ADR-0006 Financial Transaction Correction and Audit; ADR-0007 Interest Calculation Events; ADR-0008 Bilingual Customer Data; ADR-0009 Shop-Level Subscriptions; ADR-0010 User Lifecycle and Role Permissions; ADR-0011 Geographic Master Data and Shop/Customer Location Defaults; ADR-0012 Approved Financial Rules; ADR-0013 Asynchronous Action Drawer Form Submission; ADR-0014 Application-Wide Right-Side Drawer Standard; ADR-0015 Staff Shop-Wide Financial Read Access; ADR-0016 Customer Lifecycle Financial Visibility.

See [approved docs](https://github.com/thecoderway/kisan-khata/tree/main/docs) and [ADR index](https://github.com/thecoderway/kisan-khata/blob/main/docs/decisions/README.md).

## 3. Executive summary

The initial Docker/modular-monolith foundation and initial shop identity/authentication/tenant-context implementation are present. The work merged into `main` includes:

| Delivery label used during implementation | Scope | Evidence-based status |
|---|---|---|
| Package 1 | Shop tenancy database foundation | Implemented; merged |
| Package 2A | Owner/shop registration and email/password authentication | Implemented; merged |
| Package 2B | CurrentShop context and tenant middleware | Initial foundation implemented; merged; broader Phase 2 acceptance remains |
| Package 2C | Mobile OTP API and Sanctum bearer tokens | Implemented; merged; real SMS delivery not configured |
| Package 2D | No separate approved implementation package has been defined in Roadmap v2.0 | Historical conversational label only; see official Phase 3 below |

**Important numbering clarification:** The approved roadmap defines **Phase 3 — Roles and User Management**. It does not define a Package 2D. If the team informally uses “Package 2D” for the next work, it must be explicitly treated as a delivery alias for the approved Phase 3 scope, not as a new or competing roadmap phase. The official roadmap numbering always takes precedence.

## 4. Official roadmap phase status

| Official phase | Scope | Current status |
|---|---|---|
| Phase 0 | Existing Project Audit and Foundation | Complete, based on recorded initial audit/foundation evidence |
| Phase 1 | Authentication and Shop Foundation | Partially implemented; core registration/authentication exists; user profile and shop profile deliverables/acceptance are not yet verified complete |
| Phase 2 | Multi-Tenancy Foundation | **Complete — merged into `main` via PR #7** (`8c670a1`). Tenant context, fail-closed tenant queries, tenant-safe bulk writes, User/UserAuditLog ownership, private storage paths, cache-key namespacing, web/API boundaries and job context are implemented. MySQL 8.4 CI evidence: run #17 (132 tests / 389 assertions, 0 failures, 0 skipped); PR #7 also records successful CI for its merged head. Future modules still require resource-specific isolation tests. |
| Phase 3 | Roles and User Management | **Complete — merged into `main` via PR #7**. Owner-only user administration, Manager read-only Staff directory, capacity enforcement, lifecycle/session/token revocation, append-only audit, Web/API authorization and regression coverage. MySQL 8.4 CI run #19: 139 tests / 432 assertions, 0 failures, 0 skipped. Cross-domain Customer/Sales/Payment permission enforcement remains required in those domain modules. |
| Phase 4 | Customer Management | **Implementation complete for merged scope — PRs #10–#14 merged into `main`.** Shop Profile/LGD selectors, customer CRUD/search, bilingual fields and location defaults, approved customer lifecycle policy, safe soft-delete builder behavior, and customer deactivate/reactivate/soft-delete/restore are merged and CI-verified. Product Owner manually smoke-tested Owner/Manager/Staff browser flows. Automatic translation provider integration is outside the current product scope; no live provider integration is planned. |
| Phase 5 | Financial Foundation and Accounting Engine | **COMPLETE — Product Owner accepted 2026-11-27.** Automated financial acceptance, Batch 7C combined lifecycle CI and local UI smoke acceptance recorded. No production release implied. |
| Phase 6 | Credit Sales | **COMPLETE — Product Owner accepted 2026-11-27** for the delivered scope. Sale posting/list/detail, controlled revision, audit, authorization and tenant safeguards delivered early in Phase 5 batches; no duplicate engine work. |
| Phase 7 | Payments | **COMPLETE — Product Owner accepted 2026-11-27** for the delivered scope. Consolidated posting, FIFO, interest integration, reversal/replacement, history, audit, authorization and concurrency safeguards delivered early in Phase 5 batches. |
| Phase 8 | Customer Ledger | **COMPLETE — Product Owner accepted 2026-11-27.** Batches 8A–8C merged through PRs #69–#71; exact-head CI passed; Product Owner confirmed all Batch 8D browser, print/PDF, ledger, balance, filter, pagination and regression checks passed. |
| Phase 9 | Interest Engine | **COMPLETE / ACCEPTED — 2026-11-27.** PR #73 merged as `6a9146c496b82143a7813683ed32a178eb60efb3`; exact-head CI passed. Product Owner confirmed UI, calculation breakdown, filters and pagination. Browser before/after DB comparison was not independently performed; automated read-only regression tests passed. |
| Phase 10 | Crop-Season Settlement | **REMOVED FROM CURRENT PRODUCT SCOPE (2026-12-29).** Do not schedule, estimate or implement unless the Product Owner explicitly reopens the scope. Earlier deferment notes are historical and superseded by Section 49. |
| Phase 11 | Reports, Printing and Exports | **Historically COMPLETE / ACCEPTED — 2026-11-28; Report Centre subsequently retired.** Batches 11A–11E were merged and accepted (PRs #76–#80; exact-head CI and Product Owner browser/reconciliation/security acceptance are recorded in the historical delivery section). On 2026-12-03, the Financial Report Centre was removed in commit `b92db45` (PR #113). Sales and Payment Registers remain active and have their own summaries plus filtered print/CSV actions (PR #112); do not describe the retired Report Centre or its report pages as currently available. No production release implied. |
| Phase 12 | Subscription System | **COMPLETE / ACCEPTED.** Shop-level plans, configurable one-time trial, global trial settings, manual UPI submission and Super Admin approval, exact expiry/no-grace enforcement, read-only restrictions, export/logout access, and subscription audit/tests are implemented and accepted. The Product Owner confirmed the UPI configuration and real subscription payment workflow are working on 2026-12-29. See `docs/subscriptions/12f-acceptance-closeout.md`. No payment gateway or production deployment is claimed. |
| Phase 13 | API Finalization and Android Readiness | **OPEN.** Versioned tenant-scoped financial API foundations exist; API contract finalization, documentation/integration coverage and Android readiness remain incomplete. |
| Phase 14 | Production Readiness | **OPEN.** Complete F-05, F-06 and F-02 in the Product Owner's selected order, followed by production deployment and post-deployment Email SMTP configuration; see Section 49. F-03 is complete through PR #240. |
| Phase 15 | Android Application | **OPEN / NOT STARTED.** Native Android application delivery remains future work after API readiness. |

The roadmap's five release milestones remain:
- **A — Secure Shop & Customer Foundation:** Phases 1–4.
- **B — Basic Financial Ledger:** Phases 5–8.
- **C — Financial Automation:** Phases 9–11.
- **D — Commercial SaaS Release:** Phases 12–14.
- **E — Mobile Expansion:** Phases 13 and 15.

No milestone is declared complete merely because some component packages have merged.

## 5. Implemented work and known gaps

### Phase 0 — Existing Project Audit and Foundation

Recorded as complete:
- Docker Compose environment with PHP 8.3, MySQL 8.4, Nginx, phpMyAdmin and frontend container.
- Modular Monolith structure and module namespaces.
- Environment/setup workflow, Composer test/lint scripts and Docker-based frontend build workflow.
- Persistent MySQL volume.

### Phase 1 — Authentication and Shop Foundation

**Implemented:**
- Shops and shop settings tables; user-shop relationship foundation.
- User role/mobile/language/active-state fields.
- Transactional Owner and Shop registration.
- Email/password login/logout, remember-me, password reset and login throttling.
- Inactive/suspended account checks.
- Registration does not trust client-supplied shop ID or role.
- Mobile OTP request/verification service; cryptographically generated six-digit OTP with hash-only storage.
- Five-minute expiry, single-use verification, five-attempt limit, resend cooldown and rate limiting.
- Generic unknown-mobile response.
- Sanctum token issuance after successful verification, token expiry and current-token logout.
- Daily OTP challenge-pruning command and scheduler registration.
- OTP feature tests and `docs/mobile-otp-auth.md`.

**Not yet verified complete against Phase 1 acceptance:**
- Full user profile workflow.
- Full shop profile workflow.
- Live SMS provider integration is outside the current product scope; the existing provider-independent OTP backend does not imply live SMS delivery.
- Complete phase-level acceptance review.

### Phase 2 — Multi-Tenancy Foundation

**Status: Accepted — CI verified**

**Implemented on `feat/tenant-isolation-foundation`:**
- Central `CurrentShop` service registered with request scope; tenant middleware derives shop only from the authenticated user, rejects inactive users/shops and platform-level roles, and clears context after request completion.
- Web and API business routes require tenant middleware; logout remains available to suspended shops.
- `ShopSetting` uses fail-closed tenant query scoping and a custom builder that protects bulk update/delete/increment/upsert/insert paths even when the global scope is explicitly bypassed.
- `UserBuilder` prevents shop reassignment, blocks unsafe bulk insert/upsert/delete/truncate paths, scopes bulk updates and increments to the current shop, and fails closed for unscoped bulk mutations. Controlled model-instance persistence remains available for authentication and lifecycle operations.
- `UserAuditLog` now has current-shop global query scoping, fail-closed behavior, tenant-validated model inserts and append-only mutation protection. The lifecycle service's raw insert remains a controlled system operation using the locked and validated shop/actor/target.
- Tenant cache-key helper prefixes keys with the current shop ID.
- Dedicated `tenant_private` filesystem disk and tenant-prefixed private-path helper reject traversal and absolute paths.
- `TenantAwareJob` contract and job middleware establish an active shop context and clear it after success or failure.
- Web/API route, cross-tenant model, bulk-mutation, platform-role, audit-history, cache-key, private-path and job-context regression tests.

**Infrastructure boundary review:**
- Current tenant-owned Eloquent data models are `ShopSetting` and `UserAuditLog`; shop users are protected through authenticated shop resolution, explicit shop-bound directory/lifecycle queries and `UserBuilder` mutation safeguards.
- Customer and financial modules now exist. Their resource ownership, role authorization and cross-Shop protections must be verified per resource and workflow; the Phase 2 foundation alone is not a substitute for domain-specific acceptance tests.
- The current raw OTP query-builder path targets only the system-level `mobile_otp_challenges` table. The user-lifecycle audit writer is restricted to its validated shop context. Any future raw SQL/query-builder access to tenant-owned data requires explicit review and tenant filtering.
- No production deployment or tenant-specific file/cache/job feature is claimed.

**Verification evidence — GitHub Actions Laravel CI run #17:** [run `45352021969`](https://github.com/thecoderway/kisan-khata/actions/runs/45352021969), commit `4cf1d128a4c166f8bf3dcd9b6dc6a3dc50baacba`, completed successfully on MySQL 8.4:
- Pint: **89 files PASS**.
- Composer validation: passed.
- Vite production build: passed.
- MySQL row-lock integration: **1 passed / 2 assertions**.
- Remaining Laravel suite: **131 passed / 387 assertions**.
- Combined Laravel result: **132 tests passed / 389 assertions / 0 failures / 0 skipped**.

Phase 2 is accepted as the multi-tenancy foundation. Future modules remain subject to the tenant-isolation requirements in Docs 04/05/06/09 and ADR-0002/ADR-0005; this acceptance does not pre-approve their implementation or release.

### Phase 3 — Roles and User Management

**Status: COMPLETE — accepted on `feat/tenant-isolation-foundation`**

**Implemented and reviewed:**

- **P3.1 Authorization foundation:** `UserManagementPolicy`, `UserAuditLogPolicy`, Gate registration, server-side role authorization and tenant-boundary checks.
- **P3.2 User creation and first login:** Owner-only Manager/Staff creation, server-derived shop membership, temporary password hashing, forced password change in Web and Mobile flows, restricted first-login token.
- **P3.3 Capacity enforcement:** exactly 1 active Owner, maximum 2 active Managers, maximum 5 active Staff and 8 active users total; deactivated Manager/Staff release capacity; transactional shop-row lock and atomic role/reactivation checks.
- **P3.4 User lifecycle:** Owner-only deactivate/reactivate/role change; sole Owner/self-protection; retained accounts; Sanctum token revocation and database-session invalidation in the same application DB transaction. Deactivation fails closed unless `SESSION_DRIVER=database` and session connection matches the application connection.
- **P3.5 Audit history:** append-only `UserAuditLog`, Owner-only tenant-scoped paginated Web/API history, actor/target/action/old/new/reason/timestamp, Eloquent instance and bulk mutation protections.
- **Web UI and navigation:** Owner user directory, capacity summary, create form, lifecycle and role controls, audit-history page; Manager sees only Staff name and active/deactivated status; Staff has no user-management navigation or page access.
- **API security:** Owner-only lifecycle routes, role authorization, tenant-bound target lookup, paginated audit endpoint, minimal response projection that excludes email/mobile/password/token/tenant internals.
- **Regression coverage:** Owner/Manager/Staff/platform-role authorization, cross-shop isolation, user creation and forced password change, capacity limits and reactivation, role transitions, token/session revocation, append-only audit, Web and API lifecycle success/denial paths.

**Authoritative ADR-0010 rules verified:** Owner is the only shop-user administrator; Manager is read-only for Staff identity/status; Staff cannot access User Management; Owner cannot be ordinarily deactivated/demoted; ownership transfer remains a separate future process.

**Cross-domain boundary (not a Phase 3 blocker):** Customer profile CRUD and posted Sales/Payments correction endpoints do not exist yet; their modules belong to later official phases. ADR-0010 role boundaries remain authoritative and must be enforced by Customer/Sales/Payment policies and covered by their own authorization tests when those modules are implemented. No Phase 4/5/6/7 functionality was added in this Phase 3 delivery.

**CI verification — GitHub Actions Laravel CI run #19:** [run `45353098904`](https://github.com/thecoderway/kisan-khata/actions/runs/45353098904), implementation/test commit `d9512f3370bb65f30232e329b745fa2d393a2974`, completed successfully on MySQL 8.4:
- Pint: **90 files PASS**.
- Composer validation: passed.
- Vite production build: passed.
- MySQL row-lock integration: **1 passed / 2 assertions**.
- Remaining Laravel suite: **138 passed / 430 assertions**.
- Combined Laravel result: **139 tests passed / 432 assertions / 0 failures / 0 skipped**.

Phase 3 is accepted as the complete Roles and User Management phase and was merged into `main` through PR #7. This is feature acceptance, not production deployment/release approval.

### Phase 4 — Customer Management

**Status: Implementation complete for merged scope — all delivery PRs merged into `main`.**

#### Merged delivery history

| PR | Scope | Merge commit |
|---|---|---|
| [#10](https://github.com/thecoderway/kisan-khata/pull/10) | Phase 4A — Shop Profile and LGD location selectors | `c7c6b4640676a9a6d96602cd94af4c63d203361c` |
| [#11](https://github.com/thecoderway/kisan-khata/pull/11) | Phase 4B — Customer Management | `0d1c2abcf8473871134d2482a47c3712ae117d36` |
| [#12](https://github.com/thecoderway/kisan-khata/pull/12) | Approved customer lifecycle policy and acceptance criteria | `c6e0a0fcc080b2180d47abf2fbe6d84366c08025` |
| [#13](https://github.com/thecoderway/kisan-khata/pull/13) | Prevent unsafe bulk deletion of soft-deletable tenant records | `3fd8408a47663bcb485daff77d17d9499b9d2edf` |
| [#14](https://github.com/thecoderway/kisan-khata/pull/14) | Customer lifecycle implementation | `bc783ae23d33e6583dc7d1347a2d0408ba1835b3` |

GitHub confirms all five PRs are closed and merged into `main`; none remains Draft/open.

#### Delivered scope

- Owner-authorized Shop Profile location editing with cascading Madhya Pradesh LGD State/District/Subdistrict/Village selectors and server-side hierarchy validation.
- Tenant-scoped customer create, list, detail, edit, search and pagination; Hindi/English original and translation fields; versioned customer endpoints under `/api/v1/customers`.
- Customer location is stored independently; the shop location is only a default for new customer forms and can be overridden.
- Approved customer lifecycle: Active, Inactive and Soft Deleted; Owner/Manager deactivate/reactivate/soft-delete/restore permissions; mandatory reasons where specified; tenant-scoped append-only audit history; fail-closed deletion eligibility.
- Tenant-owned SoftDeletes bulk deletion safety guard.
- No Sales, Payments or Ledger workflows were introduced in Phase 4.

#### Verification and acceptance evidence

- **Phase 4A CI:** GitHub Actions run #75, `45433670407`, on commit `cbfeac90b3a4e4554590703594de2ba0cee80acd` — formatting, Composer validation, frontend build, MySQL row-lock integration and Laravel suite passed.
- **Phase 4B CI:** run `45440619824`, on commit `8c78012c2a5e99538062d4ab871d35be0a52a307` — Pint 110 files; Composer validation and Vite build passed; MySQL row-lock integration 1 test / 2 assertions passed; Laravel suite 157 tests / 520 assertions, zero failures.
- **Phase 4 lifecycle CI:** GitHub Actions Laravel CI run #131, `45556047948`, associated with lifecycle head commit `7b30fbe08429406ae540fbc15daa71144b4581fd` — PR #14 records 168 tests / 579 assertions, zero failures; Pint, Composer validation, frontend production build and MySQL 8.4 row-lock integration passed.
- **Product Owner browser smoke test:** Owner, Manager and Staff flows manually verified. This is manual smoke-test evidence, not a claim of comprehensive browser automation.
- No local development database migration or destructive database command was run for PR #14; CI used its isolated MySQL 8.4 test service.

#### Explicitly deferred / not claimed

- Automatic translation provider integration is outside the current product scope; do not select or integrate a provider unless the Product Owner explicitly reopens that scope.
- Customer code remains nullable; no generation format has been invented.
- Customer soft-delete eligibility intentionally fails closed while financial dependency tables cannot be verified.
- No production deployment or release is claimed.

Phase 4 implementation and merged-scope verification are recorded as complete. The deferred translation provider decision must be resolved before claiming that live automatic translation is available; it does not authorize silent changes to the approved language-handling requirements.

### Geographic master data — implemented and imported (2026-11-24)

- Added the MP LGD `villages` table through migration `2026_11_24_000003_create_villages_table.php`.
- Added `lgd:import-villages`, a validation-first Artisan import command with dry-run default, selected-snapshot filtering, duplicate/required-field checks, expected-count validation, source SHA-256 stability checks, chunked inserts and transaction rollback on failure.
- Imported the 21-04-2026 snapshot: **57,484 Madhya Pradesh village records**.
- Verified total row count and unique `villageCode` count are both 57,484; all rows have snapshot date `21-04-2026` and state code `23`.
- Source CSV `imports/mp_villages.csv` is intentionally ignored by Git; the dataset itself is not committed.
- Import provenance, schema, selection rationale, command usage and verification procedure are documented in [Geographic Master Data and Import Runbook](11-geographic-master-data.md).
- This is shared reference data, not tenant data. Shop Profile and Customer location workflows are implemented and merged through Phase 4A/4B.

## 6. Remaining official phases — scope summary

Phases **5–9 and 11 are complete/accepted for their delivered scopes**. They are not remaining implementation work. The current open roadmap is:

- **Phase 10 — Crop-Season Settlement:** deferred to a future release by explicit Product Owner instruction; do not start without reactivation.
- **Phase 12 — Subscription System:** COMPLETE / ACCEPTED on 2026-12-24; manual UPI verification is the approved initial payment model. Payment-gateway integration and production deployment are not part of this completion.
- **Phase 13 — API Finalization and Android Readiness:** partially prepared by existing versioned API foundations; contract finalization, documentation, integration coverage and Android readiness remain incomplete.
- **Phase 14 — Production Readiness:** not started; hosting, HTTPS/secrets, backup/restore, monitoring, security/performance review and deployment/recovery procedures remain.
- **Phase 15 — Android Application:** not started; native workflows and integration remain future scope.

Phase 1 remains partially implemented against its full acceptance criteria; Phases 2–4 are complete for their accepted scopes. See the phase table in Section 4 for the authoritative phase-by-phase status.

## 7. Explicitly deferred integration

**Live SMS provider integration is excluded from the current product scope.** Do not select a provider, request credentials, add provider-specific dependencies or implement live delivery unless the Product Owner explicitly reopens this scope.

The existing provider-independent sender contract and fail-closed null sender remain. Current OTP tests use a fake sender and do not prove real SMS delivery.

## 8. Unresolved product/business decisions

Do not invent defaults. Obtain Product Owner approval before implementing affected behavior:
- Detailed crop-season settlement accounting.
- Backdated transaction correction/recalculation beyond approved Sale revision and Payment reversal/replacement.
- Subscription plan pricing and entitlements.
- Payment gateway.
- Hosting region and operational data-retention parameters.
- Translation provider and correction workflow.

Interest defaults, rounding/date conventions, grace-period boundary, annual settlement dates, same-date ordering, FIFO waterfall and the no-advance rule are finalized by ADR-0012 and are not unresolved.

If a relevant document or ADR conflicts or is ambiguous, stop and report the conflict before coding.

## 9. Key financial and security invariants

- Customer-facing payments are consolidated; internal FIFO allocation is required.
- Payments reduce consolidated customer payable after eligible interest is calculated through the payment date.
- Same-day subsequent payments must not duplicate interest.
- New sales retain their own sale dates; carried-forward balance has its own calculation-cycle start date.
- Excess payment is rejected; no customer advance balance exists.
- Interest events are customer payment and two Owner-configured annual Auto Settlement dates; no ordinary daily/monthly posting job.
- Posted Sales/Payments are immutable: eligible unlocked Sale corrections use revisions; Payment corrections use reversal and optional replacement. Manager/Staff cannot initiate corrections.
- Use decimal-safe arithmetic and MySQL DECIMAL for authoritative money values; never PHP floats for financial calculations.
- Resolve tenant context from authenticated membership; never trust client-supplied `shop_id`.
- Every tenant-owned query, relation, file, cache entry, export and background job must enforce tenant ownership.
- Financial posting must be transactional, idempotent, concurrency-safe and auditable.

## 10. Verified technical evidence

**Execution date:** 2026-11-23 to 2026-11-25 (recorded evidence; individual run dates are noted below)
**Environment:** local Docker Compose development environment
**Verified by Product Owner after merging PR #4:**
- Local `main` fast-forwarded to `origin/main` at merge commit `73617d1`.
- Working tree clean and local branch up to date at that time.
- `php artisan migrate:status`: all six listed migrations reported `Ran`.
- `php artisan test`: **30 passed, 113 assertions**.
- `vendor/bin/pint --test`: **53 files PASS**.
- Earlier frontend Vite production build was verified during Package 2B.

After PR #5, the Product Owner separately confirmed local `main` synced to `13ad942`, working tree clean and branch divergence `0 0`. No new application test run was reported after the documentation-only PR #5. The test results above remain the latest reported application verification, not a claim of a fresh run at `13ad942`.

**Additional feature-branch verification reported by Product Owner (2026-11-23):**
- Feature branch: `feat/tenant-isolation-foundation`, local fast-forward to commit `9cd5cc4`.
- Working tree was clean before the test run.
- `vendor/bin/pint --test`: **57 files PASS**.
- `TenantMiddlewareIsolationTest`: **10 passed, 25 assertions**.
- `TenantOwnedModelIsolationTest`: **17 passed, 26 assertions**.
- Full `php artisan test`: **57 passed, 164 assertions, 0 failures**.
- The cache/session/storage/jobs/database-access audit was also reported; findings are recorded in the Phase 2 section above.

**Phase 3 verification evidence (2026-11-24):**
- Earlier feature-branch CI run at `7c59921` passed: Pint, Composer validation, frontend production build, and Laravel tests (**113 passed / 346 assertions / 1 skipped**). The skipped test was the MySQL/InnoDB row-lock integration test because that run used SQLite, so it did not verify MySQL concurrency.
- The first MySQL 8.4 run (#9, `45348114561`) exposed a migration rollback foreign-key/index ordering defect and shared test-process migration-state interference. These were corrected in commit `b7de55665f02fc010a754e38b88b46ceedda0c4c` by fixing rollback order and isolating the MySQL row-lock group in its own CI process.
- **GitHub Actions Laravel CI run #10:** [run `45349066353`](https://github.com/thecoderway/kisan-khata/actions/runs/45349066353), commit `b7de55665f02fc010a754e38b88b46ceedda0c4c`, completed successfully against **MySQL 8.4**. Pint passed for **83 files**; Composer validation passed; Vite production build passed; MySQL row-lock integration test passed (**1 test / 2 assertions**); remaining Laravel suite passed (**117 tests / 360 assertions**). Combined Laravel result: **118 tests passed, 362 assertions, 0 failed, 0 skipped**.
- Run #10 is historical MySQL 8.4 CI evidence for the earlier Phase 3 implementation state. Formal Phase 2 and Phase 3 feature-branch acceptance is recorded in the official roadmap and the Phase 2/3 sections above; Phase 3's later CI evidence is run #19. Neither CI run is a production deployment verification.

No production deployment or release is claimed.


**Latest targeted regression verification (2026-11-24):**
- Branch: `feat/tenant-isolation-foundation`, commit `2d8c848`.
- The Product Owner fast-forwarded the local branch to this commit.
- Docker Compose `app` container executed:
  `php artisan test --compact tests/Feature/UserManagement/CreateShopUserTest.php tests/Feature/Auth/AuthenticationTest.php`.
- Result: **15 tests passed / 70 assertions / 0 failures** (2.73 seconds).
- This run specifically verifies the latest CreateShopUser authorization corrections, stale-actor regression coverage and initial Owner registration audit coverage. It is a targeted local test run, not a full-suite or CI run.

## 11. Git and delivery workflow

- Stable and sole permanent branch: `main`. Feature/documentation branches are temporary PR branches only and should be deleted after merge; do not maintain parallel `master` or other long-lived integration branches.
- Current verified `main` HEAD: `340f74302605899719514d2a6d1d39fe76db41b5` (PR #61 documentation synchronization; 2026-11-27).
- PRs #7 and #10–#14 are confirmed merged into `main`; no open Draft status is carried forward for these deliveries.
- All feature and documentation changes use reviewable PRs. Standing Product Owner authorization permits merge when CI is green, GitHub reports the PR mergeable, and no unresolved blocker or hold exists; otherwise stop and report.
- Update status only from verified repository, CI, test or Product Owner evidence.
- Keep this document and relevant technical documentation synchronized with accepted implementation.

## 12. Immediate next steps

This is the current release-readiness execution order selected by the Product Owner. Older dated notes remain historical and do not override this sequence.

1. **F-05 — Per-device Token Revocation:** add device-aware token identification, safe device listing, single-device revocation and revoke-other-devices behavior, with ownership/authorization and automated tests.
2. **F-06 — Audit Log Tamper Resistance:** audit write coverage, add an integrity hash-chain and verification command, apply runtime database least-privilege controls at deployment, detect/report integrity failures, and test tampering protections.
3. **F-02 — Production Environment Security:** finalize production environment, HTTPS and trusted-proxy topology, secure cookies, database/network/file permissions, secrets, logging/monitoring, backup/restore and deployment configuration.
4. **Production Deployment:** deploy only after the preceding security work and release checks are accepted; verify migrations, production build, HTTPS, backups/restore, monitoring and critical workflows.
5. **Email SMTP Configuration:** after deployment, configure real SMTP delivery and verify password reset and email verification end to end.

F-03 Shop App security headers/Alpine CSP work is complete through PR #240 and is not part of the pending queue. Other longer-term roadmap items remain separately tracked; they are not inserted into this five-step release-readiness sequence. No production data change, deployment or production configuration without separate explicit Product Owner approval.

The accepted financial, inventory, subscription and mobile-first UX work remains complete as recorded in the sections below. Live SMS provider integration remains outside current product scope unless explicitly reopened.

## 13. Phase 5 status — 2026-11-27 (updated after PR #60 and manual testing)

> **Historical snapshot — superseded:** This dated section records the status as it stood on 2026-11-27. It is not the current Phase 5 status. The later acceptance record in Section 27 and the current phase table in Section 4 govern; Phase 5 is accepted for its delivered scope.

**Current delivery baseline:** Phase 5 financial implementation and automated acceptance through Batch 8.8 are merged into `main`; PRs #53–#56 and #60 add subsequent UI, customer lifecycle and legacy Interest Policy follow-ups. The current `main` HEAD is `340f74302605899719514d2a6d1d39fe76db41b5`. The Product Owner reports that all manual browser tests performed so far are passing. The controlled Projection Mismatch/Repair test has also passed in the local Demo Shop. Phase 5 remains OPEN only for explicit Product Owner final sign-off; production readiness is a separate later phase.

Controlling decision: `docs/decisions/ADR-0012-approved-financial-rules.md`.

The approved financial rules remain unchanged: consolidated customer-facing payments with internal FIFO allocation; per-Sale waterfall; excess-payment rejection and no advances; Shop/Customer interest policy; 30-day Shop grace period; Actual Days / 30; HALF_UP two-decimal rounding; [start inclusive, end exclusive) intervals; annual settlement dates defaulting to 30 March and 30 October; Payment-before-settlement ordering on shared dates; append-only, tenant-scoped, atomic, idempotent, concurrency-safe and auditable financial history.

**Merged delivery history:**
- Batch 5 — Annual Interest Auto Settlement: PR #40, merge commit `b30348130141ab6a43d2a2a56e151d389e3c38f9`.
- Batch 6 — Ledger Projection & Reconciliation: PR #41, merged.
- Batch 7 — Financial Authorization, APIs & UI: PR #43, merge commit `7b8b9791e04788569dc09935cc1854982732c717`.
- Batch 8.2 — projection repair lock ordering and recurring settlement calendar validation: PR #44, merge commit `a187480a4cdf132a1ffe6b3af4a8ac185b4b226d`.
- Batch 8.3 — lock-first, atomic repair through the actual authenticated API endpoint: PR #45, merge commit `bc9afb78811ca28d2238506bcba6ec1154ad05d7`.
- Batch 8.4 — release-gate documentation synchronization: PR #46, merge commit `a97cf7f9272e5a3d880a0a74ff23d43f633e9c3c`.
- Batch 8.5 — repair rollback/audit atomicity and reconciliation authorization regressions: PR #47, merge commit `5f98e0d4cdd3cf11eb3786004cac3a359aacb18c`.
- Batch 8.7 — complete financial workflow and correction-authorization acceptance: PR #49, merge commit `a67edfaacfc660ce0ecc9bae88ffa3e01307e5f4`.
- Batch 8.8 — real MySQL 8.4 concurrency acceptance for competing Payments, Sale-versus-Payment FIFO and same-day Payment/annual settlement: PR #50, merge commit `c740e44434071062c4cb8eac546f375a7e234126`.

**Batch 8.3 CI evidence:** GitHub Actions run [45868343441](https://github.com/thecoderway/kisan-khata/actions/runs/45868343441) completed successfully. All job steps passed, including MySQL row-lock integration, the remaining Laravel test suite, PHP formatting, Composer validation and Vite production build. This is CI evidence for the merged PR head; it is not production deployment or a full release acceptance sign-off.

**Batch 8.5 CI evidence:** GitHub Actions run [45872271027](https://github.com/thecoderway/kisan-khata/actions/runs/45872271027) completed successfully. All steps passed, including MySQL row-lock integration, remaining Laravel tests, Pint formatting, Composer validation and Vite production build. PR #47 adds failure-injection rollback coverage proving projection repair and its audit event roll back together, Manager/Staff repair denial and Owner cross-Shop customer denial, plus policy denial-matrix coverage. This is targeted regression evidence, not complete Phase 5 acceptance.

**Manual acceptance update (2026-11-27):** The Product Owner reports that the manual tests they performed across the remaining browser workflows are passing. The controlled Projection Mismatch/Repair test was completed in local Demo Shop ID 156 against synthetic Customer ID 26. Baseline reconciliation was consistent. A controlled ₹1 mismatch was introduced only in the derived customer_accounts projection (principal ₹9,431.00 and total ₹9,553.11); Ledger, Sales, Payments and snapshots were not modified. Reconciliation detected the principal and total mismatches. repairAndReconcile() returned repaired=true, consistent=true, and no discrepancies. Final read-only verification confirmed principal ₹9,432.00, interest ₹122.11, total ₹9,554.11, and projection version 6. All three snapshots were rebuilt with their original source ledger IDs (2, 3 and 5); Sale 1 remained PAID and Sale 2 remained PARTIALLY_PAID. Audit Log ID 316 records the before-state discrepancies and consistent after-state. Browser automation is not configured; this is Product Owner-reported local manual evidence, not CI evidence. Automated workflow, role/cross-Shop, rollback, MySQL 8.4 concurrency, formatting, Composer and Vite checks remain supported by their separately recorded CI runs.

**Separate later-stage release gates:** production environment configuration, backup/restore evidence, monitoring and deployment/recovery procedures belong to Phase 14 Production Readiness. Branch-protection and required-check settings remain unknown because the current GitHub integration cannot inspect repository administration settings; a repository administrator must verify them before release.

No production deployment, production data change, migration execution or release is claimed. Database migrations and deployment require separate explicit Product Owner approval.

## 29. Customer lifecycle financial visibility policy and implementation (2026-11-27)

ADR-0016 is ACCEPTED and indexed in `docs/decisions/README.md`; Business Rules are updated to v2.3. PR #58 (`1a573d813fe10d8113f1b316c5b67b448f3498a2`) merged the policy and implementation. Latest CI run #45970399456 (run #1400) completed successfully: PHP formatting, frontend unit tests, frontend build, MySQL row-lock integration and the remaining Laravel test suite all passed. The implementation separates Active-only Sale/Payment selectors, financial-history-only Ledger/Reconciliation selectors, and non-deleted customer selection for Owner-managed interest policy; preserves historical Sale/Payment customer identity and lifecycle labels for soft-deleted legacy records; restricts the deleted-customer directory to Owner/Manager; and enforces tenant/role authorization plus customer-first lock ordering. Automated regression coverage is merged. The Product Owner subsequently reports successful manual testing of the remaining browser workflows. The controlled Projection Mismatch/Repair scenario has since passed in local Demo Shop ID 156 / synthetic Customer ID 26; Phase 5 remains OPEN pending explicit final sign-off. PR #58 itself included no migrations, data backfills, production operations or deployment.

## Phase 5 — Historical Batch 5 and Batch 6 delivery note (superseded)

The original in-progress delivery notes below were superseded by the merged delivery baseline in Section 13. Batch 5 (PR #40) and Batch 6 (PR #41) are both merged into `main`; neither remains open. The current Phase 5 state and release gate are recorded in Section 13 and the current roadmap release-gate section.

## Phase 5 — Batch 7 and Batch 8 delivery correction (2026-11-26)

This delivery history is superseded by the current Phase 5 status in Section 13 above:
- Batch 5: merged via PR #40.
- Batch 6: merged via PR #41.
- Batch 7: merged via PR #43.
- Batch 8.2: merged via PR #44.
- Batch 8.3: merged via PR #45.
- Batch 8.4 is documentation synchronization only; it does not close the overall Phase 5 acceptance/release gate.
- Batch 8.5 is targeted rollback/audit atomicity and reconciliation authorization regression coverage; it does not close the overall Phase 5 acceptance/release gate.
- No production migration, production data change, deployment or release is included or authorized.


---

## 26. Phase 5 — Batch 8.7 financial workflow acceptance (2026-11-27)

Batch 8.7 was merged through PR #49 at `a67edfaacfc660ce0ecc9bae88ffa3e01307e5f4`. It adds a consolidated acceptance test for Sale, sale-day automatic Payment, normal Payment/FIFO, annual interest settlement and ledger reconciliation; failure-injection rollback checks for Paid Sale/automatic Payment and normal Payment; and authenticated Payment correction API checks for Owner, Manager, Staff and cross-Shop isolation.

The delivery also aligns `AGENTS.md`, `CLAUDE.md` and `.claude/rules/financial-integrity.md` with ADR-0012: customer-facing Payments remain consolidated while immutable internal FIFO allocation records are required. ADR-0012 supersedes the older ADR-0004 prohibition on internal Sale-wise allocation.

**Verification:** PR #49 feature-head CI runs [45876775514](https://github.com/thecoderway/kisan-khata/actions/runs/45876775514) and [45876767753](https://github.com/thecoderway/kisan-khata/actions/runs/45876767753) completed successfully, including MySQL 8.4 integration, remaining Laravel tests, Pint, Composer validation and Vite build. The post-merge `main` CI was also subsequently verified green in runs [45877841024](https://github.com/thecoderway/kisan-khata/actions/runs/45877841024) and [45877068509](https://github.com/thecoderway/kisan-khata/actions/runs/45877068509).

Browser automation is not configured; browser-level financial UI smoke acceptance remains a Product Owner manual sign-off item. No production database, production migration, backfill, deployment or release was performed or authorized. See [Batch 8.7 financial workflow acceptance](phase-5-batch-8-7-financial-workflow-acceptance.md).


## 27. Phase 5 — Batch 8.8 MySQL financial posting concurrency acceptance (2026-11-27)

Batch 8.8 is merged through PR #50 at merge commit `c740e44434071062c4cb8eac546f375a7e234126`. It adds `tests/Feature/Financial/FinancialPostingConcurrencyTest.php` with three MySQL 8.4 multi-connection/fork-based concurrency scenarios:

1. Two competing normal Payments: the first Payment holds the Customer lock; the second waits, re-reads the committed payable and is rejected rather than overdraw the account.
2. Sale-versus-Payment race: a Payment waits for an uncommitted Sale, then observes the committed Sale and allocates FIFO across both eligible Sales.
3. Payment-versus-same-day annual settlement: Payment posting and settlement serialize on the Customer lock; the settlement does not post duplicate interest and reconciliation remains consistent.

**Observed CI evidence:** [run 45879804264](https://github.com/thecoderway/kisan-khata/actions/runs/45879804264) completed successfully on head `5fd97786b7ca78bd22a1f200d36cebf551182be4`. Composer validation, Pint, Vite production build, MySQL 8.4 row-lock integration group and remaining Laravel test suite all passed. The three new concurrency tests passed as part of the MySQL row-lock group. No application behavior or schema changed; this batch adds test coverage only.

The post-merge `main` CI run [45880048532](https://github.com/thecoderway/kisan-khata/actions/runs/45880048532) completed successfully on merge commit `c740e44434071062c4cb8eac546f375a7e234126`; post-merge CI is green.

Detailed scenario setup, locking assertions, fixture cleanup and CI evidence are recorded in [Batch 8.8 MySQL financial posting concurrency acceptance](phase-5-batch-8-8-financial-posting-concurrency-acceptance.md).

**Scope and safety:** no production database, production migration, backfill, deployment or release was performed or authorized. Product Owner browser/UI smoke acceptance remains outstanding; Phase 14 production readiness and repository-admin branch-protection verification remain separate gates.


## 28. Phase 5 — Financial UI follow-up and partial browser acceptance (2026-11-27)

**Current main baseline:** `6506a4a01526cc54959712721b8f9d30465a88cd`.

Merged follow-ups after Batch 8.8:
- PR #53: customer directory loading for financial workflows and JS helper tests.
- PR #54: Sales/Payments server-side tables, auto filters, pagination and asynchronous action drawers.
- PR #55: Customer-style pagination presentation and improved drawer field layout.
- PR #56: working numbered pagination/Tabler arrows, independently scrollable sidebar with visible shop/logout footer, and Interest Settings moved into Settings.

**Manual evidence reported by Product Owner:** Sales/Payments listing and filters, customer dropdown, drawer layout, pagination navigation and sidebar behavior were checked in the local browser and confirmed working. Local frontend production build succeeded after pulling these changes. This is limited UI smoke evidence, not full Phase 5 acceptance.

**Still required:** create a fresh Shop through registration in a separate Incognito/browser profile; verify Shop A/Shop B isolation; verify Owner/Manager/Staff permitted and forbidden actions; exercise Sale, Payment, FIFO allocation, interest, ledger, reconciliation and explicit repair workflows; verify validation/error/success behavior. No new-Shop acceptance has yet been reported. Phase 5 remains OPEN.

**CI evidence:** post-merge `main` run [45961048236](https://github.com/thecoderway/kisan-khata/actions/runs/45961048236) completed successfully, including PHP formatting, automated tests and frontend build. CI does not replace browser acceptance.

**Next sequence:** complete fresh-Shop browser acceptance, record results, close Phase 5 acceptance, then begin Phase 6. Do not start Phase 6 implementation before Phase 5 sign-off.

## 30. Phase 5 — PR #60 legacy Interest Policy follow-up and manual acceptance update (2026-11-27)

**Current Git baseline:** PR #61 merged into `main` at `340f74302605899719514d2a6d1d39fe76db41b5`. The Product Owner ran `git fetch` and `git pull --ff-only origin main`; local `main` and `origin/main` are synchronized at this commit, and git status showed only the existing untracked pre-Phase-5 SQL backup. That backup must not be deleted, modified, staged or committed. GitHub branch inventory currently shows `main` plus temporary PR branches; the intended repository policy is one permanent branch (`main`) with merged temporary branches cleaned up.

**PR #60 scope:** supports legacy shops without a DEFAULT Interest Policy, initializes the approved zero-interest default during new shop registration, adds an idempotent backfill migration for existing shops, records policy initialization in the financial audit log, and moves Shop Interest Policy and Customer Interest Override forms into shared asynchronous right-side drawers. It also includes sidebar scrollbar/accessibility improvements and regression tests. PR: https://github.com/thecoderway/kisan-khata/pull/60.

**Local migration evidence (Product Owner-reported):** migration `2026_11_27_000001_backfill_default_interest_policy_for_existing_shops` was executed in the local development environment after explicit approval. The missing DEFAULT policy/version for legacy Shop ID 155 was verified with the approved defaults (0% monthly rate, 30 grace days, capitalization OFF, PRINCIPAL_FIRST, 30 March and 30 October settlement dates) and one audit entry. The Product Owner confirmed the Interest Settings UI works after migration. This is local-development evidence only; no production migration or deployment is claimed.

**Manual acceptance evidence (Product Owner-reported):** the Product Owner reports that the remaining manual tests they performed are passing. The demo Shop used for safe workflow testing is Maa Bijasan Krishi Sewa Kendra (Shop ID 156). The controlled Projection Mismatch/Repair test has passed for synthetic Customer ID 26: only the derived account projection was deliberately mismatched, reconciliation detected it, repair restored the ledger-derived account and snapshots, Sale statuses remained correct, and Audit Log ID 316 captured before/after evidence. The exact observed values and source IDs are recorded in Section 13 above.

**CI qualification:** the available commit-workflow and combined-status lookups did not return a CI run or status for `f9d12a28`. This is an inability to independently verify CI through the available lookup, not evidence of failure or success. Do not label PR #60 CI green without a matching successful run and job results.

**Acceptance boundary:** the controlled Projection Mismatch/Repair test is complete and passed. Phase 5 remains OPEN only until the Product Owner explicitly gives final sign-off. Phase 6 implementation must not begin before that sign-off. No production data changes, production migration, deployment or release are claimed.
## 31. Phase 5 — Controlled Projection Mismatch and Repair acceptance (2026-11-27)

**Status: PASS — local controlled scenario completed; formal Product Owner sign-off remains OPEN.**

The test used Demo Shop ID 156 (Maa Bijasan Krishi Sewa Kendra) and synthetic Customer ID 26 (account ID 1). The pre-test baseline was principal ₹9,432.00, interest ₹122.11 and total payable ₹9,554.11, with projection version 5. Baseline reconciliation returned consistent with no discrepancies.

A deliberate ₹1 mismatch was introduced only in the derived customer_accounts projection: principal ₹9,431.00 and total payable ₹9,553.11. No Ledger entry, Sale, Payment or snapshot was edited to create the mismatch. Read-only reconciliation correctly returned consistent=false with principal and total projection discrepancies.

The authorized local repairAndReconcile() operation returned repaired=true, consistent=true and an empty discrepancy list. Final read-only verification confirmed:
- Account projection restored to principal ₹9,432.00, interest ₹122.11 and total payable ₹9,554.11; projection version advanced to 6.
- All three snapshots were rebuilt correctly for 2026-05-15, 2026-06-02 and 2026-07-20, retaining source Ledger Entry IDs 2, 3 and 5.
- Posted Sale 1 remained PAID; posted Sale 2 remained PARTIALLY_PAID.
- Audit Log ID 316 records action financial.customer_projection_repaired, entity customer_projection / Customer 26, the pre-repair discrepancies and the consistent post-repair state.
- Final reconciliation returned consistent=true and discrepancies=[].

This is local development evidence only. It does not constitute production verification, production readiness or deployment approval. No production data, production migration, deployment or release was performed.

**Phase 5–7 acceptance:** Product Owner formally accepted Phases 5, 6 and 7 on 2026-11-27. Phase 5 local UI smoke checks were reported working fine. Phase 6/7 are accepted for the delivered scope; any deferred features or later-phase scope remain subject to the approved roadmap and explicit exclusions.

**Git branch policy:** main is the sole permanent integration branch. Other branches are temporary PR branches and should be deleted after their PRs are merged. Do not create a parallel master branch or retain long-lived feature/documentation branches.

## 26. Phase 5 — Batch 7B merged and Batch 7C combined acceptance (2026-11-27)

### Batch 7B — Payment reversal/replacement safeguards

- PR [#66](https://github.com/thecoderway/kisan-khata/pull/66) merged into `main`.
- Merge commit: `2651776c0698d14bb3c51743f4c541ac110ab114`.
- Exact PR head `3245b2a730221da0372f211b2c16b60a1dd7534d` passed GitHub Actions CI, including Pint, frontend tests/build, MySQL row-lock integration and the remaining Laravel suite.
- Protected builder safeguards cover 12 immutable/append-only financial record models. Reversal rollback, inactive Owner, later-Payment dependency, completed annual settlement restriction, idempotency and Payment Details history regression tests are included.
- No migration/schema or production changes.

### Batch 7C — Combined financial lifecycle acceptance

- Dedicated branch: `test/batch-7c-combined-financial-acceptance`.
- Acceptance specification: [Batch 7C Combined Financial Lifecycle Acceptance](phase-5-batch-7c-combined-financial-lifecycle-acceptance.md).
- Added a combined multi-Sale lifecycle acceptance test to `Batch87FinancialWorkflowAcceptanceTest`: two ₹5,000 unpaid Sales; ₹4,000 and ₹2,000 normal Payments; FIFO allocation across both Sales; reverse the latest Payment and post an equal replacement; verify Sale statuses, ₹4,000 final payable, ledger net, audit actor/reason, Payment Details revision history and reconciliation.
- Existing Batch 6, 7B, 8.7 and 8.8 tests are reused for projection repair, authorization/tenant isolation, rollback/idempotency, interest and MySQL 8.4 concurrency rather than reimplementing those engines.
- **Current state:** implementation branch prepared; exact-head CI and Product Owner manual UI acceptance are pending. Batch 7C is not yet marked complete.
- No migrations, schema changes, production DB operations, deployment or release. Permanent exclusions remain Crop/Season tagging, Sale Bill Attachment and Payment Receipt Attachment; no advance balances or physical deletion.



## 27. Product Owner acceptance — Phases 5, 6 and 7; Phase 8 next (2026-11-27)

### Formal acceptance decision

The Product Owner explicitly accepted **Phase 5 — Financial Foundation**, **Phase 6 — Credit Sales**, and **Phase 7 — Payments** as complete on 2026-11-27. This acceptance is recorded as a product/functional sign-off for the delivered scope.

- Phase 5: financial core, ledger posting, projections, reconciliation/repair, interest and annual settlement foundations, audit/idempotency/concurrency safeguards, and combined lifecycle acceptance are merged. Batch 7C local UI smoke acceptance was reported successful by the Product Owner.
- Phase 6: Sale creation/posting, listing/details, controlled Owner correction/revision, audit and authorization safeguards were delivered early within the Phase 5 financial batches and are accepted as the Phase 6 delivered scope.
- Phase 7: consolidated Payment posting, FIFO allocation, interest integration, excess-payment rejection, Payment details/history, Owner-only reversal/replacement, audit/idempotency/concurrency safeguards were delivered early within the Phase 5 batches and are accepted as the Phase 7 delivered scope.
- Do not recreate or duplicate these existing services, APIs, UI components, migrations or financial engines merely to follow the nominal phase sequence.
- Product Owner acceptance does not authorize production migration, production data mutation, deployment or release.

### Evidence and boundaries

- Current accepted main baseline at the time of sign-off: `e197205e6ac9df41efdc08b2bdf55b55553ed5d1`.
- PR #67 Batch 7C is merged. Pre-merge exact-head CI was green (runs #1549/#1550 as recorded in delivery history); post-merge main CI status is not asserted here.
- Product Owner confirmed local dashboard access and reported all requested local UI smoke checks working. No additional financial transactions were created for this smoke check.
- The local untracked backup `kisan_khata_before_phase5_2026-11-27_051801.sql` remains untouched.
- Previously approved exclusions remain: no advance balances, physical deletion, crop/season tagging, Sale bill attachment or Payment receipt attachment unless separately approved.

### Phase 8 — Customer Ledger: implementation report and work plan

**Objective:** deliver a complete, deterministic, consolidated customer account ledger using the existing ledger entries and financial accounting engine as the source of truth.

#### Reuse existing foundations (do not rebuild)

- Append-only ledger entries and authoritative financial posting services.
- Customer account balance projections and projection repair.
- Reconciliation service and its read-only report/controlled repair workflow.
- Existing Customer Ledger API/workspace foundations and tenant/role controls.
- Existing interest and annual settlement posting foundations.

#### Required read-only audit before implementation

1. Inspect ledger entry schema/model, entry types, source transaction links, indexes and tenant scoping.
2. Trace the ledger query/service used by Customer Ledger UI/API; confirm whether it reads authoritative ledger entries or derives from mutable projections.
3. Verify opening balance semantics and how carried-forward principal/interest is represented; do not invent an opening-balance posting rule.
4. Verify chronological ordering and deterministic tie-breakers for same-day Sales, Payments, interest and settlement entries.
5. Verify running balance arithmetic uses decimal-safe values and matches CustomerAccount projection and reconciliation.
6. Inspect existing filters, pagination, endpoint authorization, Owner/Manager/Staff visibility and cross-Shop denial.
7. Inspect printable/print CSS and Hindi/English font/rendering support; distinguish browser print from PDF export (PDF/export may be a later report-phase deliverable unless approved).
8. Inventory existing automated tests and UI acceptance gaps.

#### Phase 8 delivery scope

- Complete customer-wise chronological ledger view with opening/carry-forward balance clearly distinguished from current-period transactions.
- Show Sale, consolidated Payment, Interest, Settlement and approved adjustment/correction entries with original dates and human-readable descriptions.
- Show Payments as one consolidated customer payment entry; never display internal FIFO allocation rows as separate customer-facing payments.
- Deterministic running balance after each entry; preserve source transaction date and immutable history.
- Date range filters, pagination and customer navigation; totals must reconcile with the accounting engine.
- Responsive, readable ledger UI with clear debit/credit/balance columns.
- Hindi and English printable ledger layout, with correct glyph/font output.
- Tenant isolation, role permissions, audit/history integrity and API contract coverage.

#### Explicit non-goals / decisions to resolve before coding

- No new accounting engine, duplicate ledger tables, duplicate migrations or independent balance calculator.
- No changes to approved FIFO, interest, settlement or posting rules.
- No customer advance balance.
- Do not invent opening-balance import/adjustment behavior; identify existing semantics and request Product Owner decision if absent.
- Do not add PDF export, Excel/CSV export, crop/season settlement or new adjustment transaction types under Phase 8 without scope approval; align exports with Phase 11 and crop-season accounting with Phase 10.
- No production DB operations or deployment.

#### Acceptance criteria

- Ledger rows are tenant-scoped and authorized server-side.
- Displayed entries reconcile exactly to authoritative ledger totals and customer projection.
- Payments appear consolidated, not split into FIFO allocation rows.
- Ordering and running balance are deterministic for same-date entries.
- Date filters preserve opening/carry-forward balance semantics.
- Hindi and English print output is legible and complete.
- Automated tests cover ledger types, date boundaries, running balances, permissions, cross-Shop isolation and reconciliation.
- Pint passes every changed PHP file; full relevant CI including MySQL 8.4 passes; frontend build/tests pass.
- Product Owner completes browser UI and print acceptance before Phase 8 closure.

#### Read-only acceptance audit completed — 2026-11-27

The audit confirmed that the existing Customer Ledger API reads tenant-scoped authoritative `LedgerEntry` rows, applies deterministic `effective_date → sequence_number → id` ordering, supports date filters and pagination, calculates separate principal/interest running balances with `Brick\\Math\\BigDecimal`, and derives opening balances from prior entries. Existing role authorization and tenant scoping are present.

**Phase 8 acceptance gaps:**
1. `CustomerLedgerController` paginates raw ledger rows. `PaymentPostingService` creates one internal ledger entry per FIFO allocation item, so one customer-facing Payment can appear as multiple rows. Aggregate Payment display rows before pagination and running-balance calculation; preserve every underlying immutable ledger entry and all FIFO allocations.
2. The live financial workspace has no completed Hindi/English customer-ledger print workflow. The prototype HTML is not live acceptance evidence.
3. Automated regression coverage is not yet sufficient for consolidated Payment display, date boundaries, opening/carry-forward, pagination, same-day ordering, running balances and cross-Shop denial. Browser and print acceptance remain pending.

**Phase 9 acceptance gaps:**
1. Existing policy-version history is not calculation history. A read-only customer-facing API/UI for calculation runs and items is missing.
2. Calculation transparency is missing: policy version/rate, eligible interval and actual days, grace-period treatment, principal basis, posted interest and settlement linkage need to be explainable to the customer.
3. Scenario regression and formal acceptance remain incomplete for grace-period boundaries, customer overrides, policy transitions, capitalization ON/OFF, payment waterfall, date boundaries, rounding, same-date payment/settlement ordering, duplicate prevention and reconciliation.

#### Approved Phase 8 delivery batches

- **8A — Consolidated Ledger Entries (authorized; active):** group internal allocation-level ledger records into one customer-facing Payment row before pagination and running-balance calculation. Preserve the authoritative append-only ledger, internal FIFO allocations, source IDs, date ordering and decimal-safe arithmetic. No new accounting engine or financial posting changes.
- **8B — Ledger regression tests:** opening/carry-forward, date boundaries, pagination, running balances, deterministic same-day ordering, consolidated Payment display, authorization and tenant isolation.
- **8C — Printable Ledger:** live Hindi/English print layout with customer details, opening balance, transactions, debit/credit and closing balance.
- **8D — Automated, browser and print acceptance:** run relevant automated tests and CI; Product Owner verifies browser and print output before Phase 8 closure.

Phase 8 Batch 8A implementation is authorized after completion and review of the read-only audit. No database schema change, migration, production operation, or change to underlying FIFO/accounting rules is authorized by this batch.


---

## 28. Product Owner acceptance — Phase 8 Customer Ledger (2026-11-27)

The Product Owner confirmed **all Batch 8D browser acceptance checks passed**. Phase 8 — Customer Ledger is therefore **COMPLETE / ACCEPTED** for the delivered scope.

### Merged delivery and verification

| Batch | Scope | Pull request | Status |
|---|---|---|---|
| 8A | Consolidated customer-facing Payment ledger entries | [PR #69](https://github.com/thecoderway/kisan-khata/pull/69) | Merged; CI green |
| 8B | Ledger regression coverage and balance/date/pagination correctness | [PR #70](https://github.com/thecoderway/kisan-khata/pull/70) | Merged; CI green |
| 8C | Printable customer ledger statement | [PR #71](https://github.com/thecoderway/kisan-khata/pull/71) | Merged; CI green |
| 8D | Combined browser, print/PDF and financial ledger acceptance | Product Owner browser verification | Passed, user-confirmed |

- PRs #69, #70 and #71 are closed and merged into `main`.
- Local `main` and `origin/main` were verified at the same commit: `2e53191715edbd3293736586887965c9b53e5dca`.
- Docker app, database, frontend, Nginx and phpMyAdmin services were reported running; MySQL reported healthy.
- The Product Owner reported all checklist items passed, including consolidated payments, opening/carry-forward and running balances, date boundaries, pagination, same-day ordering, printable statement contents, multi-page output, and final regression checks.
- The untracked local backup `kisan_khata_before_phase5_2026-11-27_051801.sql` was preserved.
- No production migration, production data mutation, deployment or release is claimed.

### Phase 9 — Interest Engine: previously approved execution plan

Phase 9 is the next implementation phase. Preserve the existing approved interest calculation basis, business rules, ADRs and accounting behavior. Reuse existing interest policy, calculation, posting, capitalization, FIFO and annual settlement foundations; do not duplicate or silently alter them.

1. **Batch 9A — Calculation History API:** implement a secure, read-only API for interest runs and calculation items, including policy version, cutoff date and posted interest. Enforce tenant isolation and role authorization. Expose historical records without recalculating, posting, mutating or changing financial data.
2. **Batch 9B — Interest Transparency UI:** provide customer-wise interest calculation history and a clear calculation breakdown, including the source run/item and relevant policy/calculation details already persisted.
3. **Batch 9C — Regression Coverage:** add and run scenario tests for grace period, policy changes, capitalization, payment waterfall, rounding and same-day settlement. Preserve the approved calculation basis and deterministic financial behavior.
4. **Batch 9D — Acceptance:** complete automated tests, UI verification and financial reconciliation before Phase 9 is marked complete.

Phase 9 work must begin with a read-only audit of the existing interest models, calculation runs/items, policy versioning, calculation and posting services, cutoff semantics, ledger links, APIs, UI, authorization, tenant isolation and existing tests. Do not create a second interest engine or duplicate calculation history. No production operations or deployment are authorized by this plan.

---

## 32. Phase 9 completion; Phase 10 future deferral and Phase 11 planning review (2026-11-27)

### Phase 9 completion record

- **PR #73:** [Phase 9 — Interest calculation history and transparency](https://github.com/thecoderway/kisan-khata/pull/73), merged into `main`.
- **Feature branch:** `feature/phase-9-interest-history-transparency`.
- **Merge commit:** `6a9146c496b82143a7813683ed32a178eb60efb3`.
- **Exact PR head:** `04a0a60cca3ddcc4f5adbfe6a6d56a813b4cc91b`; its two GitHub check runs completed successfully.
- Read-only, tenant-scoped customer interest calculation history list and run-detail APIs reuse persisted calculation runs/items.
- Customer-wise Interest Transparency UI exposes persisted calculation breakdown and relevant policy, interval, principal, interest, capitalization, ledger and event linkage fields.
- API regression coverage includes authorization, tenant isolation, filters, pagination validation and read-only behavior.
- Financial regression coverage preserves existing calculation/posting behavior and covers historical policy segmentation and related interest invariants.
- No migration/schema change and no change to the calculation engine, financial posting, ledger or policy rules were introduced by PR #73.
- Product Owner confirmed the customer-wise Interest History UI, calculation breakdown, filters and pagination tests passed.
- The Product Owner's local interpretation of the displayed 30-day grace period and 22 eligible days was discussed and accepted for this test scenario. The display's day-count terminology must remain grounded in persisted fields; do not reinterpret or change calculation semantics without a separate audit and approval.
- **Read-only acceptance qualification:** automated tests cover read-only API behavior. A live browser before/after database comparison was not independently performed because interactive browser control was unavailable. Do not claim that this specific manual DB comparison was completed.
- No production migration, production data mutation, deployment or release is claimed.

### Phase 10 — Crop-Season Settlement: deferred to a future release

Phase 10 is explicitly deferred by the Product Owner and will not be developed in the current work plan. The following is retained only as a future scope reference; it is not authorization to audit further or implement:
- Settlement preparation and calculation.
- Full and partial settlement.
- Carry-forward of remaining outstanding to the next crop season.
- Settlement history and audit history.
- Settlement services, ledger entries, API, UI and automated tests.

On future reactivation, acceptance must establish that full settlement closes only the eligible balance; partial settlement retains the correct residual; carry-forward preserves outstanding and prior financial history; interest follows approved rules; duplicate settlement is prevented; and all settlement actions are auditable.

### Phase 10 reactivation gate (future, only if explicitly requested)

Before implementation, inspect existing code and persisted architecture for:
1. Crop/season master data and any existing Sale crop/season fields or tagging support (do not assume the roadmap's legacy Sale tagging text is already implemented).
2. Existing annual interest settlement models/services, settlement runs/items, ledger entry types, idempotency keys and financial audit events.
3. Customer account principal/interest balances, FIFO allocations, outstanding projections and reconciliation behavior before/after existing annual settlement.
4. Existing settlement-related API routes/controllers, workspace UI, authorization policies, tenant scoping and role visibility.
5. Existing migrations, indexes, foreign keys, uniqueness constraints and deletion/immutability safeguards.
6. Existing automated tests for annual settlement, same-date payment ordering, duplicate prevention, rollback, concurrency and ledger reconciliation.
7. Whether crop-season boundaries, eligible Sale selection, partial settlement allocation, carry-forward destination, treatment of posted/unpaid interest, and settlement correction/reversal semantics are explicitly defined in approved requirements/ADRs.

Only after explicit reactivation, perform a fresh read-only audit and business-rule review before implementation. Until then, no further Phase 10 work is authorized.

### Phase 10 future safety and approval boundaries

- Do not invent crop-season dates, crop eligibility, settlement allocation order, carry-forward semantics, interest treatment or correction rules.
- If a required business rule is absent or conflicts with ADR-0012 or another accepted ADR, stop and request Product Owner clarification; update approved documentation before coding.
- This deferral record authorizes no code changes, migrations, database writes, financial postings, production operations, deployment or release.
- Any implementation proposal must identify schema changes, transaction/locking/idempotency strategy, tenant/role authorization, audit requirements, regression tests and migration/data-safety implications before implementation approval.


---

## 33. Phase 10 deferral and Phase 11 review (2026-11-27)

### Product Owner direction — Phase 10

- Phase 10 Crop-Season Settlement is deferred to a future release.
- It is not the next phase and must not be started, scheduled for implementation, branched, or subjected to further design/audit work unless the Product Owner explicitly reactivates it.
- Existing annual-interest settlement is not crop-season settlement.
- This is a roadmap sequencing decision; it does not remove the future scope placeholder from the roadmap.

### Phase 11 review findings

Inspected current `main` routes, financial controllers, workspace Blade view, ledger print JavaScript and Composer dependencies.

**Reusable foundations found:**
- Sales listing API: tenant-scoped, searchable, date/customer filters, stable sorting and pagination.
- Payments listing API: tenant-scoped, searchable, date/customer/payment-method filters, stable sorting and pagination.
- Customer Ledger API: consolidated customer-facing rows and principal/interest running balances.
- Customer Ledger UI already exposes a Print/PDF action; the print helper retrieves all ledger pages for the selected statement.
- Interest Calculation History API: customer-specific persisted run/item history, cutoff date filters and pagination.
- Existing financial workspace sections: Sales, Payments, Ledger, Interest, Reconciliation and Audit.
- Existing authorization policies and tenant middleware are the required baseline for report access.

**Gaps found in inspected scope:**
- No dedicated report centre or aggregate shop-wide report API/controller was found.
- No general CSV or XLSX export workflow was found.
- No server-side general PDF report-generation service was found; existing ledger output uses browser print/PDF.
- Composer currently has Laravel, Sanctum and Brick Math; no dedicated PDF or XLSX package is declared.
- No Crop-Season Settlement report can be built until Phase 10 is reactivated and delivered.

**Recommended Phase 11 delivery sequence:**
1. 11A — Approve report definitions, columns, totals, date-boundary rules, reversal handling, as-of balance semantics and role visibility.
2. 11B — Read-only tenant-scoped report APIs and report centre UI for outstanding, sales, payments and interest.
3. 11C — Hindi/English print layouts and PDF strategy decision; reuse ledger print conventions where appropriate.
4. 11D — CSV and Excel-compatible export with chunking/streaming, deterministic ordering, limits and formula-injection protection.
5. 11E — Financial reconciliation, tenant/role authorization, export parity, no-write verification, full regression and Product Owner browser acceptance.

**Phase 11 approval and safety gates:**
- This section records the original review/proposal before authorization. The Product Owner subsequently authorized Phase 11; see Section 34 and the current Batch 11A status.
- No code, migrations, export packages, endpoints or UI are authorized by the review itself; Phase 11 authorization is recorded in Section 34. Each later batch remains subject to its acceptance/approval gate.
- Do not introduce new ledger entries, payments, interest postings, projection repairs or other financial writes.
- Reuse existing financial source records and policies; do not duplicate accounting calculations.
- Any report metric without an authoritative, documented source or date-boundary definition must be clarified before coding.
- Settlement reporting is excluded while Phase 10 is deferred.


## 34. Phase 11 authorization and Batch 11A start (2026-11-27)

### Product Owner direction

- Product Owner explicitly authorized Phase 11 Reports, Printing and Exports to start.
- Phase 10 Crop-Season Settlement remains deferred to a future release. It is not part of Phase 11 and must not be audited, designed or implemented unless separately reactivated.
- Batch 11A is active on branch `feature/phase-11-batch-11a-report-contracts`, created from `main` commit `29a2c0f5eec868a2a581a493e681098fe7de1df7`.
- The detailed first-pass contract is in `docs/phase-11-batch-11a-report-definitions.md`.

### Read-only source audit completed

- Reviewed routes in `routes/api.php` and `routes/web.php`; existing Shop tenant middleware wraps financial APIs and workspace routes.
- Reviewed `SaleController::index` and `PaymentController::index`: both list only posted records, apply inclusive `from`/`to` filters on their business dates, support Customer/search filters and deterministic date/ID or amount/ID sorting.
- Reviewed `CustomerLedgerController::show`: reads append-only `ledger_entries`, consolidates allocation-level Payment/Reversal entries for customer display, orders by `effective_date → sequence_number → id`, and uses Brick Math for separate principal/interest running balances and opening balances.
- Reviewed `Sale`, `Payment`, `LedgerEntry`, `InterestCalculationRun` and `InterestCalculationItem` models and the ledger/interest migrations. Posted Sales/Payments and completed interest history are protected from ordinary mutation; ledger entries and interest items are append-only.
- Reviewed ADR-0010, ADR-0012, ADR-0015 and ADR-0016 for role access, financial immutability, payment/reversal, interest and customer lifecycle rules.
- Existing Interest workspace is Owner-only. Staff Shop-wide read permission for Sales, Payments and Customer Ledger does not automatically grant access to detailed interest policy/run metadata.

### Batch 11A approved decisions and source verification

The Product Owner approved all three Batch 11A decisions on 2026-11-27:

1. **Customer Outstanding — Option A:** include all customers with financial history by default, including zero and negative balances. Positive-only is an explicit optional filter.
2. **Payment Collection — Option A:** NORMAL receipts less linked NORMAL reversals; SALE_DAY_AUTO is separate and excluded from cash collection. A replacement is counted only after an audit confirms actual receipt; posting/linkage alone is not proof.
3. **Interest Access — Option A:** detailed Interest Calculation and Posted Interest reports are Owner-only. Manager and Staff remain denied; existing Staff ledger visibility is unchanged.

**Source-level findings (read-only):**
- Payment reversal source supports only original NORMAL Payments, writes a separately linked REVERSAL Payment, reversing ledger entries, immutable PaymentRevision and audit event. Optional replacement is a separate NORMAL Payment with `replacement_for_payment_id` and a REPLACEMENT revision.
- Existing source does not persist a dedicated actual-cash-confirmation/evidence field. Replacement-linked amount must remain outside confirmed cash collection until an auditable evidence mechanism is defined.
- SALE_DAY_AUTO is a distinct payment type and is not supported as an original Payment by the current reversal service; it remains separately reported and excluded from cash collection.
- **Interest API authorization gap found:** web Financial Workspace blocks non-Owner users from the Interest section, but both Interest Calculation History API actions use `viewCustomerLedger`; CustomerLedgerPolicy permits Owner, Manager and Staff. UI restrictions do not secure the API. A dedicated Owner-only API authorization check and Owner/Manager/Staff regression tests are mandatory before exposing reports.
- Tenant scopes, immutable ledger/interest models and existing Payment correction/reconciliation tests were inspected. No code, migrations or database records were changed.

**Interest History API security correction committed on the Batch 11A branch:**
- Added dedicated `viewInterestCalculationHistory` authorization requiring an active Owner in the same Shop.
- Both existing Interest History API actions (`index` and `show`) now use that Gate before querying detailed calculation history.
- Added regression coverage for Owner allow, Manager/Staff 403 on both endpoints, and inactive Owner 403 on both endpoints.
- Existing `viewCustomerLedger` Gate and Manager/Staff Customer Ledger access remain unchanged.
- This closes the previously identified existing-history API authorization gap at source level. Pint, targeted test execution and exact-head CI verification are pending.

**Remaining 11A gates:** finalize the auditable actual-collection evidence mechanism for replacement Payments; verify report-specific reconciliation equations against MySQL fixtures (including all/zero/negative Outstanding, NORMAL receipt/reversal pairs, replacement inclusion/exclusion, SALE_DAY_AUTO separation and interest ledger links); approve sample layouts and response schemas. Batch 11A remains IN PROGRESS; Batch 11B has not started. Detailed evidence is in `docs/phase-11-batch-11a-report-definitions.md`.

No production operation, deployment or release is authorized.



---

## 35. Phase 11 Report Centre — final completion and Product Owner acceptance (2026-11-28)

**Status: COMPLETE / ACCEPTED.** The Product Owner confirmed all remaining Phase 11E browser reconciliation and security checks passed. All Phase 11 implementation batches are merged into `main`; local `main` synchronization after PR #80 was confirmed by the Product Owner.

### Delivery record

| Batch | Scope | PR / merge evidence | Acceptance |
|---|---|---|---|
| 11A | Report definitions, read-only data contracts and Owner-only Interest History authorization | PR #76 merged; merge commit `c8a2d67de0860bea7c00fb46d7bda7b9e7534327` | CI passed; approved report contracts and Owner-only Interest access |
| 11B | Financial report APIs and Report Centre UI | PR #77 merged; merge commit `cdcb371c8277c9000af150289a5ded4b130cd6fa` | CI passed; all four report screens, filters, customer selector and pagination accepted |
| 11C | Browser print / Save as PDF | PR #78 merged; merge commit `a2c208652cf178e9e8c171e427b53d97362dd5db` | CI passed; all four report print/PDF outputs accepted |
| 11D | CSV / Excel-compatible export | PR #79 merged; merge commit `45297d6aeec6d25c6c4e58054cb5492adba0f56c` | CI passed; all four CSV exports accepted |
| 11E | CSV formula-injection hardening, security and reconciliation acceptance | PR #80 merged; merge commit `05d8ac8b0a11ba5591de77f4792ba85cbbbfb715` | Exact-head CI passed; formula bypass cases and negative monetary values accepted; all final reconciliation/security checks passed |

### Delivered report capabilities

- Customer Outstanding (ledger-derived as-of balances, including zero and negative balances).
- Sales Register / Sales Summary.
- Payment Register / Collection Summary with NORMAL receipts, reversals, replacements and SALE_DAY_AUTO treatment kept distinct.
- Owner-only Interest Calculation / Posted Interest report.
- Tenant-scoped read-only APIs, filters, deterministic pagination and full-filter summaries.
- Browser-native print / Save as PDF for all four report families, fetching all pages under the active filters.
- CSV / Excel-compatible export for all four report families, including all filtered pages, metadata and summaries.
- CSV formula-injection neutralization for formula markers following leading whitespace/control characters while preserving legitimate negative decimal values.

### Security, reconciliation and acceptance

Product Owner confirmed the following local browser checks passed:
- Outstanding Report matched Customer Ledger for the same customer and as-of date.
- Sales report counts and gross totals reconciled with the Sales Register.
- Payment NORMAL receipts, reversals, net collection and SALE_DAY_AUTO were separately reconciled; unverified replacements were not treated as confirmed cash collection.
- Owner-only Interest report access was enforced; Staff access was denied.
- Tenant and role authorization, date boundaries, pagination and export parity checks passed.
- Report viewing, filtering, printing and exporting did not mutate financial records or customer projections, as confirmed by the Product Owner's read-only acceptance checks.
- All four report print/PDF and CSV exports were browser-tested and accepted.
- CSV formula-injection regression cases passed; legitimate negative decimal amounts were preserved.

### Scope and safety boundaries

- No new financial transaction type, ledger posting, interest posting, projection repair or database schema change was introduced by Phase 11.
- Replacement Payments are excluded from confirmed cash collection unless actual receipt is supported by auditable evidence.
- Phase 10 Crop-Season Settlement remains deferred to a future release and was not implemented or included in Phase 11.
- Phase 12 subscription/billing reports remain out of scope.
- This is functional and browser acceptance only; no production migration, deployment or release is claimed.



## 36. Documentation and dashboard status refresh (2026-12-03)

**Verified repository baseline:** this documentation refresh is based on `main`. The last confirmed `main` state before this documentation-only change was clean and synchronized at PR #116 squash merge `a4def9d4cc0a82bcaaca63f6a72bcdb57e7bb0c2`. PR #116 delivered Dashboard Financial Summary Cards. Its CI passed (workflow run #2487, ID `47113725150`); the Product Owner confirmed local tests. The feature branch was deleted locally/remotely and the repository was confirmed as only `main` / `origin/main`.

**Additional delivered capabilities:**
- Dashboard financial overview cards were delivered by PR #116 and merged to `main`.
- New Sale customer search/select UI correction was merged in commit `edd46b5`; the API returned active customers while the select control remained visually hidden, and the UI behavior was corrected.
- Customer create/edit form was simplified to one visible required customer-name field. Separate Hindi/English name inputs were removed; hidden language default remains Hindi. Automatic transliteration and speech input are not claimed as delivered.
- Madhya Pradesh village master data is committed application data and is imported by a dedicated migration on a fresh database. The current committed master contains 57,513 records; see `docs/11-geographic-master-data.md`.

**Release boundary:** these merges and local/CI checks do not claim production deployment, live SMS delivery, subscription billing, crop-season settlement, Android readiness or production configuration.


## 37. Post-acceptance reporting scope change (2026-12-03)

The Phase 11 Report Centre delivery and acceptance recorded in Section 35 are historical facts. The later merged commit `b92db45` (PR #113, “Remove financial report centre”) removed the standalone Financial Report Centre and its report-only pages/code. Do not present those retired report pages as current functionality. The Sales and Payment Registers remain active: PR #112 added register summaries and filtered print/CSV actions. This change does not reactivate Phase 10 Crop-Season Settlement, and no new accounting or posting rules are implied.


## 38. Inventory Initiative — Existing Project Audit and Product Master Architecture proposal (2026-12-05)

**Workstream status:** Inventory Phase 1 Existing Project Audit COMPLETE. Product Master business rules, shop-specific Unit lifecycle, Barcode normalization, Product/Category/Unit lifecycle and full audit scope have been approved by the Product Owner. Inventory Phase 2 Product Master + Barcode Management is NOT STARTED. Overall architecture remains PROPOSED pending final standard Unit catalogue review and detailed implementation contracts.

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

The proposal defines Product, Product Category, shop-specific Unit and Product Barcode entities; tenant-safe relationships; drawer/API conventions; lifecycle and audit rules; and acceptance tests. Approved rules include optional Product Code; shop-owned standard and custom Units; Owner/Manager can add custom Units and enable/disable standard Units per shop; Staff is view-only; only Owner/Manager manage Products, Categories, Units and Barcodes; inactive Products are excluded from future Sale selection; Minimum Stock Alert is integer-only; one Product Name is stored exactly as entered; Selling Price must be greater than ₹0; Barcode values preserve leading zeroes, punctuation and case after outer whitespace trimming, reject internal whitespace/control characters, and do not auto-convert UPC-A/EAN-13; referenced Product/Category/Unit identities are deactivated rather than hard-deleted. All meaningful Product, Category, Unit and Barcode changes require audit history. The proposal does not authorize migrations or application code.

### Approval gates

Before Inventory Phase 2 implementation:
1. Review and approve the exact standard Unit starter catalogue (names, short codes, localized labels and duplicate handling).
2. Review and approve the detailed migration specification, API contracts, UI behavior and test plan, including how per-shop standard Unit activation/deactivation and custom Unit creation are represented.

All other business decisions listed above have been confirmed by the Product Owner.

**No application code, migration, database record or production data was changed for this Inventory Initiative documentation proposal.** The official roadmap numbering in docs/10-development-roadmap.md is unchanged: its Phase 2 remains the already completed Multi-Tenancy Foundation. Inventory work is tracked separately to avoid changing historical phase references.


## 39. Inventory Phase 2 implementation specification drafted (2026-12-05)

The documentation branch now contains `docs/inventory/02-phase-2-implementation-specification.md`. It translates the approved Product Master decisions into a reviewable implementation plan covering:

- Proposed standard Unit starter catalogue with canonical names, short codes and Hindi labels; synonyms are not separate Unit rows, and unit conversion is explicitly excluded.
- Shop-owned Unit provisioning for existing and newly created shops, idempotent seeding that preserves each shop's enable/disable choices, and custom Unit creation.
- Logical schema and tenant-safe relationships for Units, Categories, Products and Product Barcodes.
- Owner/Manager/Staff authorization matrix, proposed API contracts and drawer-based Hindi UI behavior.
- Audit integration requirements, transaction/concurrency rules, migration rollout, regression tests and explicit non-goals.

**Review status:** The starter Unit list is a proposed baseline, not yet Product Owner-approved. The detailed implementation specification is also awaiting Product Owner approval. In particular, confirm whether the broad Unit catalogue is appropriate for the target shops and approve its canonical codes/labels before implementation.

**Current implementation state:** No application code, migration, database record, stock movement, Sale integration or scanner UI has been created. Inventory Phase 2 remains NOT STARTED. The documentation branch is 9 commits ahead of `main`, with no commits behind; the branch contains only the two Inventory documentation files changed relative to the audited baseline. No PR has been created and no merge is authorized.


## 40. Inventory Phase 2 specification approved with Hindi Unit names (2026-12-05)

Product Owner approval recorded for the Inventory Phase 2 Product Master + Barcode implementation specification, subject to this explicit localization requirement:

- Every standard and custom Unit display name must be in Hindi.
- Stable Unit short codes remain language-neutral (for example, kg, qtl, pcs, pkt).
- The approved standard starter catalogue now stores Hindi names directly; the separate English canonical-name column is removed from the catalogue presentation.
- Synonyms are not separate Unit records (for example, नग/पीस is one Unit named नग); बैग and बोरी remain distinct packaging Units.
- All other documented schema, tenant isolation, role permissions, API, UI, audit, migration rollout and test scope is approved.

**Implementation status:** Specification approved; application implementation is now authorized within the documented Phase 2 scope. No code or database migration has been executed yet. Production migration, destructive database operations and production deployment continue to require separate explicit approval.


---

## 41. Inventory Phase 1 and Phase 2 — completion and documentation closeout (2026-12-07)

**Verified repository baseline:** `main` at `1a18ea7eff765904f0920fb88215a83d5279a037`. The local terminal output supplied by the Product Owner confirmed local `main` is clean and synchronized to this commit. No open PRs were reported by GitHub at verification time.

### Inventory Phase 1 — Existing Project Audit

**Status: COMPLETE.** The read-only audit is recorded in [`docs/inventory/00-phase-1-existing-project-audit.md`](inventory/00-phase-1-existing-project-audit.md). It covers Git/CI, database boundaries, Sales and controlled Sale Revision/API, roles and tenant isolation, Financial Ledger, Payment Allocation, late-fee/interest integration and the separate Inventory architecture.

Key safety findings:
- Current Sale API remains amount-only; there are no Sale product lines or stock allocations.
- Sale Revision is currently description-only; amount and date changes are not permitted under the approved scope.
- Financial posting uses a Customer then CustomerAccount lock order, idempotency and a transactional posting boundary.
- Normal Payments invoke the existing late-fee/interest calculation and FIFO allocation flow. Inventory stock must remain a separate ledger and must not alter financial Payment allocations, customer balances or late-fee history.
- Sale Form and stock deduction integration belongs to Inventory Phase 4, not Phase 2.

### Inventory Phase 2 — Product Master and Barcode Management

**Status: COMPLETE / accepted for the documented delivered scope.** The approved specification and as-built evidence are recorded in [`docs/inventory/02-phase-2-implementation-specification.md`](inventory/02-phase-2-implementation-specification.md). Product, Category, Unit and Barcode implementation is merged on the verified `main` commit.

Verification evidence:
- Exact-head GitHub Actions Laravel CI [run 47781739471](https://github.com/thecoderway/kisan-khata/actions/runs/47781739471) completed successfully.
- The Product Master feature test file contains eight test methods; the full exact-head CI workflow passed.
- Product Owner confirmed the final searchable Category/Unit selectors and Product Master UI behavior.
- Local terminal output confirmed clean/synchronized `main`, no pending migrations, cache clear and Vite build success.
- Product Master creates no Sale, Payment, Payment Allocation, Customer Ledger, stock movement or late-fee/interest posting.

### Inventory Phase 3 gate

Inventory Phase 3 has **NOT STARTED**. Before implementation, prepare and review a Phase 3 design covering Opening Stock, Purchase/Stock In, batch identity and cost, expiry, FEFO eligibility and tie-breaks, stock ledger/reversal semantics, low-stock/expiry alerts, negative-stock prevention, concurrency/locking, tenant-safe schema and tests. No Phase 3 code or migration is authorized by this closeout.

### Repository and release notes

- GitHub reports the latest `main` CI as successful on the exact commit.
- GitHub API reports `main` branch protection disabled (`protected=false`); required status checks are therefore not enforced by branch protection. CI itself is green, but repository protection should be configured separately if required.
- No production deployment or release is claimed. Production database operations and deployment remain subject to separate approval.

**Documentation synchronization:** This closeout updates the Inventory architecture proposal, Phase 2 implementation specification, official Project Status and official Roadmap workstream note. The official roadmap phase numbers are unchanged; Inventory phase numbers remain a separate workstream.


## 42. Inventory Phase 3 and Phase 4 — completion and acceptance (2026-12-10)

**Verified repository baseline:** `main` at `9b9de2549309aca2a22e46ed973d3d34a339defc`. GitHub Actions workflow run [48517677564](https://github.com/thecoderway/kisan-khata/actions/runs/48517677564) completed successfully on this exact commit.

### Inventory Phase 3 — Stock Ledger, Purchase and Batch Management

**Status: COMPLETE / accepted for delivered scope.** The Phase 3 implementation and as-built behavior are recorded in `docs/inventory/03-phase-3-stock-ledger-purchase-batch-design.md`.

Delivered scope includes Opening Stock and Purchase Draft/Post workflows, tenant-scoped Suppliers, Product batches and cost layers, immutable Stock Movements, FEFO eligibility/allocation, expiry and low-stock alerts, reconciliation, GST/ITC inventory valuation, and Inventory workspace workflows. GST/ITC affects Inventory valuation only; it does not create Supplier Payables/Payments or alter Customer balances, Customer Ledger, Payments, FIFO allocations, late fees or interest.

Product Owner previously confirmed the local Purchase workflow, including Draft save/edit/post and the GST/ITC migration path.

### Inventory Phase 4 — Existing Sale Form Integration

**Status: COMPLETE / Product Owner accepted for delivered scope on 2026-12-10.**

Delivered:
- Optional Product selection on the existing Sale form; amount-only Sales remain supported.
- Product quantity and selling-price calculation for the product total, with the discounted final Sale amount remaining editable and capped at the Product total.
- Product line snapshots on Sale posting; historical Sale item facts are retained.
- FEFO stock deduction, expired/inactive product exclusion and all-or-nothing rollback when eligible stock is insufficient.
- Controlled Sale Revision for Product lines, including quantity changes and explicit handling of an intentionally empty Product list.
- Revision stock corrections use new compensating Stock Movements: Stock Return for quantity reductions and additional FEFO Stock Out for quantity increases. Original movements and snapshots are retained.
- Product-only revision does not redefine the existing financial posting, Customer balance, Payment, FIFO allocation, late-fee or interest rules.

### Verification evidence

- Exact-head GitHub Actions CI run [48517677564](https://github.com/thecoderway/kisan-khata/actions/runs/48517677564) on commit `9b9de2549309aca2a22e46ed973d3d34a339defc`: all jobs and steps completed successfully, including PHP formatting, frontend unit tests, frontend production build, MySQL row-lock integration and the remaining Laravel test suite.
- The CI suite at the Phase 4 implementation baseline reported 415 Laravel tests and 2,356 assertions; the latest exact-head CI also passed after the Sale Revision API regression fix and corrected stock-return expectation.
- Product Owner confirmed on 2026-12-10 that manual Phase 4 testing is working correctly, including the previously reported Sale product total/auto-fill and revised Product quantity display issues.
- The Product Owner's latest confirmation is the evidence for browser/manual acceptance. A separate local terminal transcript for build/Pint/full-suite reruns on the exact `9b9de25` head has not been supplied in this closeout; exact-head CI is green.
- No production deployment, production migration or release is claimed.

### Next phase approval gate

**Inventory Phase 5 — Mobile/Laptop Barcode Scanner is NOT STARTED and NOT AUTHORIZED.** Do not create scanner code, UI, camera permissions, scanning dependencies, migrations or implementation branches until the Product Owner gives explicit permission to start Phase 5. Planning discussion alone does not authorize implementation.


---

## 43. Inventory Phase 6 — partial implementation and regression progress (2026-12-11)

**Verified repository baseline:** `main` commit `c74eb01aeb17229156181970c7df9fb09203c2e4`. The Product Owner confirmed the exact-head GitHub Actions CI run [48708783816](https://github.com/thecoderway/kisan-khata/actions/runs/48708783816) is green.

### Delivered scope

- Manual Stock Adjustment backend/API and Inventory workspace UI are present.
- Independent Damage/Expiry Write-off backend/API and Inventory workspace UI are present.
- Supplier Return backend/API and persistence are present. The approved Purchase-only policy is enforced: only batches from a posted Purchase are eligible; Purchase and Return Supplier must match; new returns require an active Supplier; historical Supplier details remain available; no Supplier payable/payment or Financial ledger effects are created.
- Sale Revision regression coverage includes rejection of an empty product-line revision, Manager/Staff denial, rejection after Customer Return, duplicate idempotency retry and cross-Shop Product rejection.
- Sale Revision remains a Product-line/stock correction workflow. No financial Sale amount/date, Payment, allocation, Customer Ledger or late-fee/interest behavior is expanded.

### Remaining Phase 6 work

This entry is superseded by Section 44 below. Supplier Return register/form UI and all three Draft Save controls have since been delivered and Draft Save behavior manually confirmed. Consolidated Inventory + Financial regression review and complete Product Owner acceptance remain pending. Phase 6 is **IN PROGRESS**, not complete.

No production migration, production data mutation, deployment or release is claimed by this status update.


## 44. Inventory Phase 6 — Supplier Return UI and draft-save verification update (2026-12-11)

This update supersedes the earlier Section 43 statement that Supplier Return register/form UI was missing.

**Verified repository baseline:** `main` at `67bf1c30818fbd79ec01af15c32bebcecfe7aaee`. Exact-head GitHub Actions CI run [48731937525](https://github.com/thecoderway/kisan-khata/actions/runs/48731937525) completed successfully. The Product Owner supplied local terminal evidence confirming fast-forward synchronization (`main...origin/main = 0 0`) and successful `docker compose exec frontend npm run build`.

### Current delivered scope

- Manual Stock Adjustment backend/API and Inventory workspace UI, including Draft Save.
- Independent Damage/Expiry Write-off backend/API and Inventory workspace UI, including Draft Save.
- Supplier Return backend/API, persistence, register/form UI and Draft Save. Supplier Return remains restricted to posted Purchase batches whose Supplier matches the return Supplier; inactive Suppliers cannot be newly selected.
- Product Owner manually confirmed all three Draft Save actions work.
- Regression assertions cover the absence of new `financial_transactions`, `ledger_entries` and `customer_accounts` effects for Stock Adjustment, Damage/Expiry Write-off and Supplier Return.

### Remaining work

- Consolidated Inventory + Financial regression review remains pending, including Customer Return, Sale Revision and all Phase 6 stock documents.
- End-to-end Product Owner acceptance of posting, history and reconciliation behavior remains pending; only Draft Save behavior is explicitly confirmed in this update.
- Phase 6 remains **IN PROGRESS**, not complete.

No production migration, production data mutation, deployment or release is claimed.


---

## 45. Inventory Phase 5 — Mobile Camera Barcode Scanner completion (2026-12-17)

**Status: COMPLETE / Product Owner manually accepted.**

**Merged baseline:** GitHub PR [#119](https://github.com/thecoderway/kisan-khata/pull/119) merged into `main` as merge commit `b78ec56caf47044a210bc355a3f03fcdc5e24bd9`. The feature implementation commit was `9829e12e33730e99d6e869ee2ef3ccf973f7b57a`. The Product Owner reported the PR's CI as green before merge.

### Delivered behavior

- Mobile users can open the camera scanner directly from the New Sale form; a successful barcode scan adds the matching product to the active Sale product list.
- Re-scanning a product follows the existing Sale row behavior and increments its quantity rather than creating a duplicate product row.
- The mobile camera uses the rear-facing camera where supported and the browser's native `BarcodeDetector`; when camera access or barcode detection is unavailable, the user can use manual product selection.
- Laptop/Desktop scanner controls are disabled. Manual product search and selection remain available.
- The separate laptop-mobile pairing / QR relay workflow is not part of the approved final behavior.
- Existing Product Master barcode management remains available; this phase adds direct camera scanning to the Sale workflow.

### Product Owner acceptance and verification boundary

- Product Owner manually tested the barcode management screen and confirmed it works.
- Product Owner manually tested direct barcode scanning from New Sale and confirmed the behavior is correct.
- Product Owner explicitly selected mobile-only camera scanning; laptop-mobile pairing was removed from the intended workflow.
- CI was reported green by the Product Owner before PR merge. No separate CI run identifier is recorded in this closeout.
- Local `main` was fast-forwarded to `b78ec56`; terminal output confirmed `git rev-list --left-right --count main...origin/main` returned `0 0`.
- Local Docker/proxy configuration changes in `bootstrap/app.php`, `docker-compose.yml` and `vite.config.js` were restored from `stash@{0}` after synchronization and remain uncommitted local configuration.
- No production deployment, production migration or release is claimed.

**Phase 5 is closed.** Subsequent work may proceed to the separately tracked Mobile-First UX initiative; it is not included in this scanner completion.


---

## 46. Application-wide mobile-first UX and Inventory UX acceptance closeout (2026-12-20)

**Verified repository baseline:** `main` at `fd31327187a54c595e3dc19bfec3b473a8c9ddf4` (PR #160 merged). The Product Owner confirmed local synchronization and production asset verification on 2026-12-20:
- `main` fast-forwarded to `origin/main`; `git rev-list --left-right --count main...origin/main` returned `0 0`.
- Only local branch: `main`.
- `bootstrap/app.php` retains the expected local-only Cloudflare trusted-proxy configuration (`trustProxies`); expected local status is `M bootstrap/app.php`. This local change is not part of the repository documentation or feature commits and must not be committed.
- Vite production build succeeded; `public/hot` is absent and `public/build/manifest.json` exists.
- Laravel `php artisan optimize:clear` succeeded.

### Application-wide mobile-first UX — COMPLETE / Product Owner manually accepted

The Product Owner explicitly confirmed completion of the final mobile-first audit across:
- Customer pages and customer detail/action drawers.
- Sales pages and sale detail, return and revision drawers.
- Deposit/Payment workflows and drawers.
- Customer Ledger and financial reconciliation/audit workflows.
- Late-fee settings/history and financial drawers.
- Staff management, staff activity history and related drawers.
- Shop Profile.
- Inventory Category and Unit management.

The existing Tabler theme was retained. This acceptance is for responsive presentation, usability, labels, touch targets, layout and drawer behavior; it does not authorize or imply changes to financial calculations, inventory posting rules, permissions or other business logic.

### Inventory UX manual testing — COMPLETE / Product Owner confirmed

The Product Owner explicitly confirmed manual testing of:
- Units.
- Categories.
- Product Master.
- Stock Management.
- Inventory Reports.

Inventory Reports also has its separate Phase 7 acceptance record in `docs/inventory/06-phase-7-acceptance-closeout.md`.

### Merged implementation evidence

The following merged PRs provide the implementation trail for the current mobile-first and related UX pass:
- [PR #123](https://github.com/thecoderway/kisan-khata/pull/123) — Sale detail, return and revision drawers.
- [PR #149](https://github.com/thecoderway/kisan-khata/pull/149) — Customer Ledger labels and mobile filters.
- [PR #150](https://github.com/thecoderway/kisan-khata/pull/150) — Remove redundant Customer Ledger refresh button.
- [PR #151](https://github.com/thecoderway/kisan-khata/pull/151) — Ledger reconciliation mobile-first.
- [PR #152](https://github.com/thecoderway/kisan-khata/pull/152) — Financial audit mobile-first.
- [PR #153](https://github.com/thecoderway/kisan-khata/pull/153) — Staff management mobile-first.
- [PR #154](https://github.com/thecoderway/kisan-khata/pull/154) — Staff password visibility toggle fix.
- [PR #155](https://github.com/thecoderway/kisan-khata/pull/155) — Staff activity history mobile-first.
- [PR #156](https://github.com/thecoderway/kisan-khata/pull/156) — Shop Profile mobile-first.
- [PR #157](https://github.com/thecoderway/kisan-khata/pull/157) — Late-fee settings and drawers mobile-first.
- [PR #158](https://github.com/thecoderway/kisan-khata/pull/158) — Remove redundant financial refresh button.
- [PR #159](https://github.com/thecoderway/kisan-khata/pull/159) — Inventory Categories mobile-first.
- [PR #160](https://github.com/thecoderway/kisan-khata/pull/160) — Inventory Units mobile-first.

Additional customer, sales, payment, financial and inventory presentation work merged before this closeout remains part of the application baseline; this list identifies the recent evidence trail and is not an exhaustive list of every historical UX commit.

### Acceptance boundary and remaining work

- The Product Owner's manual confirmations are recorded as acceptance evidence; this document does not claim an independent third-party usability study or automated visual-regression coverage.
- Inventory Phase 6 business-workflow acceptance and Phase 8 regression acceptance were subsequently confirmed complete on 2026-12-29; see Section 48. This does not imply production release readiness.
- Official Phase 10 Crop-Season Settlement remains deferred. Official Phases 13–15 and production readiness remain future work.
- No production deployment, production migration, production data mutation or commercial release is claimed.

**Detailed acceptance matrix:** `docs/ui/08-mobile-first-acceptance-closeout.md`.


## 47. Security audit update — 2026-12-29

**Status: PARTIAL / NOT A RELEASE SIGN-OFF.** A source review, runtime checks and limited authenticated checks on disposable development data were recorded in [`docs/security-audit-2026-12-29.md`](security-audit-2026-12-29.md). No product, security, tenancy, financial, or agent instruction was changed.

- The user-confirmed disposable development tunnel was used to register and verify two test shops and create a Manager account. Cross-shop customer detail reads returned 404 in both directions; Manager requests to `/financial/reconciliation`, `/financial/audit`, and `/users/create` returned 403. These results cover only the tested web routes and do not establish complete tenant or role enforcement.
- An inert markup string in a test customer name was displayed escaped; that probe customer was soft-deleted through the normal UI. Two test shops/accounts, one customer in each, the Manager account, and one unpaid ₹100 test Sale in Shop A remain in development data. No payment was posted and no Staff account was created.
- Syntax parsing reported zero failures across 292 PHP files using PHP 8.2.12. PHP 8.4.10 is also installed and boots Laravel 13.43.0, but test-runner subprocesses cannot use this WSL UNC workspace from Windows. Node 22.15.0 meets Vite 8.3.8's engine requirement, but the Node test runner also cannot resolve the UNC workspace. Docker access was denied.
- DB-backed Laravel tests remain unrun: they use `RefreshDatabase`/`DatabaseMigrations` and require explicit approval to reset the dedicated `kisan_khata_test` database, plus reachable MySQL 8.4 test infrastructure.
- At the time of this audit snapshot, trusted-proxy review, app-wide response-header policy and production controls were open. Subsequent PR #240 completed the Alpine CSP migration and the Product Owner accepted browser smoke testing; see Section 48. Production environment controls remain part of F-02. The original report's other scope limitations remain historical audit limitations, not automatically active items in the five-step execution queue.
- Existing feature status is unchanged by the security review: no production release is claimed. Inventory Phase 6 and Phase 8 acceptance were subsequently closed by the Product Owner as recorded in Section 48.

See the audit report for evidence, priorities, limitations and recommended closeout order. This status update does not replace any approved baseline or accepted ADR.


## 48. Current project and Inventory acceptance reconciliation — 2026-12-29

**Verified Git baseline:** `main` at `1ef6050105c02d01ae80b6493bc370502564fc84` (PR #240 merge commit). PR #240 CI passed, the local production Vite build succeeded with `public/hot` absent and the manifest present, and the Product Owner manually smoke-tested the browser workflows and confirmed they work. This is merge/build/manual-smoke evidence; it is not a production deployment or release sign-off.

### Inventory acceptance reconciliation

- **Phase 1 — Existing Project Audit:** COMPLETE.
- **Phase 2 — Product Master, Category, Unit and Barcode management:** COMPLETE / accepted.
- **Phase 3 — Stock Ledger, Purchase and Batch management:** COMPLETE / accepted.
- **Phase 4 — Existing Sale Form integration:** COMPLETE / accepted.
- **Phase 5 — Mobile camera Barcode Scanner:** COMPLETE / manually accepted; direct mobile camera scanning is the supported flow. Laptop/mobile QR relay is not part of the delivered design.
- **Phase 6 — Returns, Adjustments and Old Sale Revision:** COMPLETE / Product Owner confirmed the complete posting/history workflows and consolidated Inventory–Financial regression acceptance on 2026-12-29. Scope includes Stock Adjustment, Damage/Expiry Write-off, Supplier Return, Customer Return and Sale Revision interactions. Supplier Return remains Purchase-batch-only and stock-only; no supplier payable or Financial ledger posting is introduced. Detailed approved rules remain in `docs/inventory/04-phase-6-implementation-specification.md`.
- **Phase 7 — Inventory Reports:** COMPLETE / ACCEPTED / CLOSED; see `docs/inventory/06-phase-7-acceptance-closeout.md`.
- **Phase 8 — Regression Testing and Final Release workstream:** regression/acceptance gaps are Product Owner-confirmed complete on 2026-12-29. This closes the Inventory regression workstream only; it does not declare the whole application production-ready or released.

The above Phase 6 and Phase 8 status reflects Product Owner acceptance communicated on 2026-12-29. It does not claim a third-party audit, independent browser automation, or a new test run beyond the linked exact-head CI evidence. Earlier dated sections that say Phase 6 or Phase 8 is pending are historical snapshots and are superseded by this reconciliation.

### Current release boundary

- Core shop workflows, financial modules, Inventory Phases 1–8, subscription and mobile-first UX are implemented/accepted for their documented scopes.
- The current release-readiness queue is the five-step sequence in Section 49: F-05 → F-06 → F-02 → Production Deployment → Email SMTP Configuration.
- F-03 security headers/Alpine CSP migration is complete through PR #240; CI passed and Product Owner browser smoke acceptance is recorded. Do not list F-03 as pending.
- Inventory master lookup pagination remains a separate code finding from the security/deployment sequence; it is not closed by Phase 8 acceptance.
- Voice Assistant, API finalization and Android remain separately tracked roadmap work, not part of the five-step sequence selected for the current release-readiness work.
- No production deployment, production data mutation or commercial release is claimed.


## 49. Product Owner current scope and ordered remaining-work baseline — 2026-12-29

This section is the authoritative current execution queue. The Product Owner explicitly selected the order below. It supersedes older dated status/roadmap notes wherever they show a different sequence or list completed work as pending.

### Ordered remaining work

1. [ ] **F-05 — Per-device Token Revocation**
   - Add device identification metadata to newly issued Sanctum tokens.
   - Provide a safe authenticated list of the current user's active devices/tokens.
   - Support revoking one selected device and revoking all other devices.
   - Enforce token ownership and authorization; never expose raw bearer tokens.
   - Add tests for ownership, single-device revocation, revoke-other-devices and unauthorized access.

2. [ ] **F-06 — Audit Log Tamper Resistance**
   - Audit important audit-event write coverage.
   - Add a tamper-evident hash-chain with a defined ordering/concurrency strategy.
   - Add a command or equivalent verification mechanism for the chain.
   - Detect and report integrity mismatches.
   - Add automated tests for mutation, deletion and hash mismatch.
   - Apply runtime database least-privilege permissions during production configuration. Hash-chain detection does not claim protection against a privileged database administrator who can rewrite the entire chain without an independently protected checkpoint.

3. [ ] **F-02 — Production Environment Security**
   - Finalize production .env values and protect APP_KEY and all secrets; keep APP_DEBUG=false.
   - Confirm HTTPS termination and the real proxy topology; trust only known proxies and required forwarded headers. The local-only bootstrap/app.php proxy configuration must remain uncommitted.
   - Configure secure session cookies and production database credentials/network restrictions.
   - Set filesystem permissions, safe logging/error handling and monitoring.
   - Configure encrypted backups and complete a restore test.
   - Finalize safe deployment and recovery procedures.

4. [ ] **Production Deployment**
   - Deploy only after F-05, F-06 and F-02 are implemented/reviewed and the release gate is approved.
   - Run controlled migrations, production asset build and cache/config setup.
   - Verify HTTPS, authentication, subscription access, critical shop workflows, logging/monitoring and backup/restore.
   - No production deployment or production data mutation is implied by this plan; deployment requires explicit Product Owner approval.

5. [ ] **Email SMTP Configuration — post-deployment**
   - Configure the production SMTP provider and sender identity after the application is deployed.
   - Verify password-reset email delivery and registration/email-verification delivery end to end.
   - This is a post-deployment environment configuration task, not a pre-deployment feature-development task.

### Completed / not pending in this queue

- **F-03 — Shop App security headers and Alpine CSP migration:** complete through PR #240, merged at 1ef6050105c02d01ae80b6493bc370502564fc84; CI passed and the Product Owner confirmed manual browser smoke tests. Do not list F-03 as pending.
- CI dependency/security scanning through PR #226 is implemented for its documented scope.
- UPI configuration and end-to-end manual subscription payment workflow testing are confirmed working.
- Inventory Phases 1–8 and application-wide mobile-first UX acceptance remain complete as recorded above.

### Scope boundaries

- The five items above are the Product Owner's current ordered release-readiness queue.
- Voice Assistant integration, Phase 13 API finalization/Android readiness and Phase 15 native Android remain separately tracked roadmap work; they are not inserted into this five-step sequence.
- Live SMS provider integration / OTP message delivery, automatic translation provider integration, Phase 10 Crop-Season Settlement and the deferred customer financial “छूट / बकाया माफ” feature remain outside current product scope unless explicitly reopened.
- Email SMTP is deliberately placed after Production Deployment.
- No production deployment or release is claimed by this documentation update.


## 50. F-06 production-only acceptance boundary and next work — 2027-01-01

- F-05 per-device session revocation is complete: PR #245 merged and Product Owner browser testing confirmed current-device protection, single-device revocation, revoke-other-devices and session ownership boundaries.
- F-06 application-side implementation is prepared in draft PR #247 (branch security/f06-hmac-audit-chain), latest reviewed head bebf27930c175f52baac0dfc82fb8631055d411f. The latest reported CI run was green (all six checks successful). PR remains draft/open; final review and explicit approval are required before merge.
- Do not keep F-06 code work blocked by tasks that require a production server. Move those tasks into the production acceptance checklist and keep them clearly pending.

### Pending only because production does not yet exist

1. Production HMAC secret generation, secret-manager storage, historical key retention and rotation/recovery test.
2. Separate production MySQL runtime/migration users; effective-grant inspection and real privilege tests proving audit UPDATE/DELETE/TRUNCATE/DDL are denied while required application writes and chain append/head update still work.
3. Persistent external proof storage outside the database and preferably outside the database host/security boundary, including access, retention, backup and restore validation.
4. Production scheduler/queue-worker setup and monitoring/alerting for chain verification and timestamp-proof failures.
5. Approved production backup + controlled writer pause + maintenance-mode legacy chain initialization/backfill + post-initialization verification.
6. Real external checkpoint submission, calendar aggregation, Bitcoin-node verification and independent proof verification from a separate environment.
7. Combined production database and proof-artifact restore exercise, with evidence recorded before release approval.

These items are marked **PENDING — PRODUCTION DEPLOYMENT**. No production secrets, grants, backfill, checkpoint, Bitcoin verification, restore test or deployment have been executed. Exact steps and safety conditions are in docs/security/F06-AUDIT-LOG-TAMPER-RESISTANCE.md.

### Next execution order

1. Complete final source review of PR #247 and address any code-level findings; do not merge without explicit approval.
2. Proceed to **F-02 Production Environment Security** while preserving the local-only uncommitted bootstrap/app.php Cloudflare proxy configuration.
3. After F-02 review, perform production deployment only with explicit Product Owner approval; complete the production-only F-06 checklist as part of the controlled deployment/release gate.
4. Configure and verify Email SMTP after deployment, as already ordered.


## 51. F-02 Production Environment Security — source preparation — 2027-01-01

**Status: IN PROGRESS — documentation/source review only; production acceptance remains pending.**

- Added `docs/security/F02-PRODUCTION-ENVIRONMENT-SECURITY.md` on branch `security/f02-production-environment-hardening` (initial commit `06157a55893a428a44296015143f31b131d7b598`). It defines production environment values, HTTPS/proxy trust, database identity/network boundaries, filesystem/process/logging controls, encrypted backups, restore requirements, deployment/rollback preparation and production-only acceptance.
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


## F-02 source hardening update — 2027-01-01

- Identified that standard logging channels in `config/logging.php` defaulted to `debug` even when `APP_ENV=production` and `LOG_LEVEL` was unset.
- Added an environment-aware default: `warning` in production and `debug` outside production. Explicit `LOG_LEVEL` overrides remain authoritative; Slack retains its existing `critical` fallback.
- Added focused configuration regression coverage for production, local and testing defaults and explicit overrides.
- This is source-level preparation only. Production must still explicitly set and verify its approved log level, protected log collection, retention and access controls.


## 53. F-02 Production Environment Security — database username defaults — 2027-01-01

**Status: IMPLEMENTED ON DEVELOPMENT BRANCH; review/CI/merge pending; production acceptance remains pending.**

- Updated the four standard SQL connection defaults (`mysql`, `mariadb`, `pgsql`, `sqlsrv`) so a missing `DB_USERNAME` does not fall back to `root` in production.
- Missing `APP_ENV` is treated as production for this default. Local/non-production retains the existing `root` fallback; explicit usernames remain unchanged.
- Added focused regression coverage: 4 tests / 16 assertions passed. Pint and `git diff --check` passed.
- The change is on branch `security/f02-db-defaults`; it is not yet merged.
- No local `.env`, Docker database, database contents, production credentials, grants or infrastructure were changed.
- Production DB identities/grants, TLS/network restrictions, secret storage, backups and restore verification remain pending.
