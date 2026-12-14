<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use Illuminate\Support\Facades\DB;

/**
 * The lock of one request, until the transaction ends: of two answers at once (two managers, two accountants, a manager and
 * the routine that moves the step up) the second waits and then finds it answered. Its keys are two integers, the first
 * one only the locks of a request use, so it never meets the lock of a person or of a receipt (plan «Por enviar», §4).
 *
 * Locks are always taken in this order, or two actions in another one wait on each other: the person (PersonLock), then
 * the request, then the receipts (ReceiptLock).
 */
final class RequestLock
{
    /** Takes the lock of one key: also what the probe of the tests holds. */
    public const string TAKE = "select pg_advisory_xact_lock(hashtext('expenses:request'), hashtext(?))";

    public static function of(string $requestId): void
    {
        DB::select(self::TAKE, [self::key($requestId)]);
    }

    public static function key(string $requestId): string
    {
        return $requestId;
    }
}
