<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Audit integrity chains require MySQL.');
        }

        Schema::create('audit_integrity_heads', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->char('last_hash', 64);
            $table->timestamp('updated_at')->useCurrent();
        });

        DB::table('audit_integrity_heads')->insert([
            'id' => 1,
            'last_sequence' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ]);

        Schema::create('audit_integrity_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sequence')->unique();
            $table->string('source_table', 64);
            $table->unsignedBigInteger('source_id');
            $table->char('payload_hash', 64);
            $table->char('previous_hash', 64);
            $table->char('entry_hash', 64);
            $table->string('key_version', 32);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['source_table', 'source_id'], 'audit_integrity_source_unique');
        });

        DB::unprepared("CREATE TRIGGER audit_integrity_entries_prevent_update BEFORE UPDATE ON audit_integrity_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit integrity entries are append-only'");
        DB::unprepared("CREATE TRIGGER audit_integrity_entries_prevent_delete BEFORE DELETE ON audit_integrity_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit integrity entries are append-only'");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_integrity_entries_prevent_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_integrity_entries_prevent_delete');
        }

        Schema::dropIfExists('audit_integrity_entries');
        Schema::dropIfExists('audit_integrity_heads');
    }
};
