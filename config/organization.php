<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Signup links (/alta/{token})
    |--------------------------------------------------------------------------
    |
    | The public form where people of a work center ask to be registered. Its signed ticket stands for the session's forgery
    | token (SignupTicket): sent sooner than a person could fill the form, or a day after the page opened, it is refused.
    | A whole plant may register from one Wi-Fi on its first day, so one address takes a shift's worth of requests; the
    | limit per link stops a bot that changes addresses.
    */

    'signup' => [
        // A request RH decided is erased this many days later (PurgeSignupRequests): an approved person lives on as an employee.
        'retention_days' => 30,
        'ticket' => ['min_seconds' => 3, 'max_seconds' => 86400],
        'rate_limits' => [
            'views_per_hour' => (int) env('SIGNUP_VIEWS_PER_HOUR', 600),
            'submissions_per_hour' => (int) env('SIGNUP_SUBMISSIONS_PER_HOUR', 60),
            'submissions_per_day' => (int) env('SIGNUP_SUBMISSIONS_PER_DAY', 300),
            'submissions_per_link_per_hour' => (int) env('SIGNUP_SUBMISSIONS_PER_LINK_PER_HOUR', 120),
        ],
    ],
];
