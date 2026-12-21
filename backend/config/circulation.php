<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Circulation Policy Defaults (RF2.1 / RF2.2 / US3-03)
    |--------------------------------------------------------------------------
    |
    | Configurable defaults for loan checkout duration (calendar days),
    | maximum simultaneous active loans per borrower, and the suspension
    | multiplier (suspension days per overdue day on late returns).
    |
    */
    'default_loan_days' => (int) env('CIRCULATION_LOAN_DAYS', 14),

    'max_active_loans' => (int) env('CIRCULATION_MAX_ACTIVE_LOANS', 5),

    'overdue_suspension_multiplier' => (int) env('CIRCULATION_OVERDUE_SUSPENSION_MULTIPLIER', 1),

    'reservation_hold_hours' => (int) env('CIRCULATION_RESERVATION_HOLD_HOURS', 48),

    'max_active_reservations' => (int) env('CIRCULATION_MAX_ACTIVE_RESERVATIONS', 5),
];
