<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Featured quota warning threshold
    |--------------------------------------------------------------------------
    |
    | Dealer portal usage bar switches to warning color at this percentage.
    | Example: 80 means "near limit" starts at 80% usage.
    |
    */
    'featured_quota_warning_percent' => (int) env('FEATURED_QUOTA_WARNING_PERCENT', 80),
];

