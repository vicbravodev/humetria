<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Exceptions;

use RuntimeException;

/**
 * Someone answered, moved on or cancelled the request first: nothing was changed.
 */
final class AlreadyDecided extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Esta solicitud ya fue respondida.');
    }
}
