# Security Audit and Penetration Review — 2026-12-29

**Status: PARTIAL / NOT A RELEASE SIGN-OFF**
**Target:** Kisan Khata repository and the user-provided Cloudflare tunnel
**Approach:** Read-only source review, runtime/version checks, existing-test inventory, PHP syntax parsing, and limited authenticated checks against the user-confirmed disposable development tunnel.
**Rules:** No product, security, tenancy, financial, or agent instruction was changed by this review.

## Executive assessment

The code contains meaningful security controls: server-side tenant middleware, role policies, protected API groups, login and OTP throttles, short-lived OTP challenges, expiring Sanctum tokens, private storage for payment screenshots, and test coverage for tenancy, authorization, platform administration, OTP, and financial concurrency.

This review did **not** establish production security. Authenticated checks confirmed two tested cross-shop reads were denied and three Manager-only forbidden pages returned 403. They do not cover all roles, APIs, write paths, files, exports, or financial workflows. Production configuration was not inspected, and the Laravel test suite could not boot in the available PHP runtime. This is not a complete line-by-line audit of every application file and is not a penetration-test certification.

## Scope and evidence

### Repository checks

- Reviewed authentication and OTP controller/service flows, tenant-resolution middleware, sample financial policies, route middleware boundaries, platform-admin security middleware, private payment-file handling, and customer request authorization/validation.
- Inventoried **292 PHP files** across `app/`, `routes/`, `bootstrap/`, `config/`, and `database/migrations/`; PHP's syntax checker reported **0 parse failures**. The checker was PHP 8.2.12, below the required runtime, so this is syntax evidence only.
- Inventoried **85 test files**. Existing coverage includes tenant middleware/model isolation, mobile OTP, platform administration, financial authorization, posting concurrency, and subscription authorization.
- Default PATH versions are PHP 8.2.12 and Node 16.15.0, but this machine also has PHP 8.4.10 and Node 22.15.0. PHP 8.4 booted Laravel 13.43.0 when invoked directly and changing into the UNC workspace from PHP.
- PHPUnit execution was attempted with PHP 8.4. The Artisan test command could not launch PHPUnit because Windows child-process working-directory handling fell back from the UNC workspace to `C:\Windows`; a direct Windows test-runner invocation was also denied. No PHP test result is available. Database-backed tests were not run because they use `RefreshDatabase`/`DatabaseMigrations`, and explicit approval to reset the dedicated test database is still required.
- Node 22 satisfies Vite 8.3.8's declared engine, but its test runner could not resolve the WSL UNC workspace paths. No frontend test/build result is available. A Docker status check also returned `Access is denied`, so the MySQL test service could not be inspected.
- WSL execution itself was denied by the host. Windows shell tools can read the workspace but cannot use it as a normal process working directory, blocking test-runner subprocesses.

### Live authenticated checks

The user confirmed that the supplied tunnel served disposable development data and authorized test records. Two test Owner accounts were registered, their verification links were received in the supplied Mailtrap sandbox, and each account was logged in. A Manager account was created for Shop A; its first-login password change was completed by the user, then the Manager was logged in. No credentials or passwords are recorded here.

- The initial unauthenticated `GET /api/v1/customers` returned `{"message":"Unauthenticated."}`; `GET /admin/shops` redirected to the platform-admin login page.
- Owner A and Owner B each opened their own shop/customer records. Direct customer detail requests using the other shop's customer ID returned 404 in both directions. This is positive evidence for those two tested web read paths only.
- Manager A loaded the shop dashboard and sales page. Requests to `/financial/reconciliation`, `/financial/audit`, and `/users/create` returned 403. The Manager sales view showed the disposable Sale A record but no revision action. Hidden UI controls are not evidence that a direct write request is denied; that write path remains untested.
- A literal, inert markup string in a Shop B customer name rendered as escaped text (`&lt;img...&gt;`); no image node was created. The probe customer was soft-deleted through the normal UI afterward.
- The disposable records still present at the end were the two test shops/accounts, the Manager account, one test customer per shop, and one unpaid ₹100 Sale in Shop A. No payment was posted. No Staff account was created. These are development records, not production data.

Response security headers were not captured during the original live checks. The later F-03 branch adds automated response-header tests, but no browser-level CSP report review or production-edge verification has yet been performed. No direct authenticated API write, financial correction, private-file, export, Staff, or owner-only audit/reconciliation request was tested. No exploit payload was executed; the markup check was an inert encoding check.

## Findings and work remaining

