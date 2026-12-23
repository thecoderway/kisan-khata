<?php

namespace App\Modules\Subscriptions\Application;

use App\Models\SubscriptionPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RejectSubscriptionPayment
{
    public function handle(int $paymentId, int $reviewerId, string $reason): SubscriptionPayment
    {
        return DB::transaction(function () use ($paymentId, $reviewerId, $reason): SubscriptionPayment {
            $payment = SubscriptionPayment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();

            if ($payment->status !== SubscriptionPayment::STATUS_PENDING) {
                throw ValidationException::withMessages(['payment' => 'इस भुगतान की समीक्षा पहले ही हो चुकी है।']);
            }

            $payment->forceFill([
                'status' => SubscriptionPayment::STATUS_REJECTED,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            return $payment->fresh(['shop', 'plan', 'reviewer']);
        });
    }
}
