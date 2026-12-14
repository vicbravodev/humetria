<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;

/**
 * Opens a request, apart from its lines (diseño §5.1): it is born with the first manager of the person's chain who can
 * take it, with the levels of the company frozen for its total (one more above the threshold); with nobody, with
 * accounting (an advance to be released, a reimbursement to be reviewed). Whoever has it is told only once it is saved.
 * The reason never reaches the logs.
 */
final readonly class RequestOpener
{
    public function __construct(
        private CurrentTenant $tenant,
        private ApprovalChain $chain,
        private ExpenseNotifier $notifier,
    ) {}

    /** Meant inside the transaction that saves its lines, under the person's lock. */
    public function open(
        RequestKind $kind,
        string $employeeId,
        string $reason,
        ?string $projectId,
        CarbonImmutable $startsOn,
        CarbonImmutable $endsOn,
        int $amountCents,
        CarbonImmutable $today,
    ): ExpenseRequest {
        $approver = $this->chain->nextFrom($employeeId, null, $today);

        return ExpenseRequest::query()->create([
            'tenant_id' => $this->tenant->id(),
            'employee_id' => $employeeId,
            'kind' => $kind,
            'status' => $approver === null ? RequestStatus::withAccounting($kind) : RequestStatus::AwaitingManager,
            'reason' => trim($reason),
            'project_id' => $projectId,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
            'amount_cents' => $amountCents,
            'required_levels' => $this->chain->for($employeeId, $amountCents)->levels,
            'current_level' => 1,
            'approver_employee_id' => $approver,
            'step_started_on' => $today->toDateString(),
        ]);
    }

    /** Once the request is committed, whoever has it is told. The action that opened it writes its own log line. */
    public function announce(ExpenseRequest $request): void
    {
        $this->notifier->moved($request);
    }
}
