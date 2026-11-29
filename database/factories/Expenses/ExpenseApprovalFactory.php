<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Models\ExpenseApproval;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The first level of a request of its own company, approved by the manager who had it on Tuesday 3 November 2026.
 *
 * @extends Factory<ExpenseApproval>
 */
final class ExpenseApprovalFactory extends Factory
{
    protected $model = ExpenseApproval::class;

    /**
     * @return array<model-property<ExpenseApproval>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'request_id' => fn (array $attributes) => ExpenseRequestFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'level' => 1,
            'approver_employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'decided_by_employee_id' => fn (array $attributes) => $attributes['approver_employee_id'],
            'decision' => ApprovalDecision::Approved,
            'decided_at' => '2026-11-03 18:00:00',
        ];
    }
}
