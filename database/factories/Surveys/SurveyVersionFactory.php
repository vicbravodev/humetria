<?php

declare(strict_types=1);

namespace Database\Factories\Surveys;

use App\Modules\Surveys\Models\SurveyVersion;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The first version of a survey of the same company, still editable, with an empty definition.
 *
 * @extends Factory<SurveyVersion>
 */
final class SurveyVersionFactory extends Factory
{
    protected $model = SurveyVersion::class;

    /**
     * @return array<model-property<SurveyVersion>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'survey_id' => fn (array $attributes) => SurveyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'number' => 1,
            'definition' => ['sections' => [], 'fields' => []],
        ];
    }

    public function frozen(): self
    {
        return $this->state(['frozen_at' => now()]);
    }
}
