# Phase 12D — Manual UPI Payment Submission and Super Admin Approval

## Scope

- Shop owners submit a plan, billing interval, UTR/transaction reference, and payment screenshot.
- A submission remains pending until a Super Admin verifies the received funds and approves it.
- Rejection requires a reason and never activates or renews a subscription.
- Subscription payments are separate from customer payments and customer ledgers.
- Payment screenshots are stored on a private disk and are never exposed through a public URL.
- The submitted amount and currency are immutable payment snapshots; later plan-price edits must not change an existing submission.
- UTR values are unique across subscription payment submissions.
- Approval and subscription activation/renewal must execute atomically and be concurrency-safe.
- Admin review actions must be recorded using the platform admin audit facility.

## Data foundation

The subscription_payments table stores shop and plan references, billing interval, amount snapshot, currency, UTR, private screenshot path, review status, submission timestamp, reviewer identifier, review timestamp, and rejection reason.

Shop and plan foreign keys use restrictive deletion so payment history cannot be silently removed with its parent records.

## Security and validation requirements

- Only the authenticated shop owner may submit or view payment records for their current shop.
- The server calculates the amount from the selected active plan and billing interval; client-supplied amounts are never trusted.
- Only authenticated Platform Owners in the dedicated admin guard may review payments.
- UTR is trimmed and normalized before uniqueness validation.
- Screenshot upload must validate allowed image MIME types and a strict size limit; store it on a non-public disk.
- Pending records cannot be edited by the shop after submission.
- Approved or rejected records cannot be reviewed a second time.
- Reject requires a non-empty reason.
- Never activate a subscription merely because a payment was submitted or a screenshot was uploaded.

## Delivery sequence

1. Payment table and Eloquent model.
2. Owner submission flow and payment history.
3. Super Admin pending queue and secure screenshot review.
4. Transactional approval/rejection services with audit events.
5. Feature tests for tenant isolation, role restrictions, validation, duplicate UTR, private files, approval idempotency, and subscription renewal behavior.

## Explicitly out of scope

- Payment gateway integration.
- Automatic bank/UPI verification.
- Hard-coded UPI ID or QR details. These must be configurable through a later platform payment-settings capability.
- Subscription expiry and grace-period enforcement (Phase 12E).
