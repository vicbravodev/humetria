<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseReversal;
use App\Modules\Expenses\Models\ExpenseSetting;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * What every undo of accounting shares (C-29): it is within the term of the company, and it stays as a reversal with its
 * reason, who and when, read by accounting alone, and in the audit trail and the logs by its ids only, never the reason.
 * It is internal: the person is never told, and nothing here closes or settles the request again.
 */
final readonly class UndoStep
{
    public function __construct(private RecordAudit $audit) {}

    /** @throws ValidationException when the term of the company to undo it ran out */
    public function within(CarbonImmutable $decidedAt): void
    {
        if (! UndoWindow::open($decidedAt, ExpenseSetting::forCurrent()->undo_days)) {
            throw ValidationException::withMessages(['request' => 'Ya pasó el plazo para deshacer esta decisión.']);
        }
    }

    /**
     * Why the receipts of a request can no longer be undone, or null while they can (C-29): it was paid, its return was
     * confirmed, or the advance was closed otherwise: resolved as overdue, cancelled by the person (who left it owing too,
     * with what they gave up on voided), or with a reimbursement of what was missing. Paid or returned, that is undone first.
     */
    public static function closed(ExpenseRequest $request): ?string
    {
        return match (true) {
            $request->settled_by === SettledBy::Paid => 'Primero deshaz el pago del reembolso.',
            $request->settled_by === SettledBy::Returned => 'Primero deshaz la devolución del anticipo.',
            $request->status === RequestStatus::Settled && ($request->settled_by !== SettledBy::Proven || ExpenseRequest::query()->where('parent_request_id', $request->id)->exists()),
            ExpenseLine::query()->where('request_id', $request->id)->whereNotNull('voided_at')->exists() => 'Este anticipo ya se cerró: sus comprobantes ya no se pueden deshacer.',
            default => null,
        };
    }

    /** The day of Mexico City a request reopened starts waiting again: its reminders count from it. */
    public static function today(): string
    {
        return CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString();
    }

    /**
     * The last `$decision` of accounting on the whole request that still counts, the latest by when it was decided: the one
     * a release or a rejection undoes. Null when there is none.
     */
    public function lastOfAccounting(ExpenseRequest $request, ApprovalDecision $decision): ?ExpenseApproval
    {
        return ExpenseApproval::query()
            ->where('request_id', $request->id)
            ->whereNull('level')
            ->where('decision', $decision)
            ->whereNotIn('id', ExpenseReversal::query()->select('approval_id')->whereNotNull('approval_id'))
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->first();
    }

    /** Keeps the reversal, and the audit trail by its ids. */
    public function record(ExpenseRequest $request, Decider $by, ReversalKind $kind, CarbonImmutable $decidedAt, string $reason, ?ExpenseLine $line = null, ?ExpenseApproval $approval = null): ExpenseReversal
    {
        $reversal = ExpenseReversal::query()->create([
            'tenant_id' => $request->tenant_id,
            'request_id' => $request->id,
            'kind' => $kind,
            'line_id' => $line?->id,
            'line_status' => $line?->status,
            'approval_id' => $approval?->id,
            'reason' => $reason,
            'undone_by_user_id' => $by->userId,
            'decided_at' => $decidedAt,
            'undone_at' => now(),
        ]);
        $this->audit->handle('expenses.decision_undone', $request, [...$this->ids($request, $reversal), 'by_owner' => $by->isOwner]);

        return $reversal;
    }

    /**
     * What the log of a reversal says, once its transaction committed: ids only, never the reason.
     *
     * @return array{employee_id: string, kind: string, reversal_id: string, line_id?: string, request_id: string, by_user_id: int|null, by_owner: bool}
     */
    public function logged(ExpenseRequest $request, ExpenseReversal $reversal, Decider $by): array
    {
        return [...$this->ids($request, $reversal), 'request_id' => $request->id, 'by_user_id' => $by->userId, 'by_owner' => $by->isOwner];
    }

    /**
     * @return array{employee_id: string, kind: string, reversal_id: string, line_id?: string}
     */
    private function ids(ExpenseRequest $request, ExpenseReversal $reversal): array
    {
        return [
            'employee_id' => $request->employee_id,
            'kind' => $reversal->kind->value,
            'reversal_id' => $reversal->id,
            ...($reversal->line_id !== null ? ['line_id' => $reversal->line_id] : []),
        ];
    }
}
