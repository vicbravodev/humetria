<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use Illuminate\Support\Facades\DB;

/**
 * The lock of one person's requests, until the transaction ends: whoever checks what the person has open before asking
 * for more takes it first, so two requests sent at once never both pass that check. Locks are always taken in this order:
 * the person, then the request (RequestLock), then the receipts (ReceiptLock).
 */
final class PersonLock
{
    public static function of(string $employeeId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["expenses:{$employeeId}"]);
    }
}
