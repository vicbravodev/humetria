<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Models\ExpenseRequest;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An advance of $4,200 a person of its own company asked for on Monday 2 November 2026, for a trip from Monday 9 to Wednesday
 * 11 November, waiting for a manager of the company at the first of one level.
 *
 * @extends Factory<ExpenseRequest>
 */
final class ExpenseRequestFactory extends Factory
{
    protected $model = ExpenseRequest::class;

    /** The statuses an advance reaches only after its money was given. */
    private const array AFTER_RELEASE = [RequestStatus::Released, RequestStatus::InReview, RequestStatus::Settled];

    /**
     * @return array<model-property<ExpenseRequest>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'kind' => RequestKind::Advance,
            'status' => RequestStatus::AwaitingManager,
            'reason' => 'Visita a la planta de Monterrey',
            'starts_on' => '2026-11-09',
            'ends_on' => '2026-11-11',
            'amount_cents' => 4_200_00,
            'required_levels' => 1,
            'current_level' => 1,
            'approver_employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'step_started_on' => '2026-11-02',
        ];
    }

    /** A reimbursement: its money is never released ahead. */
    public function reimbursement(): self
    {
        return $this->state(['kind' => RequestKind::Reimbursement, 'released_cents' => null, 'released_at' => null, 'proof_due_on' => null]);
    }

    /**
     * In `$status`, with what that status needs: the manager who has it, or the money of an advance given on Thursday 5
     * November and due to be proven by Wednesday 25, or the day it was settled (paid, or proven to the cent) or cancelled.
     */
    public function status(RequestStatus $status): self
    {
        return $this->state(function (array $attributes) use ($status): array {
            $advance = ! in_array($attributes['kind'] ?? null, [RequestKind::Reimbursement, RequestKind::Reimbursement->value], true);
            $released = $advance && in_array($status, self::AFTER_RELEASE, true);

            return [
                'status' => $status,
                'approver_employee_id' => $status === RequestStatus::AwaitingManager ? $attributes['approver_employee_id'] : null,
                'released_cents' => $released ? $attributes['amount_cents'] : null,
                'released_at' => $released ? '2026-11-05 18:00:00' : null,
                'proof_due_on' => $released ? '2026-11-25' : null,
                'settled_at' => $status === RequestStatus::Settled ? '2026-11-20 18:00:00' : null,
                'settled_by' => $status === RequestStatus::Settled ? ($advance ? SettledBy::Proven : SettledBy::Paid) : null,
                'cancelled_at' => $status === RequestStatus::Cancelled ? '2026-11-03 18:00:00' : null,
            ];
        });
    }
}
