<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use Illuminate\Support\Facades\DB;

/**
 * The lock of a receipt of a company (the UUID of its invoice, or the fingerprint of a ticket), until the transaction ends:
 * whoever checks that nobody holds it, in a line or in an expense kept to ask for later, and then keeps it, takes it first,
 * so two at once never both pass that check (plan «Por enviar», §4). Its keys are two integers, the first one only receipts
 * use, so it never meets the lock of a person or of a request (each with a first integer of its own).
 *
 * Locks are always taken in this order, or two actions in another one wait on each other: the person (PersonLock), then
 * the request (RequestLock), then the receipts, ordered by their key (keysInOrder).
 */
final class ReceiptLock
{
    /** Takes the lock of one key: also what the probe of the tests holds. */
    public const string TAKE = "select pg_advisory_xact_lock(hashtext('expenses:receipt'), hashtext(?))";

    /** Takes the lock of each receipt given (none for a null), in the order of their keys. */
    public static function of(string $tenantId, ?string ...$receipts): void
    {
        foreach (self::keysInOrder($tenantId, $receipts) as $key) {
            DB::select(self::TAKE, [$key]);
        }
    }

    /**
     * The key of each receipt of the company, once and in order; an invoice's UUID is the same whatever its case.
     *
     * @param  array<?string>  $receipts
     * @return list<string>
     */
    public static function keysInOrder(string $tenantId, array $receipts): array
    {
        $keys = array_unique(array_map(
            fn (string $receipt): string => $tenantId.':'.strtolower($receipt),
            array_filter($receipts, fn (?string $receipt): bool => $receipt !== null),
        ));
        sort($keys, SORT_STRING);

        return $keys;
    }
}
