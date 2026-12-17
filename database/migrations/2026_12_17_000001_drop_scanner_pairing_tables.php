<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // These tables and command columns exist only for the retired laptop/mobile pairing flow.
        // Drop dependent scan events first because they reference pairing sessions.
        Schema::dropIfExists('scanner_scan_events');
        Schema::dropIfExists('scanner_pairing_sessions');
    }

    public function down(): void
    {
        // Pairing sessions contain short-lived device credentials and are intentionally not restored.
    }
};
