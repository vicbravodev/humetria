<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Enums;

/** How people reach an application: a personal link for each person of the roster, or one open link (and its QR) for anyone. */
enum EntryChannel: string
{
    case Roster = 'roster';
    case OpenLink = 'open_link';
}
