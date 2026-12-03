# Kisan Khata — Repository Manifest

**Manifest version:** 2.0  
**Last reviewed:** 2026-12-03  
**Purpose:** Describe the active Kisan Khata application repository and its primary documentation/configuration entry points. This is not a starter-kit inventory or a fixed file-count contract.

## 1. Repository overview

Kisan Khata is an actively developed Laravel modular-monolith application for multi-tenant merchant credit accounting. The repository contains application code, database migrations and committed reference data, automated tests, frontend assets, development/container configuration, product documentation, accepted Architecture Decision Records (ADRs), and AI-assisted development guidance.

## 2. Primary repository areas

| Path | Responsibility |
|---|---|
| `app/` | Laravel application, modules, domain services, policies and controllers |
| `database/` | Migrations, seeders, factories and committed reference data |
| `database/data/mp_villages_master.csv` | Committed Madhya Pradesh village master source used by the migration |
| `resources/` | Blade views, frontend JavaScript and CSS |
| `routes/` | Web and API route definitions |
| `tests/` | Automated unit, feature and integration regression coverage |
| `docs/01-product-requirements.md`–`docs/11-geographic-master-data.md` | Product, business, technical and geographic-data documentation |
| `docs/PROJECT-STATUS.md` | Evidence-based delivery status, acceptance and deferred work |
| `docs/decisions/` | Accepted/proposed architecture and product decision records |
| `CLAUDE.md` and `.claude/` | AI-assisted development instructions, rules, agents and skills |
| `docker-compose.yml` | Local containerized development environment, when present in the checked-out revision |

This is a responsibility map, not an exhaustive inventory. The repository itself is authoritative for exact paths and current contents.

## 3. Architecture decisions

The ADR index in `docs/decisions/README.md` is authoritative for the current decision set and statuses. At the 2026-12-03 review it lists ADR-0001 through ADR-0016, including:

- Modular Monolith and shared-database multi-tenancy.
- Web-first, API-ready architecture.
- Financial transaction correction/audit and approved financial rules (ADR-0012).
- Asynchronous action-drawer submission (ADR-0013) and application-wide right-side drawer standard (ADR-0014).
- Staff shop-wide financial read access (ADR-0015).
- Customer lifecycle financial visibility (ADR-0016).

Do not treat an ADR as accepted unless its own status is ACCEPTED. ADR-0012 controls the financial rules it explicitly approves; it does not automatically approve deferred crop-season settlement or production configuration.

## 4. Financial and tenant-safety invariants

- No PHP floats for authoritative money calculations; use decimal-safe arithmetic and DECIMAL columns.
- Posted financial events are not silently deleted or overwritten; corrections follow approved revision/reversal workflows.
- Payment allocation and ledger history remain auditable and reconcilable.
- Financial posting must be transactional, idempotent and concurrency-safe.
- Current shop context comes from authenticated membership, never a client-supplied tenant identifier.
- Tenant isolation and role authorization are enforced server-side and tested at resource/workflow level.
- Customer-facing terminology uses “लेट फीस” consistently; do not relabel it as interest/byaj in the UI.

## 5. Current delivery snapshot

As of 2026-12-03, the project status record identifies Phases 5–9 and 11 as accepted for their delivered scopes. Dashboard financial summary cards were merged in PR #116. Customer search/select UI correction is merged in `edd46b5`. Phase 10 Crop-Season Settlement remains deferred. Phases 12–15 remain future work. No production release or production deployment is claimed.

For exact phase evidence, merged PRs, test/CI evidence and limitations, use `docs/PROJECT-STATUS.md`; do not duplicate an independently maintained file count here.

## 6. Development verification

The local project uses Docker for PHP/Laravel commands. Typical checks (run only when relevant to the change):

```bash
docker compose exec app php artisan test
docker compose exec app ./vendor/bin/pint --test
docker compose exec frontend npm run build
```

Use the repository CI workflow as the merge verification source. A green CI run does not itself authorize a merge; explicit Product Owner approval is required.

## 7. Maintenance rules

- Update this manifest only when repository structure or major architectural entry points change.
- Update the relevant technical document and `docs/PROJECT-STATUS.md` whenever implemented behavior or verified acceptance changes.
- Keep roadmap phase numbering in one place (`docs/10-development-roadmap.md`).
- Keep ADR statuses in the individual ADRs and their index.
- Never claim that an item is tested, accepted, production-configured or released without corresponding evidence.
