<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Support\Mxn;

/**
 * The money of an advance once it was given (plan §8): what was given, what the person proved of it with their own money
 * or the advance (what the company paid never used it, C-27; a rejected receipt proves nothing; one accepted up to its cap,
 * that much; while it is proven or reviewed, what waits for accounting too, and once closed only what it accepted, as
 * ProofClosing counts it), what is left to prove, and how it ended as ProofClosing closed it: what to return, what is paid
 * back (the reimbursement of what it did not cover), or proven to the cent. Read from the lines the page already has.
 */
final class AdvanceBalance
{
    /**
     * Null of a reimbursement, or of an advance whose money was not given.
     *
     * @param  list<array{phase: string, status: string, amount: string, accepted: string|null, paidWith: string}>  $lines  of the request (PortalPages::linesOf)
     * @return array{released: string, proven: string, left: string, outcome: 'return'|'pay'|'exact'|null, outcomeAmount: string|null, shortfallId: string|null}|null
     */
    public static function of(ExpenseRequest $request, array $lines): ?array
    {
        if ($request->kind !== RequestKind::Advance || $request->released_cents === null) {
            return null;
        }

        $given = $request->released_cents;
        $open = in_array($request->status, [RequestStatus::Released, RequestStatus::InReview], true);
        $counted = $open ? [LineStatus::Pending->value, LineStatus::Accepted->value] : [LineStatus::Accepted->value];
        $proven = array_sum(array_map(
            fn (array $line): int => $line['phase'] === LinePhase::Actual->value && $line['paidWith'] === PaidWith::Own->value && in_array($line['status'], $counted, true)
                ? Pesos::toCents($line['accepted'] ?? $line['amount']) ?? 0
                : 0,
            $lines,
        ));
        // Only a settled advance has one: what it did not cover, paid back.
        $shortfall = $request->status === RequestStatus::Settled ? ExpenseRequest::query()->where('parent_request_id', $request->id)->first(['id', 'amount_cents']) : null;

        [$outcome, $cents] = match (true) {
            $request->status === RequestStatus::Approved => ['return', ProofClosing::owed($request)],
            $shortfall !== null => ['pay', $shortfall->amount_cents],
            $request->status !== RequestStatus::Settled => [null, null],
            ($request->returned_cents ?? 0) > 0 => ['return', $request->returned_cents],
            default => ['exact', null],
        };

        return [
            'released' => Mxn::plain($given),
            'proven' => Mxn::plain($proven),
            'left' => Mxn::plain(max(0, $given - $proven)),
            'outcome' => $outcome,
            'outcomeAmount' => $cents === null ? null : Mxn::plain($cents),
            'shortfallId' => $shortfall?->id,
        ];
    }
}
