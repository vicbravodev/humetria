<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\AiAssessment;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An assessment of an application of its company with no requirement read.
 *
 * @extends Factory<AiAssessment>
 */
final class AiAssessmentFactory extends Factory
{
    protected $model = AiAssessment::class;

    /**
     * @return array<model-property<AiAssessment>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'application_id' => fn (array $attributes) => ApplicationFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'model' => 'claude-test',
            'requested_by_user_id' => UserFactory::new(),
            'verdicts' => [],
            'met_count' => 0,
            'criteria_count' => 0,
        ];
    }
}
