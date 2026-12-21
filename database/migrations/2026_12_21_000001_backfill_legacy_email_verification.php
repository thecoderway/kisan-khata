<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Existing accounts were created before email verification was introduced.
     * Preserve their current access; only accounts registered after this
     * migration must complete email verification.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    /**
     * Do not clear verification timestamps on rollback: this migration
     * intentionally backfills legacy accounts and cannot distinguish them
     * safely from accounts verified after deployment.
     */
    public function down(): void
    {
        // Intentionally irreversible.
    }
};
