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
and lifecycle audit writes, and platform-admin audit writes append a chain
entry in the same transaction as their source row. CI has passed for the current
branch, but acceptance remains conditional on final review, complete write-path
inventory, concurrency coverage, and deployment privilege testing.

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

## Runtime database grants (deployment template)

The following is a least-privilege starting point for a dedicated MySQL runtime
account. Replace the database, account, and host placeholders before execution.
Run it as a database administrator during deployment, not from the application.

```sql
-- Run as a database administrator. Replace all placeholders.
-- This grants CRUD table-by-table; MySQL has no DENY privilege, so do NOT
-- grant database-wide CRUD and then try to REVOKE table privileges.

DELIMITER //

CREATE PROCEDURE grant_kisan_runtime_table_privileges()
BEGIN
    DECLARE finished BOOLEAN DEFAULT FALSE;
    DECLARE table_name_value VARCHAR(64);
    DECLARE table_cursor CURSOR FOR
        SELECT TABLE_NAME
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = 'KISAN_KHATA_DATABASE'
          AND TABLE_TYPE = 'BASE TABLE'
          AND TABLE_NAME NOT IN (
              'audit_logs',
              'user_audit_logs',
              'platform_admin_audit_events',
              'audit_integrity_entries',
              'audit_integrity_heads'
          );
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET finished = TRUE;

    OPEN table_cursor;

    grant_loop: LOOP
        FETCH table_cursor INTO table_name_value;

        IF finished THEN
            LEAVE grant_loop;
        END IF;

        SET @grant_sql = CONCAT(
            'GRANT SELECT, INSERT, UPDATE, DELETE ON `KISAN_KHATA_DATABASE`.`',
            REPLACE(table_name_value, '`', '``'),
            '` TO ''KISAN_KHATA_RUNTIME''@''APP_SERVER_HOST'''
        );
        PREPARE grant_statement FROM @grant_sql;
        EXECUTE grant_statement;
        DEALLOCATE PREPARE grant_statement;
    END LOOP;

    CLOSE table_cursor;
END//

DELIMITER ;

CALL grant_kisan_runtime_table_privileges();
DROP PROCEDURE grant_kisan_runtime_table_privileges;

-- Audit source records are append-only for the runtime account.
GRANT SELECT, INSERT ON `KISAN_KHATA_DATABASE`.`audit_logs`
TO 'KISAN_KHATA_RUNTIME'@'APP_SERVER_HOST';
GRANT SELECT, INSERT ON `KISAN_KHATA_DATABASE`.`user_audit_logs`
TO 'KISAN_KHATA_RUNTIME'@'APP_SERVER_HOST';
GRANT SELECT, INSERT ON `KISAN_KHATA_DATABASE`.`platform_admin_audit_events`
TO 'KISAN_KHATA_RUNTIME'@'APP_SERVER_HOST';

