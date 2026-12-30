# F-06: Audit Log Tamper Resistance

## Current implementation boundary

PR #246 adds MySQL BEFORE UPDATE and BEFORE DELETE triggers to `audit_logs`,
`user_audit_logs`, and `platform_admin_audit_events`. It also changes the
platform-admin audit actor foreign key to RESTRICT so deleting a user cannot
rewrite historical attribution.

This is a database guard, not complete tamper resistance. MySQL triggers do not
protect against TRUNCATE, DROP TABLE, trigger removal, or a database administrator
who can alter the schema. The PR must not be described as completing F-06.

## HMAC branch implementation status (not yet accepted as complete)

The current branch now contains the singleton global HMAC chain, versioned key
configuration, chain verification, and a resumable legacy initialization command.
Financial audit service writes, inventory audit service writes, shop-user creation
and lifecycle audit writes, and platform-admin audit writes now append a chain
entry in the same transaction as their source row. CI has previously passed for
the chain foundation; the latest write-path and test changes are still being
validated. This list is not yet a complete audit-write-path inventory, and no
claim is made that every possible direct insert has been migrated.

The initialization command is `php artisan audit:integrity-initialize
--acknowledge-write-pause`; use `--resume` only after an interrupted run. The
verification command is `php artisan audit:integrity-verify`. The key is supplied
through `AUDIT_LOG_HMAC_KEY` and `AUDIT_LOG_HMAC_KEY_VERSION`; historical key
versions can be supplied as JSON in `AUDIT_LOG_HMAC_KEYS`. These are deployment
secrets/configuration values, not values to commit.

## Required remaining controls

1. **Application write-path inventory and centralization**
   - Route every append to all three audit tables through one audited-write
     abstraction.
   - Include model events, query-builder inserts, bulk inserts, user-management
     events, inventory events, financial events, and platform-admin events.
   - Audit persistence failures must be explicit. Security-sensitive platform
     administration events must fail closed where the protected action can be
     safely aborted; otherwise use a durable outbox and alerting rather than
     silently swallowing the failure.
   - Keep audit writes in the same transaction as the business operation where
     atomicity is required.

2. **Append-only HMAC chain**
   - Use a single ordered chain across all three source tables, not independent
     per-table chains. Each chain entry identifies the source table and record
     primary key, stores a canonical payload digest, previous entry hash, and
     HMAC-SHA-256 entry hash.
   - Serialize chain appends through a singleton chain-head row locked with
     SELECT ... FOR UPDATE inside the same transaction as the audit record.
     This avoids concurrent writers forking or reordering the chain.
   - The HMAC key must be supplied from deployment secrets (for example
     AUDIT_LOG_HMAC_KEY), never stored in the database or source control. Key
     rotation must be versioned and documented.
   - Do not hash mutable presentation data. Canonicalization must define stable
     JSON key ordering, UTF-8 handling, null representation, and timestamp
     precision.

3. **Legacy history initialization**
   - Do not rewrite or delete existing audit rows.
   - Provide an explicit, resumable Artisan command to create baseline chain
     entries in deterministic order for existing rows, with a recorded
     initialization boundary and key version.
   - Require a backup and maintenance/controlled-write window for initialization.
     The command must refuse to run if the key is absent or if an active chain
     already exists unless an explicit safe resume mode is used.
   - Verify row counts and payload digests before and after initialization.

4. **Integrity verification and operations**
   - Provide an Artisan verification command that recomputes every digest and
     HMAC, checks previous-hash continuity, missing/duplicate source references,
     and chain-head consistency.
   - Return a non-zero exit status and identify the first failing chain sequence
     without printing secret material.
   - Run verification on demand and schedule it periodically after deployment.
   - Export/anchor periodic chain-head hashes outside the application database
     (separate object storage/account or security monitoring system). A database-
     only chain cannot prove integrity after a privileged attacker rewrites the
     entire database and recomputes it.

5. **Database privilege boundary (F-02 dependency)**
   - Runtime DB credentials must not have UPDATE, DELETE, ALTER, DROP, TRIGGER,
     or other schema-administration privileges on audit tables.
   - Keep migration/deployment credentials separate from runtime credentials.
   - Prevent TRUNCATE through privilege separation; row triggers alone cannot
     block it.
   - Test the actual production grants before deployment.

## Acceptance criteria

- Every audit insert path participates in the same transaction-safe chain.
- Concurrent append tests prove one continuous sequence with no forks.
- Tests cover missing/incorrect key, duplicate source references, tampered
  payload, deleted chain entry, reordered/altered previous hash, and a valid
  chain.
- Legacy initialization is resumable and does not mutate source audit rows.
- Verification command exits non-zero on every detected integrity failure.
- Runtime DB grants prevent UPDATE/DELETE/TRUNCATE/DDL against audit data.
- CI uses MySQL 8.4, matching production engine behavior.

## Deployment safety

No production migration, backfill, key creation, database grant change, or
production verification has been performed as part of this PR. Those actions
must wait until a production environment and secret-management process exist.
