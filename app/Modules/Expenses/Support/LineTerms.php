<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Enums\PaidWith;

/**
 * Whether an expense goes past the policy, and whether the person must say why (C-17): one rule for an expense kept to ask
 * for later and for a line of a request, when it is kept and again when it is sent, recalculated each time, never added to
 * the mark it had. Past the cap of its category; with a ticket (a receipt that is no invoice), also past the cap of one
 * receipt without invoice, or taking its request past what it may add up without one, `$restCents` being what goes before it
 * without invoice in its request, in the order spent_on, created_at, id. What still waits for its receipt is held only to
 * its category (nobody knows yet whether an invoice comes), and its why is asked once it has the receipt (P14). What the
 * company wallet paid has no invoice of each load and is never held to the caps without one (C-27).
 */
final class LineTerms
{
    /** @return array{exceeds: bool, needsWhy: bool} */
    public static function flags(PolicyTerms $terms, LineFacts $facts, int $restCents): array
    {
        $exceeds = $terms->exceeds($facts->categoryId, $facts->amountCents, self::counted($facts) > 0, $restCents);

        return ['exceeds' => $exceeds, 'needsWhy' => $exceeds && $facts->hasReceipt];
    }

    /** What the expense adds to what its request goes without invoice: all of a ticket, nothing of anything else. */
    public static function counted(LineFacts $facts): int
    {
        return $facts->hasReceipt && ! $facts->invoiced && $facts->paidWith !== PaidWith::CompanyWallet ? $facts->amountCents : 0;
    }
}
