<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\QuestionType;
use App\Modules\Recruitment\Models\VacancyQuestion;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A yes/no question of a vacancy of its company that rejects nobody.
 *
 * @extends Factory<VacancyQuestion>
 */
final class VacancyQuestionFactory extends Factory
{
    protected $model = VacancyQuestion::class;

    /**
     * @return array<model-property<VacancyQuestion>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'vacancy_id' => fn (array $attributes) => VacancyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'text' => '¿Puede trabajar en turno nocturno?',
            'type' => QuestionType::YesNo,
            'knockout' => false,
            'position' => 0,
        ];
    }
}
