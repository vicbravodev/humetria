<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\VacancyInterviewer;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A member of the panel who interviews for a vacancy of its company.
 *
 * @extends Factory<VacancyInterviewer>
 */
final class VacancyInterviewerFactory extends Factory
{
    protected $model = VacancyInterviewer::class;

    /**
     * @return array<model-property<VacancyInterviewer>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'vacancy_id' => fn (array $attributes) => VacancyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'interviewer_key' => fn () => 'user:'.UserFactory::new()->createOne()->id,
        ];
    }
}
