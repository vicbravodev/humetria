<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Data\SignupApproval;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\SignupApproved;
use App\Modules\Organization\Support\SignupApprover;
use App\Modules\WorkerAccess\Contracts\WorkerInvitations;
use App\Modules\WorkerAccess\Data\InvitationOutcome;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * RH approves a signup request: the person becomes an employee with what they sent (name, contact, center) and what RH
 * completed, and gets the invitation to their portal. Once: a request already decided is left as it is (null). Never someone
 * the company has by that email, even one who left: RH rejects the request, or reactivates the person from Empleados.
 */
final readonly class ApproveSignupRequest
{
    public function __construct(private SignupApprover $approver, private WorkerInvitations $invitations) {}

    /**
     * @param  int  $by  the RH user who approves.
     *
     * @throws ValidationException when the center is no longer in use, the email is someone's, or the plan has no seat left.
     */
    public function handle(SignupRequest $signup, SignupApproval $data, int $by): ?SignupApproved
    {
        try {
            $employee = DB::transaction(fn (): ?Employee => $this->approve($signup->id, $data, $by));
        } catch (UniqueConstraintViolationException) {
            // Someone took that email or number between the check and the insert.
            throw ValidationException::withMessages(['email' => SignupApprover::TAKEN]);
        }

        if ($employee === null) {
            return null;
        }

        // Sent once the person exists for good: a mail that fails must not undo the approval.
        $approved = $this->invite($signup->id, $employee, $by);
        Log::info('signup_request.approved', ['signup_request_id' => $signup->id, 'employee_id' => $employee->id, 'invitation' => $approved->invitation]);

        return $approved;
    }

    private function approve(string $id, SignupApproval $data, int $by): ?Employee
    {
        $signup = SignupRequest::query()->lockForUpdate()->find($id);

        if ($signup === null || $signup->status !== SignupRequestStatus::Pending) {
            return null;
        }

        return $this->approver->approve($signup, $data, $by);
    }

    private function invite(string $signupId, Employee $employee, int $by): SignupApproved
    {
        try {
            $outcome = $this->invitations->send($employee->id, $by);
        } catch (Throwable) {
            // Only ids: the reason may carry the address.
            Log::warning('signup_request.invitation_failed', ['signup_request_id' => $signupId, 'employee_id' => $employee->id]);

            return new SignupApproved($employee->id, $employee->name ?? '', SignupApproved::FAILED);
        }

        return match (true) {
            $outcome->status === InvitationOutcome::SENT => new SignupApproved($employee->id, $employee->name ?? '', SignupApproved::SENT),
            $outcome->url !== null => new SignupApproved($employee->id, $employee->name ?? '', SignupApproved::HAND_OVER, $outcome->url, $outcome->code, $outcome->expiresAt),
            default => new SignupApproved($employee->id, $employee->name ?? '', SignupApproved::FAILED),
        };
    }
}
