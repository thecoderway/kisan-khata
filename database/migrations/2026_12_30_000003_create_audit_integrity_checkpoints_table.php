<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_integrity_checkpoints', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sequence')->unique();
            $table->char('head_hash', 64);
            $table->char('checkpoint_hash', 64);
            $table->string('key_version', 32);
            $table->string('document_path', 512);
            $table->string('proof_path', 512)->nullable();
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('upgraded_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at'], 'audit_checkpoint_status_updated');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_integrity_checkpoints');
    }
};
