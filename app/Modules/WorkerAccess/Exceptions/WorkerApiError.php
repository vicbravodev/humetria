<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Exceptions;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A refusal of the app's API (contract `docs/api/registro-e-inicio.md`): a fixed code the app knows, and its HTTP status.
 * An HttpException: an expected answer, never reported.
 */
final class WorkerApiError extends HttpException
{
    public function __construct(public readonly string $errorCode, public readonly int $status)
    {
        parent::__construct($status, $errorCode);
    }

    public function render(): JsonResponse
    {
        return response()->json(['code' => $this->errorCode], $this->status);
    }
}
