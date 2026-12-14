<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Closes the review of a request once accounting accepted every receipt of what was spent (diseño §5.4): a reimbursement is
 * approved, to be paid; an advance is settled (diseño §5.1). What was proven is set against what was given: with something
 * left over, the advance waits (approved) for accounting to confirm its return; what is missing is asked for as a reimbursement tied to the advance, which goes through its
 * managers with the threshold set against the advance and the shortfall together (so splitting it never avoids the extra
 * level), and is approved once they are done, its receipts already accepted. The caller holds the request locked: of two
 * that accept its last receipts, only one closes it.
 */
final readonly class ProofClosing
{
    public function __construct(private ExpenseNotifier $notifier, private ApprovalChain $chain) {}

    public function closeIfDone(ExpenseRequest $request): void
    {
        $statuses = ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Actual)->pluck('status');

        if ($request->status !== RequestStatus::InReview || $statuses->isEmpty() || $statuses->contains(fn (LineStatus $status): bool => $status !== LineStatus::Accepted)) {
            return;
        }

        if ($request->kind === RequestKind::Reimbursement) {
            $request->update(['status' => RequestStatus::Approved]);
            Log::info('expenses.reimbursement_approved', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'amount_cents' => $request->amount_cents, 'paid_cents' => self::toPay($request)]);
            $this->notifier->moved($request);

            return;
        }

        $this->settle($request);
    }

    /**
     * What accounting accepted of what the person spent, each receipt for what it recognized of it: a rejected one never
     * counts, nor what the company paid with its card or its wallet (C-27), never owed to the person.
     */
    public static function proven(string $requestId): int
    {
        return array_sum(ExpenseLine::query()->where('request_id', $requestId)->where('phase', LinePhase::Actual)->where('status', LineStatus::Accepted)->where('paid_with', PaidWith::Own)->get(['amount_cents', 'accepted_cents'])
            ->map(fn (ExpenseLine $line): int => $line->recognizedCents())->all());
    }

    /**
     * What is paid of a reimbursement: what it asked for, less what was left to the person of each receipt accepted up to
     * its cap. The reimbursement of a shortfall has no receipts of its own: all of it.
     */
    public static function toPay(ExpenseRequest $reimbursement): int
    {
        $left = ExpenseLine::query()->where('request_id', $reimbursement->id)->whereNotNull('accepted_cents')->get(['amount_cents', 'accepted_cents'])
            ->map(fn (ExpenseLine $line): int => $line->amount_cents - $line->recognizedCents())->all();

        return $reimbursement->amount_cents - array_sum($left);
    }

    /**
     * Sets what was accepted against what was given: settled, with the reimbursement of what is missing, or approved to wait
     * for the return of what was left over. Also how a given advance closes when the person cancels it (CancelRequest).
     */
    public function settle(ExpenseRequest $advance): void
    {
        $proven = self::proven($advance->id);
        $given = $advance->released_cents ?? 0;
        $child = $proven > $given ? $this->shortfall($advance, $given, $proven - $given) : null;

        // What was left over is owed: the advance waits for accounting to confirm its return (ConfirmReturn).
        $advance->update($given > $proven ? ['status' => RequestStatus::Approved] : ['status' => RequestStatus::Settled, 'settled_at' => now(), 'settled_by' => SettledBy::Proven]);

        $this->notifier->moved($advance);
        Log::info('expenses.advance_proven', ['request_id' => $advance->id, 'employee_id' => $advance->employee_id, 'status' => $advance->status->value, 'released_cents' => $given, 'proven_cents' => $proven, 'shortfall_request_id' => $child?->id]);
    }

    /** What is left over of an advance once its proof was accepted: what the person owes. */
    public static function owed(ExpenseRequest $advance): int
    {
        return max(0, ($advance->released_cents ?? 0) - self::proven($advance->id));
    }

    /** The reimbursement of what the advance did not cover, with the first manager of the chain, or approved with nobody. */
    private function shortfall(ExpenseRequest $advance, int $given, int $missing): ExpenseRequest
    {
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay();
        $approver = $this->chain->nextFrom($advance->employee_id, null, $today);

        $child = ExpenseRequest::query()->create([
            'tenant_id' => $advance->tenant_id,
            'employee_id' => $advance->employee_id,
            'kind' => RequestKind::Reimbursement,
            'status' => $approver === null ? RequestStatus::Approved : RequestStatus::AwaitingManager,
            'reason' => $advance->reason,
            'project_id' => $advance->project_id,
            'starts_on' => $advance->starts_on->toDateString(),
            'ends_on' => $advance->ends_on->toDateString(),
            'amount_cents' => $missing,
            'required_levels' => $this->chain->for($advance->employee_id, $given + $missing)->levels,
            'current_level' => 1,
            'approver_employee_id' => $approver,
            'step_started_on' => $today->toDateString(),
            'parent_request_id' => $advance->id,
        ]);
        $this->notifier->moved($child);

        return $child;
    }
}
