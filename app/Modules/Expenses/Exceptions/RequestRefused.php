<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Exceptions;

use RuntimeException;

/**
 * A request that cannot be made, with the reason as a key: each screen says it in its own words. A refusal of one line
 * (its receipt) says which, counted from 0 in the order the lines came.
 */
final class RequestRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?int $lineIndex = null)
    {
        parent::__construct("The expense request was refused: {$reason}.");
    }
}
