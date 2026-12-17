<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scanner_pairing_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('session_uuid')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->char('pairing_token_hash', 64)->unique();
            $table->char('device_secret_hash', 64)->nullable();
            $table->string('device_name', 100)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('paired_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('disconnected_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'id'], 'scanner_pairings_shop_id_unique');
            $table->index(['shop_id', 'expires_at', 'disconnected_at'], 'scanner_pairings_active_idx');
            $table->foreign(['shop_id', 'created_by'], 'scanner_pairings_shop_creator_foreign')
                ->references(['shop_id', 'id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('scanner_scan_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
            $table->unsignedBigInteger('pairing_session_id');
            $table->string('barcode', 255);
            $table->timestamps();

            $table->index(['shop_id', 'pairing_session_id', 'id'], 'scanner_events_cursor_idx');
            $table->foreign(['shop_id', 'pairing_session_id'], 'scanner_events_pairing_foreign')
                ->references(['shop_id', 'id'])->on('scanner_pairing_sessions')->cascadeOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('scanner_scan_events') && DB::table('scanner_scan_events')->exists()) {
            throw new RuntimeException('Cannot roll back scanner pairing while scan history exists.');
        }

        if (Schema::hasTable('scanner_pairing_sessions') && DB::table('scanner_pairing_sessions')->exists()) {
            throw new RuntimeException('Cannot roll back scanner pairing while pairing history exists.');
        }

        Schema::dropIfExists('scanner_scan_events');
        Schema::dropIfExists('scanner_pairing_sessions');
    }
};
