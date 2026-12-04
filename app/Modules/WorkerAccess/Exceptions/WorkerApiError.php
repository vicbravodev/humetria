<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Exceptions;

use RuntimeException;

/** A refusal of the app's API (contract `docs/api/registro-e-inicio.md`): a fixed code the app knows, and its HTTP status. */
final class WorkerApiError extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $status)
    {
        parent::__construct($errorCode);
    }
}
