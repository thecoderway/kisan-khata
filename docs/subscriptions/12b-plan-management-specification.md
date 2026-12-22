# Phase 12B — Super Admin Plan Management

**Status:** Specification prepared; implementation pending.

## Goal

Allow authenticated Platform Owner (Super Admin) accounts to create, view, edit, order, and activate/deactivate subscription plans. This phase manages the plan catalogue only; it does not assign paid plans to shops or collect payments.

## Existing architecture to preserve

- Plans are stored in `subscription_plans`; subscriptions reference plans through `subscription_plan_id`.
- Subscription ownership remains at Shop level.
- Admin authentication uses the dedicated `admin` guard, Platform Owner role, email OTP, and `EnsurePlatformAdminSession`.
- Admin routes remain inside the existing `/admin` route group and `PlatformAdminSecurityHeaders` middleware.
- Admin UI uses its own Blade views and CSS/JS assets; do not reuse main-app Blade components. Match the existing Tabler-inspired admin visual system.
- Record plan-management actions through `PlatformAdminAudit`.
- Do not reuse the customer accounting `payments` table.

## Scope

### Plan catalogue

- List plans with name, slug, monthly price, annual price, trial duration, active state, display order, and subscription usage count.
- Search/filter by name/slug and active state.
- Create and edit plans.
- Change display order.
- Activate/deactivate plans.
- Show validation errors in Hindi and preserve entered values.

### Editable fields

| Field | Rules |
|---|---|
| Name | Required, bounded string |
| Slug | Required, unique, lowercase stable identifier |
| Description | Optional |
| Monthly price | Nullable, non-negative decimal with two fractional digits |
| Annual price | Nullable, non-negative decimal with two fractional digits |
| Trial duration | Nullable positive integer; meaningful for the Free Trial plan |
| Limits | Nullable JSON object of named limit keys and scalar values |
| Features | Nullable JSON object of named feature keys and scalar values |
| Active | Boolean |
| Sort order | Non-negative integer |

No Basic, Standard, or Premium prices, limits, or feature entitlements are to be invented. Blank price/entitlement values remain unset until explicitly configured.

## Business and data safeguards

1. Do not hard-delete a plan referenced by any subscription. Use deactivation instead.
2. Prevent deactivation of the `free-trial` plan while registration depends on an active Free Trial plan.
3. Keep the `free-trial` slug stable; do not permit changing it through the edit form.
4. Do not allow negative prices, malformed JSON, arrays/scalars at the root of limits/features, or non-scalar values within those maps.
5. Do not silently overwrite existing subscriptions when a plan is edited. Existing subscriptions continue to reference the same plan record; plan edits affect the catalogue definition only.
6. Do not add shop assignment, renewal, payment submission, approval, expiry transitions, or write enforcement in this phase.
7. Protect every route server-side with the existing admin guard, Platform Owner middleware, and secure admin session middleware.
8. Write audit events for create, update, activate, and deactivate, recording the plan ID and changed field names; do not log secrets or unnecessary payload data.

## Acceptance criteria

- Only a verified, active Platform Owner with a valid admin session can access plan routes.
- Unauthenticated users are redirected to admin login; non-Platform-Owner users are denied.
- Admin can list, create, view/edit, reorder, activate, and deactivate plans.
- Duplicate slugs and invalid prices/limits/features are rejected with field-level errors.
- A referenced plan cannot be deleted; the UI offers deactivation instead.
- The active Free Trial plan cannot be disabled while it is required by registration.
- Plan subscription usage count is accurate and does not cause N+1 queries.
- All mutations are audited.
- Existing shop listing and admin login/OTP flows continue to work.
- Feature tests cover authorization, CRUD, validation, activation/deactivation safeguards, audit events, and existing-subscription reference integrity.
- Pint and the complete CI suite pass.

## Explicitly out of scope

Shop-facing subscription screens, plan checkout, manual UPI instructions, UTR submission, screenshot storage, Super Admin payment verification, renewals, expiry/grace processing, read-only enforcement, exports-after-expiry, and payment gateway integration.
