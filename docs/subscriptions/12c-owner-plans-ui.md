# Phase 12C — Owner Subscription Plans UI

## Scope
- Owner-only subscription overview and active plan catalogue.
- Current subscription is resolved through the authenticated user's CurrentShop context and the Shop subscriptions relationship.
- Monthly/annual selector and plan selection are GET-only presentation state.
- Prices, descriptions, limits and features are read from the active plan catalogue; unset prices are shown as not configured.
- No payment, UPI, UTR, screenshot, approval, activation, renewal, expiry enforcement or subscription mutation.

## Authorization and isolation
- Route remains inside auth, verified, password.changed and tenant middleware.
- Controller explicitly requires ROLE_OWNER.
- Subscription is queried through the current Shop relationship, never by user ID or request-supplied shop ID.
- Inactive plans are excluded server-side.

## Acceptance coverage
- Owner can view current subscription and active plans.
- Monthly/annual display selection does not mutate subscription records.
- Inactive plans are not exposed or selectable.
- Manager and Staff receive 403; guests are redirected to login.
- Subscription records from another shop are not visible.

## Manual browser checks
1. Sign in as Owner and open “सब्सक्रिप्शन और प्लान”.
2. Verify current plan/status/dates and active plan cards.
3. Switch monthly/annual; verify configured price or “कीमत तय नहीं”.
4. Select another plan; verify the notice says this is only a selection.
5. Verify no UPI/payment action is present and no subscription record changes.
6. Sign in as Manager and Staff; verify navigation is hidden and direct URL is forbidden.
