<?php

declare(strict_types=1);

namespace Database\Factories\Surveys;

use App\Modules\Surveys\Models\IdentifiedResponse;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The answers of a person of the roster to an open application of an identified survey of the same company.
 *
 * @extends Factory<IdentifiedResponse>
 */
final class IdentifiedResponseFactory extends Factory
{
    protected $model = IdentifiedResponse::class;

    /**
     * @return array<model-property<IdentifiedResponse>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'application_id' => fn (array $attributes) => ApplicationFactory::new()->open()->state([
                'tenant_id' => $attributes['tenant_id'],
                'version_id' => SurveyVersionFactory::new()->frozen()->state([
                    'tenant_id' => $attributes['tenant_id'],
                    'survey_id' => SurveyFactory::new()->identified()->state(['tenant_id' => $attributes['tenant_id']]),
                ]),
            ]),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'respondent_name' => null,
            'answers' => ['q_course' => 4, 'q_comments' => 'Muy claro.'],
            'submitted_at' => now(),
        ];
    }

    /** Answered by open link or tablet: only the name the person wrote, no one of the roster. */
    public function named(string $name = 'Ana López'): self
    {
        return $this->state(['employee_id' => null, 'respondent_name' => $name]);
    }
}