| ID | Priority | Finding | Required follow-up |
|---|---|---|---|
| AUD-01 | High release gate | `bootstrap/app.php` trusts forwarded protocol information from every proxy (`*`). `docs/PROJECT-STATUS.md` describes this trusted-proxy configuration as a local-only, uncommitted change. This repository/documentation distinction must be preserved: a live tunnel is reachable, but its deployment topology and relationship to this checkout were not established. If an origin is directly reachable or an untrusted proxy path is accepted, clients may influence whether requests are treated as secure. | Confirm which code/configuration is serving the tunnel. Keep local-only configuration out of commits as the status document requires. For production, document the proxy topology and trust only known proxy addresses/CIDRs and required forwarded headers. Verify secure-cookie and HTTPS behavior through that proxy. |
| AUD-02 | Medium | At the time of the original audit, `PlatformAdminSecurityHeaders` applied CSP and related headers only inside `/admin`; the Shop App had no application-wide policy. | Initial F-03 implementation is now on branch `security/f03-shop-app-security-headers`: global Shop App response headers, per-response Vite CSP nonce, and a nonce-based `Content-Security-Policy-Report-Only` policy. It intentionally excludes `/admin`, which retains its existing enforced policy. This is NOT closure: audit browser reports and actual Tabler/Vite/Alpine/scanner/financial workflows, add reporting/compatibility fixes, then move to enforcement only after validation. Confirm HSTS at the HTTPS edge. |
| AUD-03 | High release gate | PHP 8.4.10 is available and Laravel boots, but Windows process working-directory restrictions on the WSL UNC workspace prevent PHPUnit from starting. The feature suite also resets schema/data in `kisan_khata_test`; approval and reachable dedicated MySQL 8.4 test DB are prerequisites. | Provide WSL/native-drive execution access and confirm that `kisan_khata_test` is a disposable database separate from staging/production before running DB-backed tests. Then run security and full suites and record results. |
| AUD-04 | Medium release gate | Node 22.15.0 satisfies Vite 8.3.8's declared engine `^20.19.0 || >=22.12.0`, but Node cannot resolve test files through the current WSL UNC path. The frontend test/build remains unverified. | Provide a native-drive or WSL execution path for the checkout, then run frontend tests and build without changing dependencies. |
| AUD-05 | High release gate | Production controls were not evidenced: `APP_DEBUG`, live secret handling, trusted proxy and TLS configuration, least-privilege database credentials/networking, monitoring, encrypted backups, and successful restore drills. The repository's `.env.example` is a development template and is not proof of deployed values. | Verify each control in the actual deployment without copying secrets into this repository. Document the restore test, ownership, monitoring, and recovery targets before release. |
| AUD-06 | Medium | Dynamic coverage is partial. Two cross-tenant customer detail reads returned 404 and three Manager pages returned 403, but direct financial correction writes, Staff behavior, private-file authorization, exports, and authenticated API flows were not tested. | Extend the authorized positive/negative matrix in `docs/09-testing-strategy.md` to remaining roles, write routes, files, exports, and API operations. Keep it on disposable data. |
| AUD-07 | Medium | The request asked for a complete line-by-line audit. This pass parsed the PHP surface and manually reviewed security-critical paths, but did not manually inspect every line of every application module, view, JavaScript file, migration, and job. | Treat full line-by-line review as outstanding. Continue by module with explicit file coverage, findings, and tests; update this report only when each module is actually reviewed. |
| AUD-08 | Low / product-contract gap | `UnitController` and `CategoryController` validate `pageSize` when supplied and paginate that branch, but fall back to an unbounded `get()` when it is omitted. `inventory-workspace.js` uses that unbounded path in `masters()` (`/units?include_inactive=1` and `/product-categories?status=all`) to load lookup data. The same UI has a separate paginated directory request, but this lookup request still returns all rows and has no backend cap. | Bring these lookup calls/endpoints into compliance with the mandatory backend pagination contract while preserving the UI's actual lookup needs. Add coverage for omitted, invalid, and maximum page-size inputs. No application code was changed during this audit. |

## Controls observed in code

- Web and API application routes require authentication; tenant application routes additionally use `tenant` and subscription access middleware. API routes use Sanctum abilities and email verification.
- `ResolveCurrentShop` derives the active shop from the authenticated user's relationship and rejects inactive users, non-shop roles, and inactive shops.
- The sample Sale and Payment policies require active shop users and same-shop resources; corrections are Owner-only.
- Mobile OTP request/verification limits are keyed by normalized mobile and IP, challenges are hashed, short-lived, single-use, and attempt-limited; issued mobile tokens have expiry.
- Platform-admin login uses password plus email OTP, account/IP limits, challenge expiry/attempt limits, session regeneration, idle/absolute timeouts, and audit events.
- Initial Shop App F-03 branch adds global `nosniff`, frame denial, referrer and permissions policies, conditional HSTS, a per-response Vite CSP nonce, and a report-only CSP. Existing inline scripts in scanner, financial workspace and customer detail receive matching nonces. The policy remains report-only pending browser compatibility review; it is not release sign-off.
- Subscription proof images use the private disk, image MIME/extension and size validation, and admin-only screenshot routes under the protected admin middleware group.
- Customer API requests use server-side validation and policy checks; customer directory pagination validates page and page-size values.

