# F-02 — Production Environment Security

**Status: IN PROGRESS — source-level preparation; production acceptance is pending.**  
**Baseline:** Laravel 13, PHP 8.3, MySQL 8.4.  
**Release boundary:** This document is a configuration and deployment checklist, not evidence that a production environment exists or is secure.

## 1. Objectives and safety boundary

F-02 prepares the application for a controlled production deployment without changing local Docker behavior or claiming infrastructure controls that cannot be tested locally.

- Keep production secrets out of Git, pull requests, logs, screenshots and support messages.
- Keep the developer's local-only Cloudflare trusted-proxy change in `bootstrap/app.php` uncommitted. Never replace it with production proxy settings in a shared commit.
- Do not change the local `.env`, Docker database, local database contents or local proxy configuration as part of this checklist.
- Production deployment, production migrations, production grants, backup restoration and production data changes require explicit Product Owner approval.
- Use a separate production environment and disposable staging environment. Never point local tests at staging or production.

## 2. Required production environment values

Set values in the production secret/configuration manager or protected deployment environment. The table gives required intent, not literal credentials.

| Variable | Production requirement |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Unique, securely generated key; never reuse a development key or commit it. Preserve recovery material under restricted access. |
| `APP_URL` | Canonical public HTTPS origin. |
| `LOG_CHANNEL` | A managed/rotated production channel (for example `daily` or platform stderr collection). |
| `LOG_LEVEL` | `warning` or an explicitly approved operational level; never debug in production. |
| `DB_CONNECTION` | `mysql` for web and queue workers. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE` | Private production database endpoint and dedicated application database. |
| `DB_USERNAME`, `DB_PASSWORD` | Dedicated least-privilege runtime identity; never root. |
| `DB_MIGRATION_USERNAME`, `DB_MIGRATION_PASSWORD` | Separate migration identity available only to the isolated deployment/migration process. Do not expose it to web or queue workers. |
| `SESSION_DRIVER` | Persistent shared store suitable for the deployment topology; current database driver is supported. |
| `SESSION_ENCRYPT` | `true` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_HTTP_ONLY` | `true` |
| `SESSION_SAME_SITE` | `lax` unless a documented cross-site flow requires a reviewed alternative. |
| `FILESYSTEM_DISK` | Private production storage; tenant/customer/payment files must not be made public. |
| `QUEUE_CONNECTION`, `CACHE_STORE` | Explicitly provisioned durable/shared services appropriate to the deployment; workers and scheduler must be supervised. |

Additional secrets (including payment-provider credentials if later enabled, SMTP credentials after deployment, and F-06 HMAC keys) must use the same secret-management boundary. Never put real values in `.env.example`, Docker Compose defaults, CI logs or repository files.

Laravel's `config/app.php` already defaults debug to false when `APP_DEBUG` is absent. The checked-in `.env.example` intentionally remains a local-development template and is not a production template. Its local `APP_DEBUG=true`, `LOG_LEVEL=debug` and `SESSION_SECURE_COOKIE=false` must be overridden in production. Do not change them in a way that breaks the local Docker workflow.

## 3. HTTPS, reverse proxy and host boundary

- Document the actual production request path: public DNS/CDN/WAF/load balancer/reverse proxy/origin web server/PHP-FPM.
- Terminate TLS at the approved edge, redirect HTTP to HTTPS, renew certificates automatically and verify the origin cannot be reached through an untrusted public path.
- Configure Laravel to trust only the actual proxy IPs/CIDRs and only the forwarded headers emitted by those proxies. Do not use a wildcard trust setting in production unless a documented network boundary makes every connecting peer a trusted proxy.
- Confirm Secure, HttpOnly and SameSite session-cookie attributes in a real browser through the production HTTPS edge.
- Enable HSTS at the HTTPS edge only after HTTPS and subdomain behavior are verified.
- The local Cloudflare Quick Tunnel configuration is not a production topology and must remain local-only.

## 4. Database identity and network controls

- The database must not accept public internet connections. Permit inbound MySQL only from the application and isolated deployment hosts that need it.
- Use a dedicated runtime DB identity for web/queue processes; do not use root or a schema owner.
- Use a separate migration identity only during a controlled deployment job. Remove its credentials from web/queue runtime environments.
- Apply grants against the final production schema. F-06 audit tables have stricter append-only grants; follow `F06-AUDIT-LOG-TAMPER-RESISTANCE.md` and verify effective grants rather than assuming a REVOKE overrides broader grants.
- Require TLS for database connections when traffic crosses hosts or an untrusted network; validate certificate/CA configuration.
- Verify connection limits, backups, retention and monitoring with the chosen database host.
- Do not run grant scripts against local Docker or any non-disposable database as part of this work.

## 5. Filesystem, process and logging controls

- Application source and dependencies should be read-only to the PHP runtime wherever practical.
- Only required Laravel runtime paths (for example `storage/` and `bootstrap/cache/`) should be writable by the PHP-FPM user.
- Keep private uploads outside the public web root. Do not create public links for private tenant/payment files.
- Restrict SSH/console access and run PHP-FPM, queue workers and scheduler under dedicated non-root service identities.
- Supervise queue workers and the scheduler; alert on stopped workers, repeated job failures, storage failures and application health-check failures.
- Use managed log collection or rotated logs with restricted access and retention. Never log passwords, bearer tokens, OTP values, APP_KEY, HMAC keys, full payment credentials or unnecessary customer/financial personal data.
- Return generic production error responses; detailed exceptions belong in protected server-side logs.
- Monitor disk capacity, database availability, queue depth/failures, HTTP 5xx rates, certificate expiry and backup job outcomes.

