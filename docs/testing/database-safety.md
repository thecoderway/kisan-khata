# Database safety and PHPUnit isolation

## Non-negotiable database boundary

The local application database is `kisan_khata`. PHPUnit must use the separate `kisan_khata_test` database.

The PHPUnit bootstrap fails unless:
- `APP_ENV=testing`
- `DB_CONNECTION=mysql`
- `DB_DATABASE=kisan_khata_test`
- `DB_URL` is empty

These PHPUnit environment values are forced so Docker Compose's normal `APP_ENV=local` cannot override the test environment.

## Live test connection guard

The shared `Tests\TestCase::createApplication()` verifies the resolved Laravel configuration and opens the default PDO connection to execute `SELECT DATABASE()`. It refuses to create the test application unless the live database is exactly `kisan_khata_test`.

Laravel runs test traits such as `DatabaseMigrations` and `RefreshDatabase` only after application creation. Therefore, this check runs before their migrations can execute.

Every configured MySQL connection is also checked for the expected database name. Concurrency tests must continue deriving worker/observer connections from the already-validated default test connection; do not configure independent application-database connections in tests.

## Destructive Artisan command guard

The application listens for Artisan's `CommandStarting` event and checks the live database before allowing these destructive commands:
- `db:wipe`
- `migrate:fresh`
- `migrate:refresh`
- `migrate:reset`
- `migrate:rollback`
- `schema:drop`

For MySQL, these commands are allowed only when the live selected database is `kisan_khata_test`. On every other MySQL database, the command is blocked before its handler runs. Normal `php artisan migrate` is not blocked.

This is an application-level safety barrier. It cannot prevent destructive SQL executed directly through an external MySQL client or a different application that does not load this Laravel provider. Keep independent database backups and never run destructive SQL against the application database.

## Verification sequence

1. Run only the focused pure unit tests for `TestDatabaseGuard` and `DatabaseDestructionGuard`.
2. Verify PHPUnit reports `APP_ENV=testing` and `DB_DATABASE=kisan_khata_test` in its runtime.
3. Run one harmless feature test that uses `DatabaseMigrations` and confirm its live database is `kisan_khata_test`.
4. Only after these checks pass, run the full suite.

Never use `migrate:fresh`, `db:wipe`, or `schema:drop` manually against `kisan_khata`.
