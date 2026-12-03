# Kisan Khata — Project Guide

Kisan Khata is an actively developed Laravel-based, cloud-oriented, multi-tenant SaaS application for Indian merchants who sell goods to farmers on credit and collect payments later. This repository contains the application, tests, database migrations, reference data and project documentation; it is not a starter kit.

## Product vision

Provide small-town merchants—especially agricultural input, seed, fertilizer, pesticide, cloth and electronics retailers—with a simple Hindi/English digital customer ledger for credit sales, collections, outstanding balances and late-fee history.

## Current technology baseline

- Backend: Laravel / PHP (see `composer.json` and Docker configuration for exact versions).
- Database: MySQL 8.4 in the current development/CI environment.
- UI: Laravel Blade, Tabler, Alpine.js and Vite.
- Architecture: Modular Monolith; shared-database multi-tenancy.
- Delivery: web-first; versioned APIs exist, but Android readiness is not complete.
- Languages: Hindi and English UI/data support, subject to the approved customer-data model.

## Documentation authority and reading order

Before changing code, read the relevant approved documents and decisions:

1. `docs/01-product-requirements.md`
2. `docs/02-business-rules.md`
3. `docs/03-accounting-engine.md`
4. `docs/04-database-architecture.md`
5. `docs/05-multi-tenancy.md`
6. `docs/06-security.md`
7. `docs/07-ui-ux-guidelines.md`
8. `docs/08-api-architecture.md`
9. `docs/09-testing-strategy.md`
10. `docs/10-development-roadmap.md`
11. `docs/11-geographic-master-data.md`
12. `docs/PROJECT-STATUS.md`
13. Relevant accepted ADRs under `docs/decisions/`.
14. `CLAUDE.md` and applicable `.claude/` instructions.

**Authority rule:** accepted ADRs govern the decisions they cover; ADR-0012 controls approved financial rules where older documents conflict. The roadmap defines phase numbering. `PROJECT-STATUS.md` records observed delivery and acceptance, not new product requirements.

## Financial and data-integrity principles

1. Never use PHP floating-point arithmetic for authoritative money calculations.
2. Use appropriate MySQL DECIMAL storage and decimal-safe calculations.
3. Keep sale principal and late-fee amounts distinguishable.
4. Do not silently edit or delete posted financial transactions; use approved correction/reversal workflows.
5. Preserve payment allocation history and consolidated customer-facing payment presentation.
6. Follow ADR-0012 and the accounting documents; do not invent rates, grace periods, rounding, settlement dates or allocation rules.
7. Keep every financial operation transactional, idempotent, concurrency-safe and auditable.
8. Enforce shop tenant boundaries and server-side role authorization.

## Current project status (2026-12-03)

- Phases 5–9 and 11 are accepted for their delivered scopes.
- Dashboard financial summary cards were merged through PR #116.
- Customer search/select UI correction is merged (`edd46b5`).
- The standalone Financial Report Centre was later retired; Sales and Payment Registers retain their own summaries and print/CSV actions.
- Phase 10 Crop-Season Settlement remains deferred.
- Subscription system, API finalization/Android readiness, production readiness and Android application remain future work.
- No production deployment, live SMS delivery or production configuration is claimed.

For detailed evidence, limitations and next-phase direction, read `docs/PROJECT-STATUS.md` and `docs/10-development-roadmap.md`.

## Development workflow

1. Confirm current Git branch, working tree, `main` synchronization and open PR/CI state.
2. Inspect existing implementation before proposing changes.
3. Read relevant requirements, roadmap sections and ADRs.
4. Identify affected modules, database objects, authorization and tenant boundaries.
5. Present a focused implementation plan and obtain approval where required.
6. Implement only approved scope and add regression tests.
7. Run relevant tests, Pint and frontend build as applicable; report actual output.
8. Update technical documentation and project status in the same delivery.
9. Create a reviewable PR. Do not merge until the Product Owner explicitly approves.
10. After merge, synchronize local `main`, remove temporary branches and verify a clean main-only state.

Never run destructive database operations, change financial policy, or claim production readiness without explicit approval and evidence.
