<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->string('billing_interval', 20);
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('INR');
            $table->string('utr', 64)->unique();
            $table->string('screenshot_path');
            $table->string('status', 20)->default('pending');
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 1000)->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status', 'submitted_at'], 'subscription_payments_shop_status_submitted_idx');
            $table->index(['status', 'submitted_at'], 'subscription_payments_status_submitted_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};
