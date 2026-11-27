<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use Illuminate\Support\Facades\DB;

/**
 * The lock of one request, until the transaction ends: of two answers at once (two managers, two accountants, a manager and
 * the routine that moves the step up) the second waits and then finds it answered.
 */
final class RequestLock
{
    public static function of(string $requestId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["expenses:request:{$requestId}"]);
    }
}
