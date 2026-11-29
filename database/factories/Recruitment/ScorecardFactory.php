<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Models\Scorecard;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A submitted scorecard of a member of the panel for an interview of its company.
 *
 * @extends Factory<Scorecard>
 */
final class ScorecardFactory extends Factory
{
    protected $model = Scorecard::class;

    /**
     * @return array<model-property<Scorecard>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'interview_id' => fn (array $attributes) => InterviewFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'interviewer_key' => fn () => 'user:'.UserFactory::new()->createOne()->id,
            'scores' => [],
            'recommendation' => Recommendation::Yes,
            'notes' => null,
            'submitted_at' => now(),
        ];
    }
}
