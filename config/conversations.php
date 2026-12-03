<?php

declare(strict_types=1);

/*
| The WhatsApp chats of the staff with whoever asked for a demo (app/Modules/Conversations).
*/

return [

    // A conversation is deleted, with its files, this many months after its last message.
    'retention_months' => 12,

    // «Retomar» goes out at most this many times without an answer, and this many hours apart.
    'resume' => [
        'max_unanswered' => 2,
        'min_gap_hours' => 72,
    ],

    // What the console uploads (Meta takes images up to 5 MB) and the largest inbound file kept.
    'upload_max_bytes' => [
        'image' => 5 * 1024 * 1024,
        'file' => 16 * 1024 * 1024,
    ],

    'inbound_max_bytes' => 100 * 1024 * 1024,

];