## 6. Backup, restore and recovery

- Define and approve recovery point objective (RPO), recovery time objective (RTO), backup frequency and retention before launch.
- Encrypt backups in transit and at rest. Store backup copies in a separate security/failure boundary from the production database; restrict and audit restore access.
- Back up the database and required private files. Include F-06 audit proof artifacts and their metadata; a database-only backup is insufficient for independent proof recovery.
- Protect encryption keys separately from the backup payload and test access/recovery procedures.
- Perform a restore into an isolated environment, verify schema and application consistency, reconcile critical records, and independently verify restored F-06 proof artifacts.
- Record date, source backup, target environment, operator, elapsed restore time, verification results and unresolved exceptions.
- A successful backup job is not a restore test. No backup or restore is accepted until a real restore has been completed and recorded.

## 7. Controlled deployment and rollback preparation

Before first production deployment:

1. Approve the hosting topology, DNS, TLS edge, origin firewall and proxy trust list.
2. Provision production secrets and separate runtime/migration database identities.
3. Provision private file storage, database, queue, cache, scheduler, monitoring and encrypted backup destinations.
4. Verify database grants and F-06 audit controls against the actual production schema.
5. Take a verified pre-deployment backup and confirm the restore procedure.
6. Build immutable application assets from the reviewed commit; do not build from a developer's uncommitted checkout.
7. Run migrations only through the isolated migration identity and an approved maintenance/release window.
8. Cache configuration/routes/views only after production environment values are loaded; restart PHP-FPM and workers as required.
9. Run health, HTTPS, cookie, login, subscription, tenant isolation, customer, sales, payment, inventory and audit verification.
10. Keep a documented rollback decision, compatible database rollback/forward-fix plan, and named operator approval. Do not assume destructive down-migrations are safe for financial data.

## 8. Pre-deployment verification checklist

- [ ] Production values are set and reviewed without exposing secret values, including `LOG_LEVEL=warning` or another explicitly approved operational level (never `debug`).
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, valid unique `APP_KEY`, canonical HTTPS `APP_URL`.
- [ ] Production proxy topology and trusted CIDRs/headers are documented and tested.
- [ ] HTTPS redirect, certificate renewal and edge HSTS behavior are verified.
- [ ] Session cookies show Secure, HttpOnly and expected SameSite attributes.
- [ ] Runtime and migration DB users are separate; runtime has no schema-admin privileges.
- [ ] MySQL is private/network-restricted and TLS is enabled where required.
- [ ] Private uploads and audit proofs are outside public web access.
- [ ] Filesystem permissions and non-root process identities are verified.
- [ ] Logs are protected, rotated/managed and do not disclose secrets or unnecessary personal data.
- [ ] Queue workers, scheduler, health checks and alerts are running and tested.
- [ ] Encrypted database and private-file backups complete successfully.
- [ ] A real restore drill passes, including independent F-06 proof verification.
- [ ] Deployment and rollback procedures are approved and rehearsed.

## 9. Local source audit — findings and limits

Reviewed on the `main` source baseline after PR #250 merged:

- `config/app.php` defaults `APP_DEBUG` to false when the variable is absent.
- `config/logging.php` defaults standard log channels to `warning` in production and `debug` outside production when `LOG_LEVEL` is unset; explicit `LOG_LEVEL` overrides remain supported.
- `config/session.php` defaults session encryption and the secure-cookie setting based on `APP_ENV === production`; production must still set and verify both explicitly.
- `config/database.php` defines a separate `mysql_migrations` connection using `DB_MIGRATION_*` variables. Configuration alone does not create separate database users or isolate credentials.
- On development branch `security/f02-db-defaults`, the four standard SQL connection defaults are being hardened so missing `DB_USERNAME` does not fall back to `root` in production (including when `APP_ENV` is missing). Non-production defaults and explicit usernames remain unchanged. Focused tests passed (4 tests / 16 assertions); this branch change is not yet merged.
- `config/filesystems.php` defines private local disks and an `audit_proofs` local disk. A same-host directory is not independent/off-host proof storage.
- `docker-compose.yml` is a local development topology with loopback-published ports; it is not the production deployment architecture.
- `docker/nginx/default.conf` is a local HTTP server configuration; it does not prove production TLS termination or proxy trust.
- The repository's `.env.example` contains development defaults and must not be copied unchanged into production.

This is a focused configuration review, not a complete line-by-line audit, infrastructure penetration test or production validation.

## 10. Production-only acceptance — pending

The following cannot be marked complete without a real production/staging infrastructure and explicit authorization:

- [ ] Select and provision the production hosting, TLS edge, proxy topology and private origin network.
- [ ] Generate and securely store APP_KEY and all production secrets; test restricted access and recovery.
- [ ] Create and test separate MySQL runtime/migration identities and effective grants, including F-06 append-only audit permissions.
- [ ] Provision private tenant-file storage and independent persistent F-06 proof storage.
- [ ] Configure and test production scheduler, queue workers, monitoring and alerting.
- [ ] Configure encrypted off-host backups and complete a documented restore drill for database, private files and F-06 proof artifacts.
- [ ] Verify production cookies, HTTPS, trusted proxies, filesystem permissions and safe error/log behavior.
- [ ] Approve deployment/rollback runbook and release gate.

**No production server, secret, database grant, backup, restore, migration, data mutation or deployment has been created or executed by this source-level preparation.**
