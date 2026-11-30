<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\HiringManager;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A person of its company enabled as hiring manager.
 *
 * @extends Factory<HiringManager>
 */
final class HiringManagerFactory extends Factory
{
    protected $model = HiringManager::class;

    /**
     * @return array<model-property<HiringManager>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'enabled_by_user_id' => UserFactory::new(),
            'enabled_at' => now(),
        ];
    }
}
