<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table): void {
            $table->timestamp('free_trial_started_at')->nullable()->after('preferred_language');
        });

        DB::table('subscriptions')
            ->where(function ($query): void {
                $query->where('billing_interval', 'trial')
                    ->orWhereNotNull('trial_ends_at');
            })
            ->orderBy('id')
            ->get(['shop_id', 'starts_at'])
            ->each(function (object $subscription): void {
                DB::table('shops')
                    ->where('id', $subscription->shop_id)
                    ->whereNull('free_trial_started_at')
                    ->update(['free_trial_started_at' => $subscription->starts_at]);
            });

        Schema::create('platform_subscription_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('default_subscription_plan_id')->nullable();
            $table->foreign('default_subscription_plan_id', 'ps_settings_default_plan_fk')
                ->references('id')
                ->on('subscription_plans')
                ->restrictOnDelete();
            $table->string('trial_duration_unit', 10)->default('months');
            $table->unsignedSmallInteger('trial_duration_value')->default(3);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Shops that existed before this rollout must not receive a new trial.
        DB::table('shops')
            ->whereNull('free_trial_started_at')
            ->update(['free_trial_started_at' => DB::raw('created_at')]);

        $defaultPlanId = DB::table('subscription_plans')
            ->where('slug', 'free-trial')
            ->where('is_active', true)
            ->value('id');

        DB::table('platform_subscription_settings')->insert([
            'id' => 1,
            'default_subscription_plan_id' => $defaultPlanId,
            'trial_duration_unit' => 'months',
            'trial_duration_value' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_subscription_settings');

        Schema::table('shops', function (Blueprint $table): void {
            $table->dropColumn('free_trial_started_at');
        });
    }
};
