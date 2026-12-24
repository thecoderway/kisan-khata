<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformSubscriptionSetting extends Model
{
    protected $fillable = [
        'default_subscription_plan_id',
        'trial_duration_unit',
        'trial_duration_value',
        'updated_by',
    ];

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function defaultPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'default_subscription_plan_id');
    }

    protected function casts(): array
    {
        return [
            'default_subscription_plan_id' => 'integer',
            'trial_duration_value' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
