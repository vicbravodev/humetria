<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\InterviewKit;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The kit of a stage of its company.
 *
 * @extends Factory<InterviewKit>
 */
final class InterviewKitFactory extends Factory
{
    protected $model = InterviewKit::class;

    /**
     * @return array<model-property<InterviewKit>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'pipeline_stage_id' => fn (array $attributes) => PipelineStageFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
        ];
    }
}
