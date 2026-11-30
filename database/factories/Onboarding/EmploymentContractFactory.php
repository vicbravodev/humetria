<?php

declare(strict_types=1);

namespace Database\Factories\Onboarding;

use App\Modules\Onboarding\Models\EmploymentContract;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The contract data of a file, nothing captured yet.
 *
 * @extends Factory<EmploymentContract>
 */
final class EmploymentContractFactory extends Factory
{
    protected $model = EmploymentContract::class;

    /**
     * @return array<model-property<EmploymentContract>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'onboarding_file_id' => fn (array $attributes) => OnboardingFileFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
        ];
    }
}
