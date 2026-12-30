<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration
{
    private const TABLES = [
        'audit_logs',
        'user_audit_logs',
        'platform_admin_audit_events',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Audit log database guards require MySQL 8.4 or compatible MariaDB.');
        }

        // Preserve platform-admin audit history when a user account is deleted.
        // A referenced user must be deactivated/anonymized instead of deleted.
        DB::statement('ALTER TABLE platform_admin_audit_events DROP FOREIGN KEY platform_admin_audit_events_user_id_foreign');
        DB::statement('ALTER TABLE platform_admin_audit_events ADD CONSTRAINT platform_admin_audit_events_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT');

        foreach (self::TABLES as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_prevent_update BEFORE UPDATE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit records are append-only'");
            DB::unprepared("CREATE TRIGGER {$table}_prevent_delete BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit records are append-only'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::TABLES as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_prevent_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_prevent_delete");
        }

        DB::statement('ALTER TABLE platform_admin_audit_events DROP FOREIGN KEY platform_admin_audit_events_user_id_foreign');
        DB::statement('ALTER TABLE platform_admin_audit_events ADD CONSTRAINT platform_admin_audit_events_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT');
    }
};
