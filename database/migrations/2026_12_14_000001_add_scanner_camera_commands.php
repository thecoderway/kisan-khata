<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scanner_pairing_sessions', function (Blueprint $table): void {
            $table->uuid('camera_command_id')->nullable()->after('last_seen_at');
            $table->string('camera_command_context', 32)->nullable()->after('camera_command_id');
            $table->timestamp('camera_command_requested_at')->nullable()->after('camera_command_context');
            $table->timestamp('camera_command_consumed_at')->nullable()->after('camera_command_requested_at');
        });
        Schema::table('scanner_scan_events', function (Blueprint $table): void {
            $table->string('context', 32)->nullable()->after('barcode');
        });
    }

    public function down(): void
    {
        // The later retirement migration may already have dropped these pairing tables.
        // Rollback must remain safe when DatabaseMigrations reverses the full history.
        if (Schema::hasTable('scanner_scan_events') && Schema::hasColumn('scanner_scan_events', 'context')) {
            Schema::table('scanner_scan_events', function (Blueprint $table): void {
                $table->dropColumn('context');
            });
        }

        if (Schema::hasTable('scanner_pairing_sessions')) {
            $columns = [
                'camera_command_id',
                'camera_command_context',
                'camera_command_requested_at',
                'camera_command_consumed_at',
            ];
            $existingColumns = array_values(array_filter(
                $columns,
                fn (string $column): bool => Schema::hasColumn('scanner_pairing_sessions', $column),
            ));

            if ($existingColumns !== []) {
                Schema::table('scanner_pairing_sessions', function (Blueprint $table) use ($existingColumns): void {
                    $table->dropColumn($existingColumns);
                });
            }
        }
    }
};
