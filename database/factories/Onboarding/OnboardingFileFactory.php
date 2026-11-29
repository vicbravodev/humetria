<?php

declare(strict_types=1);

namespace Database\Factories\Onboarding;

use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\OnboardingFile;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The file of a new person of its company, still collecting documents.
 *
 * @extends Factory<OnboardingFile>
 */
final class OnboardingFileFactory extends Factory
{
    protected $model = OnboardingFile::class;

    /**
     * @return array<model-property<OnboardingFile>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'status' => FileStatus::Collecting,
        ];
    }

    public function complete(): self
    {
        return $this->state(['status' => FileStatus::Complete, 'completed_at' => now()]);
    }
}