These are source observations, not proof that all analogous code paths are correct or that production configuration is safe.

## Suggested order to close the gaps

1. Align the developer/CI runtime with the declared PHP and Node requirements and run the existing suites on MySQL 8.4.
2. Restrict and test trusted proxies; establish app-wide response headers and HTTPS behavior.
3. Verify deployment secrets, database access, storage, logs/monitoring, backups, and an actual restore.
4. Run authenticated two-shop, role, file, export, and API tests in disposable staging.
5. Complete and record the remaining module-by-module line-by-line review and the open Inventory Phase 6 acceptance work.

## Limits

This was not an external scanner run, fuzzing campaign, source-code taint analysis, complete authenticated penetration test, infrastructure review, or production audit. Disposable development records were created through normal app flows as listed above. No migrations, seeders, dependency changes, or production operations were performed.

## Requirements to finish the sign-off

1. Make this checkout available to the test processes through working WSL access or a native Windows drive path. PHP 8.4 and Node 22 are already installed; no runtime installation is needed.
2. Explicitly authorize the Laravel suite to reset the dedicated `kisan_khata_test` database, and ensure it is disposable and separate from the tunnel's staging data and any production database. Docker currently denies access; make the dedicated MySQL 8.4 service reachable.
3. Keep the tunnel on disposable development data and allow the remaining role, direct-write, API, file, export, and financial negative/positive checks. Existing test accounts can be reused if their login details are supplied through the secure UI flow; otherwise the already authorized normal registration flow can create fresh disposable accounts.
4. Full line-by-line status requires module-by-module review records for all 214 `app/` files, routes, bootstrap/config, 58 migrations, 50 views, and 31 JavaScript files. The current manual review is partial; the file inventory is not a substitute for reading and recording each file.


## Follow-up verification — 2026-12-29

After this audit report was committed, GitHub Actions completed the workflow for current `main` commit `742060dbf56c78ac1e71e54bd844541eda3b330e` successfully: [run 52481607799](https://github.com/thecoderway/kisan-khata/actions/runs/52481607799). All workflow steps passed, including Pint, frontend unit tests, frontend production build, MySQL row-lock integration and the remaining Laravel test suite. This supersedes the earlier environment-specific statement that no PHPUnit/frontend test result was available from the audit workstation: CI provides a successful repository test/build result on the current commit. It does **not** close the security findings in this report, prove the full authenticated security matrix, or provide production infrastructure evidence.


## Dependency audit discovery — 2026-12-29

A new CI dependency-audit step was trialed on a dedicated branch. `composer audit --locked` reported **57 security advisories affecting 12 installed Composer packages** in the current lockfile, including high-severity advisories for `egulias/email-validator` (locked at 4.0.5) and advisories affecting `symfony/routing` (locked at 7.4.23). The output includes multiple advisory records across affected packages; the audit job correctly failed closed. This is a newly discovered dependency risk and must be treated as an open release blocker until the lockfile is updated to patched compatible versions and the full CI suite passes.

The first Composer audit step stopped that CI job before the npm audit step, so the npm dependency audit result is **not yet known**. Do not infer that npm dependencies are clean. A follow-up CI adjustment will run the npm audit independently so both ecosystems are reported even when one audit fails.

No dependency versions or lockfiles were changed by this audit trial. The exact output is available in GitHub Actions run [52485188592](https://github.com/thecoderway/kisan-khata/actions/runs/52485188592). This finding does not by itself establish exploitability in Kisan Khata; it establishes that the installed package versions match published security advisories and need triage/remediation.


## Current status reconciliation — 2026-12-29

This is a dated reconciliation of the point-in-time findings above; it does not rewrite the original audit evidence or claim a complete penetration test.

- **F-03 / AUD-02:** Shop App security-header and Alpine CSP work was subsequently completed through PR #240, merged at 1ef6050105c02d01ae80b6493bc370502564fc84. CI passed and the Product Owner confirmed the manual browser smoke workflows. The earlier statement that the CSP work was still on a feature branch is historical and is superseded. Production-edge HTTPS/HSTS verification remains part of F-02 and actual deployment validation.
- **Dependency scanning:** CI dependency/security scanning was delivered through PR #226. The dependency-audit trial described above is historical; do not treat that trial alone as a current unresolved dependency blocker.
- **Current Product Owner execution order:** F-05 Per-device Token Revocation → F-06 Audit Log Tamper Resistance → F-02 Production Environment Security → Production Deployment → Email SMTP Configuration (after deployment). See docs/PROJECT-STATUS.md Section 49 and docs/10-development-roadmap.md Section 29.
- This reconciliation does not claim F-05, F-06, F-02, production deployment or Email SMTP configuration are complete. It also does not convert the limited authenticated checks in this report into a full security sign-off.
