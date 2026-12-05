<?php

declare(strict_types=1);

/*
| Signatures: the acta of each signed document (spec «Firma por documento»).
*/
return [

    /*
    | Seconds a signature begun (the document, the name and the stroke frozen, the key's challenge given) waits to be
    | completed.
    */
    'pending_seconds' => (int) env('SIGNATURES_PENDING_SECONDS', 60),

    /*
    | Seconds without a touch after which the center's tablet forgets the person and asks for a badge again (spec §10).
    */
    'tablet_idle_seconds' => (int) env('SIGNATURES_TABLET_IDLE_SECONDS', 60),

    /*
    | Seconds each ticket of the tablet's steps lives once the badge and its PIN were verified: the time to read a long
    | document before signing it. The screen still closes after `tablet_idle_seconds` without a touch.
    */
    'tablet_reading_seconds' => (int) env('SIGNATURES_TABLET_READING_SECONDS', 600),

];
