<?php

declare(strict_types=1);

namespace Database\Factories\Leave;

use App\Modules\Leave\Models\LeaveStartDateReview;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A start date of a person of its own company that changed after their periods were granted, waiting for RH.
 *
 * @extends Factory<LeaveStartDateReview>
 */
final class LeaveStartDateReviewFactory extends Factory
{
    protected $model = LeaveStartDateReview::class;

    /**
     * @return array<model-property<LeaveStartDateReview>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'start_on' => '2019-06-01',
        ];
    }
}
