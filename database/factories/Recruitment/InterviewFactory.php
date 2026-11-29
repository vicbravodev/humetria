<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Interview;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A one-hour interview tomorrow of an application of its company, in the stage the application is in.
 *
 * @extends Factory<Interview>
 */
final class InterviewFactory extends Factory
{
    protected $model = Interview::class;

    /**
     * @return array<model-property<Interview>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'application_id' => fn (array $attributes) => ApplicationFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'pipeline_stage_id' => fn (array $attributes) => Application::query()->withoutGlobalScopes()->whereKey($attributes['application_id'])->value('pipeline_stage_id'),
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'sequence' => 0,
        ];
    }
}
