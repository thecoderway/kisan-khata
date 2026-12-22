<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Shop subscription defaults
    |--------------------------------------------------------------------------
    |
    | The initial trial is measured in calendar months, not a fixed number
    | of days, so a three-month trial ends on the corresponding calendar date.
    |
    */
    'trial_duration_months' => (int) env('SUBSCRIPTION_TRIAL_DURATION_MONTHS', 3),

    'grace_period_days' => (int) env('SUBSCRIPTION_GRACE_PERIOD_DAYS', 3),
];