-- Chain entries can only be read or appended; the singleton head is advanced.
GRANT SELECT, INSERT ON `KISAN_KHATA_DATABASE`.`audit_integrity_entries`
TO 'KISAN_KHATA_RUNTIME'@'APP_SERVER_HOST';
GRANT SELECT, UPDATE ON `KISAN_KHATA_DATABASE`.`audit_integrity_heads`
TO 'KISAN_KHATA_RUNTIME'@'APP_SERVER_HOST';
```

MySQL privileges are additive; a table-level REVOKE does not cancel a broader
database-level GRANT. The procedure therefore grants CRUD individually to each
non-audit table and excludes audit source/chain tables before granting their
narrow permissions. The runtime account must not receive schema-level CREATE,
ALTER, DROP, TRIGGER, or GRANT OPTION privileges. In MySQL, TRUNCATE requires
DROP privilege, so withholding DROP is part of the protection. Do not grant the
runtime account access to the migration account or its credentials.

This is a deployment template, not a substitute for testing effective grants.
Before production, connect as the runtime account and prove that normal
application writes still work, audit UPDATE/DELETE/TRUNCATE and DDL are denied,
audit chain INSERT works, and chain-head SELECT/UPDATE works. Also verify that
the migration account is available only to the isolated deployment process.
The exact grants may need adjustment for the final production schema and any
application features that use database-specific privileges.

## Deployment safety

No production migration, backfill, key creation, database grant change, or
production verification has been performed as part of this PR. Those actions
must wait until a production environment and secret-management process exist.


## Free external timestamp anchoring (OpenTimestamps)

Use OpenTimestamps as an optional external timestamp proof provider. It publishes
only a SHA-256 digest of a canonical checkpoint document; never publish audit
rows, customer details, financial values, IP addresses, or other personal data.

The checkpoint document should contain the application identifier, chain
sequence, chain-head HMAC, key version, and UTC creation timestamp. Hash the
exact canonical bytes with SHA-256, submit the digest to a configured public
OpenTimestamps calendar, and retain the returned .ots proof outside the
application database. Verify proofs independently with the OpenTimestamps
client after calendar aggregation and Bitcoin confirmation; a newly submitted
proof may remain pending until the calendar upgrades it.

This is timestamp evidence, not a backup, availability guarantee, or
prevention control. It proves that the committed digest existed no later than
the Bitcoin timestamp once the proof is upgraded and independently verified.
It does not identify the person who changed data. Public calendar availability
is best-effort; queue retries and monitoring are required. Audit writes must
never wait for a calendar or Bitcoin confirmation. If the external proof
cannot be stored outside the database, the anchoring control is not yet
operational and must be reported as pending, not complete.

## Separate migration database connection

The application now defines a mysql_migrations connection using
DB_MIGRATION_* variables. For deployment, use the restricted mysql
runtime account for web and queue workers, and select DB_CONNECTION=mysql_migrations
only in the isolated deployment migration process. Keep migration credentials
out of the running application environment. The database grants must still be
created and tested against the production MySQL server; configuration alone
does not enforce least privilege.


## OpenTimestamps implementation added on the HMAC branch

The branch now includes a pinned OpenTimestamps client in the PHP image,
a checkpoint metadata table, a minimal canonical checkpoint document, a
queued stamping job, a periodic proof-upgrade command, and scheduled chain
verification/checkpoint creation. Only the checkpoint digest is submitted to
public calendars; source audit rows and customer/financial data are not sent.

Anchoring is disabled by default with AUDIT_PROOF_ENABLED=false. Before enabling
it, provision the configured proof disk as a persistent location outside the
application database and preferably outside the database host's failure/security
boundary. The default audit_proofs disk points to
AUDIT_PROOF_LOCAL_PATH. A local directory on the same host is not independent
offsite protection; production must mount a separately protected volume or
configure a separately managed object-storage disk and validate its access.

The application scheduler must run and a queue worker must consume the default
database queue for stamping jobs. A worker outage delays proof submission but
does not block sales, payments, or audit writes. The periodic command retries
pending submissions. Proof upgrades run periodically; incomplete calendar
aggregation remains in submitted state, and a checkpoint is marked upgraded
only after the official client verifies a Bitcoin block against the configured
Bitcoin Core node. The client may replace a proof file while retaining a .bak
file during upgrade; the application cleans up its temporary working copies.
A full independent verification procedure and backup/restore test of proof
artifacts remain deployment acceptance requirements.


## Production-only controls — explicitly deferred to deployment

The following work cannot be truthfully completed in a local development environment. It is intentionally deferred to the production deployment runbook and is **not a blocker for merging the application-side implementation**, provided the release gate remains closed until each item is evidenced:

1. Provision the production secret-management mechanism and generate the HMAC key outside source control and the database. Set the active key/version and any historical verification keys; verify backup, access control and rotation/recovery procedures.
2. Create separate production MySQL runtime and migration identities. Apply the least-privilege grants above using the real production schema; inspect effective grants (including inherited/global grants) and prove the runtime account can perform normal application writes while audit UPDATE, DELETE, TRUNCATE and DDL are denied. Prove chain-entry INSERT and chain-head SELECT/UPDATE still work. Keep migration credentials unavailable to web and queue workers.
3. Provision persistent proof storage outside the application database and, preferably, outside the database host/security boundary. Configure access credentials/mounts and retention/backup policy; prove the application and queue worker can write/read proofs and that a restore reproduces independently verifiable artifacts. A same-host local directory is not an off-host anchor.
4. Configure production scheduler and queue workers, monitoring and alerting for failed verification, delayed stamping, failed upgrades and unavailable proof storage. Verify that business writes remain independent of calendar/Bitcoin availability.
5. During the controlled production cutover, take and verify a database backup, pause web/queue/scheduled audit writers, enable maintenance mode, run the resumable legacy initialization, verify the full chain and row counts, then resume workers and traffic. Record the initialized sequence, key version, command output and operator approval. Do not run initialization against production before this controlled window.
6. Enable external anchoring only after proof storage, queue processing and monitoring are verified. Submit a real checkpoint, allow calendar aggregation, verify the upgraded proof against the configured Bitcoin Core node, and independently verify the retained proof from a separate environment.
7. Complete and record a production restore exercise for both database and proof artifacts, plus a least-privilege regression test after every schema/grant change.

### Merge boundary versus production acceptance

Application code, automated MySQL 8.4 tests, centralized writer coverage, chain verification, concurrency serialization and the optional OpenTimestamps workflow are repository/CI concerns. Production secrets, effective MySQL grants, production backfill, scheduler/worker operation, independent proof storage, real Bitcoin verification and restore testing are environment-dependent acceptance tasks. Keep these visibly **PENDING — PRODUCTION DEPLOYMENT** until evidence is recorded. F-06 must not be called production-complete or release-approved before then.
