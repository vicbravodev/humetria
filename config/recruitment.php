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
    ],
];
