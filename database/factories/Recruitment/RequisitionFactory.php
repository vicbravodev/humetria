<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Requisition;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\Tenancy\WorkCenterFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A requisition waiting for approval: a new opening asked by a person of its company for a center of it.
 *
 * @extends Factory<Requisition>
 */
final class RequisitionFactory extends Factory
{
    protected $model = Requisition::class;

    /**
     * @return array<model-property<Requisition>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'requested_by_employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'job_title' => 'Operador de producción',
            'job_category' => null,
            'job_level' => null,
            'work_center_id' => fn (array $attributes) => WorkCenterFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'area' => null,
            'openings_count' => 1,
            'reason' => 'new',
            'salary_min_cents' => 1_200_000,
            'salary_max_cents' => 1_500_000,
            'salary_unit' => 'MONTH',
            'justification' => 'Crece la línea de ensamble.',
            'status' => RequisitionStatus::Pending,
        ];
    }

    public function approved(): self
    {
        return $this->state(['status' => RequisitionStatus::Approved, 'decided_at' => now()]);
    }
}
