<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\InterviewInterviewer;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A member of the panel in an interview of its company.
 *
 * @extends Factory<InterviewInterviewer>
 */
final class InterviewInterviewerFactory extends Factory
{
    protected $model = InterviewInterviewer::class;

    /**
     * @return array<model-property<InterviewInterviewer>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'interview_id' => fn (array $attributes) => InterviewFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'interviewer_key' => fn () => 'user:'.UserFactory::new()->createOne()->id,
        ];
    }
}
