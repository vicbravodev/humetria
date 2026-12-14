<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Exceptions;

use RuntimeException;

/**
 * Expenses that cannot be sent, every one of them at once (plan «Por enviar», §3): each by its id with the reason as a key,
 * which each screen says in its own words, so the person fixes them all before sending again. RequestRefused stays for a
 * refusal of the whole request, which stops at the first.
 */
final class DraftsRefused extends RuntimeException
{
    /** @param  non-empty-list<array{id: string, reason: string}>  $refusals  in the order the expenses go in the request */
    public function __construct(public readonly array $refusals)
    {
        parent::__construct('Some expenses could not be sent.');
    }
}
