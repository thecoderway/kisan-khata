<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->decimal('monthly_price', 15, 2)->nullable();
            $table->decimal('annual_price', 15, 2)->nullable();
            $table->unsignedSmallInteger('trial_duration_months')->nullable();
            $table->json('limits_json')->nullable();
            $table->json('features_json')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('billing_interval', 20)->default('trial');
            $table->string('status', 30)->index();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status', 'ends_at'], 'subscriptions_shop_status_ends_index');
            $table->index(['shop_id', 'created_at'], 'subscriptions_shop_created_index');
        });

        DB::table('subscription_plans')->insert([
            'slug' => 'free-trial',
            'name' => 'Free Trial',
            'description' => 'Default trial plan for newly registered shops.',
            'monthly_price' => null,
            'annual_price' => null,
            'trial_duration_months' => null,
            'limits_json' => null,
            'features_json' => null,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
