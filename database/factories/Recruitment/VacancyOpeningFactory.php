<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\VacancyOpening;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open opening of a vacancy of its company.
 *
 * @extends Factory<VacancyOpening>
 */
final class VacancyOpeningFactory extends Factory
{
    protected $model = VacancyOpening::class;

    /**
     * @return array<model-property<VacancyOpening>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'vacancy_id' => fn (array $attributes) => VacancyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'status' => 'open',
        ];
    }
}
