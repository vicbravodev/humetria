<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Data\SignupApproval;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\SignupApprover;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\WorkerAccess\Contracts\WorkerInvitations;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * RH approves several signup requests at once: each becomes an employee with the area of its link and the job and sex the
 * person wrote, and their invitations are queued. Only those that need nothing from RH: whatever changed since the list
 * was opened (decided, a notice, an email someone took, a center no longer in use) is left for one by one, and counted.
 * All or none when the plan has fewer seats left than chosen.
 */
final readonly class ApproveSignupRequests
{
    public function __construct(private SignupApprover $approver, private CompanyLimits $limits, private WorkerInvitations $invitations) {}

    /**
     * @param  list<string>  $ids
     * @param  int  $by  the RH user who approves.
     * @return array{approved: int, queued: int, unreachable: int, skipped: int}
     *
     * @throws ValidationException when the plan has no seats for all of them.
     */
    public function handle(array $ids, int $by): array
    {
        try {
            $employees = DB::transaction(fn (): array => $this->approve($ids, $by));
        } catch (UniqueConstraintViolationException) {
            // Someone took an email or a number between the check and the insert: nothing was approved.
            throw ValidationException::withMessages(['request_ids' => 'Una de estas solicitudes cambió mientras la aprobabas. Vuelve a intentarlo.']);
        }

        // Queued once the people exist for good: a mail that fails must not undo the approvals.
        $sent = $this->invitations->queue(array_map(fn (Employee $employee): string => $employee->id, $employees), $by);
        $done = ['approved' => count($employees), ...$sent, 'skipped' => count($ids) - count($employees)];
        Log::info('signup_request.approved_many', $done);

        return $done;
    }

    /**
     * @param  list<string>  $ids
     * @return list<Employee>
     */
    private function approve(array $ids, int $by): array
    {
        $ready = SignupRequest::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->with('link.area')->get()
            ->filter(fn (SignupRequest $signup): bool => $signup->batchable() && $this->approver->problem($signup) === null);
        $this->limits->ensureRoom(CompanyLimits::SEATS, $ready->count(), 'seats');
        $employees = [];

        foreach ($ready as $signup) {
            try {
                $employees[] = $this->approver->approve($signup, new SignupApproval(area: $signup->link?->area->name ?? '', jobTitle: $signup->job_title ?? '', gender: $signup->gender), $by);
            } catch (ValidationException) {
                // Two of the batch with the same email: the first one is approved, the other is left for one by one.
                continue;
            }
        }

        return $employees;
    }
}
