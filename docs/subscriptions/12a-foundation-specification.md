# Phase 12A — Subscription Foundation

**Status:** Implementation proposed in PR; merge and local acceptance pending.

## Approved decisions

- Subscription belongs to a Shop, not an individual User.
- A new Shop receives a Free Trial subscription during registration.
- Trial duration defaults to three calendar months and is configurable through `SUBSCRIPTION_TRIAL_DURATION_MONTHS`.
- The default post-expiry grace period is three days and is configurable through `SUBSCRIPTION_GRACE_PERIOD_DAYS`.
- No payment gateway, UPI submission, paid plan prices, plan entitlements, expiry enforcement, or read-only enforcement is included in this phase.
- Existing customer-facing `payments` remain unrelated to SaaS subscription payments.

## Delivered foundation in this phase

- `subscription_plans`: plan catalog with optional monthly/annual prices, trial duration, feature/limit JSON, active flag and display order.
- `subscriptions`: shop-linked subscription lifecycle record with billing interval, status, start/end, trial end and grace end timestamps.
- `SubscriptionPlan` and `Subscription` Eloquent models.
- `Shop::subscriptions()` relationship.
- `StartShopTrial` application service. It locks the Shop row, avoids creating a second initial subscription, uses the active `free-trial` plan and derives trial duration from the plan override or application config.
- Registration invokes trial creation in the same database transaction as Shop and Owner creation.
- Migration seeds only the Free Trial catalog entry. Paid plan prices and entitlements remain unset.
- Focused tests cover calendar-month duration, grace-period calculation and duplicate-call idempotency.

## Data and lifecycle safeguards

- Shop status remains independent from subscription status.
- The trial service runs inside a database transaction and locks the Shop row before checking for an existing subscription.
- A missing or inactive Free Trial plan prevents registration from silently creating a Shop without its expected subscription; the transaction rolls back.
- No existing financial `payments` table is reused.
- No subscription payment can activate a plan in this phase.

## Acceptance criteria

1. Fresh migrations create the two subscription tables and the Free Trial catalog entry.
2. New shop registration creates exactly one Owner, Shop and Trial subscription atomically.
3. Trial starts at registration, not email verification.
4. Default trial ends three calendar months after its start in the Shop timezone; grace ends three days later.
5. Config overrides are honored; plan-level trial duration overrides the global default.
6. Repeated service invocation does not create another initial subscription.
7. Different shops receive isolated subscription records.
8. Existing registration, tenancy, inventory provisioning and interest-policy initialization tests remain green.
9. Pint and the full Laravel CI suite pass.

## Not in scope

Super Admin plan CRUD, shop-facing plan comparison, manual UPI instructions and payment submission, private payment screenshot storage, UTR uniqueness/verification, admin approval/rejection, renewal, subscription expiry transitions, write blocking, exports, and payment gateway adapters are subsequent phases.
