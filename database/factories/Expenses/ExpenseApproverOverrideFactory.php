<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Models\ExpenseApproverOverride;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A person of its own company whose expenses another person of the company approves first.
 *
 * @extends Factory<ExpenseApproverOverride>
 */
final class ExpenseApproverOverrideFactory extends Factory
{
    protected $model = ExpenseApproverOverride::class;

    /**
     * @return array<model-property<ExpenseApproverOverride>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'approver_employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
        ];
    }
}
