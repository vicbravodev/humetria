<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Exceptions;

use App\Modules\Surveys\Enums\UnavailableReason;
use RuntimeException;

/** An application that does not take this answer now, and why: nothing was stored. */
final class ApplicationUnavailable extends RuntimeException
{
    public function __construct(public readonly UnavailableReason $reason)
    {
        parent::__construct("The application is unavailable: {$reason->value}.");
    }
}
