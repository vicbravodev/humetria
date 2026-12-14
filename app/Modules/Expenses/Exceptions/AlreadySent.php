<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Exceptions;

use RuntimeException;

/**
 * An expense kept to ask for later that the person already sent, or moved to an advance (plan «Por enviar», §3): its line
 * keeps its id, so a retry that comes after it says so with the request that has it, and keeps nothing again.
 */
final class AlreadySent extends RuntimeException
{
    public function __construct(public readonly string $requestId)
    {
        parent::__construct('The expense was already sent.');
    }
}
