<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Circulation Policy Defaults (RF2.1 / RF2.2)
    |--------------------------------------------------------------------------
    |
    | Configurable defaults for loan checkout duration (calendar days) and
    | the maximum number of simultaneous active loans allowed per borrower.
    |
    */
    'default_loan_days' => (int) env('CIRCULATION_LOAN_DAYS', 14),

    'max_active_loans' => (int) env('CIRCULATION_MAX_ACTIVE_LOANS', 5),
];
