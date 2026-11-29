<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Models\JobCriterion;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An indispensable requirement of a vacancy of its company.
 *
 * @extends Factory<JobCriterion>
 */
final class JobCriterionFactory extends Factory
{
    protected $model = JobCriterion::class;

    /**
     * @return array<model-property<JobCriterion>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'vacancy_id' => fn (array $attributes) => VacancyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'text' => 'Dos años de experiencia en línea de ensamble.',
            'kind' => CriterionKind::Required,
            'position' => 0,
        ];
    }
}
