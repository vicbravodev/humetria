<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Exceptions;

use App\Modules\Conversations\Enums\SendRefusal;
use RuntimeException;

/** A send the rules refuse: nothing was written and nothing went out. Its message is the refusal's label, safe to show. */
final class CannotSend extends RuntimeException
{
    public function __construct(public readonly SendRefusal $refusal)
    {
        parent::__construct($refusal->label());
    }
}
