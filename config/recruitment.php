<?php

declare(strict_types=1);

return [
    /*
    | Google's Indexing API: told when a public vacancy opens (URL_UPDATED) and when it pauses or closes (URL_DELETED), so
    | Google for Jobs adds and drops it within minutes instead of on its next crawl. The value is the whole JSON key of a
    | service account that is an owner of the site's Search Console property (without it Google answers 403). Empty, nothing
    | is sent: a paused or closed vacancy still answers 410 and Google notices on its next visit.
    */
    'google_indexing' => [
        'credentials_json' => env('RECRUITMENT_GOOGLE_INDEXING_CREDENTIALS'),
    ],

    /*
    | The public careers pages (/empleos/{company}), per keyed hash of the address (AddressKey).
    */
    'rate_limits' => [
        'views_per_hour' => (int) env('RECRUITMENT_CAREERS_VIEWS_PER_HOUR', 300),
        // Applications: a few per hour and per day from one address, so a bot cannot fill the company's candidates.
        'applications_per_hour' => (int) env('RECRUITMENT_APPLICATIONS_PER_HOUR', 10),
        'applications_per_day' => (int) env('RECRUITMENT_APPLICATIONS_PER_DAY', 20),
        // Asking for a new personal link: per address and per email (only its hash names the counter).
        'link_requests_per_hour' => 10,
        'link_requests_per_email_per_hour' => 5,
        // The AI of support in the panel (analyze, draft, propose, assess), per person: a press HR makes, never automatic.
        'ai_per_hour' => (int) env('RECRUITMENT_AI_PER_HOUR', 60),
    ],

    /*
    | The candidate's personal link (CandidateLinks): good once for 7 days, it opens a cookie of an hour that only the
    | addresses of their status (/empleos/{company}/seguimiento) receive.
    */
    'candidate_link' => ['days' => 7, 'cookie_minutes' => 60],

    /*
    | An ARCO request is answered within these natural days of its arrival (LFPDPPP art. 32 says 20 days and the research
    | (§8) leaves open whether they are working days: the shorter reading never misses the deadline).
    */
    'data_request_days' => 20,

    /*
    | The signed ticket of the application form, in place of the session's forgery token (ApplicationTicket): sent sooner
    | than a person could fill the form, or a day after the page opened, it is refused. A day, not two hours as the
    | complaints channel: a candidate leaves the page open and comes back to it.
    */
    'ticket' => ['min_seconds' => 3, 'max_seconds' => 86400],
];
