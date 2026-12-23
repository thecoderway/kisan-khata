<?php

use App\Modules\Financial\Application\AnnualInterestSettlementService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mobile-otp:prune', function () {
    $retentionDays = 7;
    $cutoff = now()->subDays($retentionDays);

    $deleted = DB::table('mobile_otp_challenges')
        ->where(function ($query) use ($cutoff) {
            $query->where('expires_at', '<', $cutoff)
                ->orWhere('consumed_at', '<', $cutoff);
        })
        ->delete();

    $this->info("Deleted {$deleted} old mobile OTP challenge(s).");
})->purpose('Delete expired and consumed mobile OTP challenges after seven days');

Schedule::command('mobile-otp:prune')->daily();

Artisan::command('platform-admin-otp:prune', function () {
    $cutoff = now()->subDays(7);

    $deleted = DB::table('platform_admin_login_challenges')
        ->where(function ($query) use ($cutoff) {
            $query->where('expires_at', '<', $cutoff)
                ->orWhere('consumed_at', '<', $cutoff);
        })
        ->delete();

    $this->info("Deleted {$deleted} old platform admin OTP challenge(s).");
})->purpose('Delete old platform admin OTP challenges');

Schedule::command('platform-admin-otp:prune')->daily();

Artisan::command('financial:annual-interest-settlement', function (AnnualInterestSettlementService $settlements) {
    $stats = $settlements->runDueSettlements();

    $this->info(sprintf(
        'Annual interest settlement: %d shops checked, %d customer runs completed, %d failed, %d skipped.',
        $stats['shops'],
        $stats['completed'],
        $stats['failed'],
        $stats['skipped'],
    ));

    return $stats['failed'] > 0 ? 1 : 0;
})->purpose('Post annual interest settlements after the Shop-local settlement day has closed');

Schedule::command('financial:annual-interest-settlement')->everyMinute()->withoutOverlapping();

Artisan::command('subscriptions:expire', function () {
    $expired = 0;
    $gracePeriodDays = (int) config('subscriptions.grace_period_days', 3);

    if ($gracePeriodDays < 0) {
        $this->error('Subscription grace period configuration is invalid.');

        return 1;
    }

    DB::table('subscriptions')
        ->whereIn('status', ['trial', 'active'])
        ->orderBy('id')
        ->chunkById(100, function ($subscriptions) use (&$expired, $gracePeriodDays): void {
            foreach ($subscriptions as $subscription) {
                $shop = DB::table('shops')->where('id', $subscription->shop_id)->first(['timezone']);

                if ($shop === null) {
                    continue;
                }

                $timezone = $shop->timezone ?: config('app.timezone');
                $baseExpiry = $subscription->grace_ends_at
                    ?: $subscription->trial_ends_at
                    ?: $subscription->ends_at;

                if ($baseExpiry === null) {
                    continue;
                }

                $graceEndsAt = Carbon::parse($baseExpiry, 'UTC')->timezone($timezone);

                if ($subscription->grace_ends_at === null) {
                    $graceEndsAt->addDays($gracePeriodDays);
                }

                if ($graceEndsAt->greaterThan(now($timezone))) {
                    continue;
                }

                $updated = DB::table('subscriptions')
                    ->where('id', $subscription->id)
                    ->whereIn('status', ['trial', 'active'])
                    ->update([
                        'status' => 'expired',
                        'updated_at' => now('UTC'),
                    ]);

                $expired += $updated;
            }
        });

    $this->info("Expired {$expired} subscription(s).");
})->purpose('Mark subscriptions expired after their grace period');

Schedule::command('subscriptions:expire')->everyMinute()->withoutOverlapping();
