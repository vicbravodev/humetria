<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\RequisitionApproval;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The first step, still undecided, of a requisition of its company.
 *
 * @extends Factory<RequisitionApproval>
 */
final class RequisitionApprovalFactory extends Factory
{
    protected $model = RequisitionApproval::class;

    /**
     * @return array<model-property<RequisitionApproval>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'requisition_id' => fn (array $attributes) => RequisitionFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'approver_user_id' => UserFactory::new(),
            'step' => 1,
        ];
    }
}
