<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\PipelineStage;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An active application of a candidate to a vacancy of its company, in the applied stage of the vacancy, from a source of its catalog.
 *
 * @extends Factory<Application>
 */
final class ApplicationFactory extends Factory
{
    protected $model = Application::class;

    /**
     * @return array<model-property<Application>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'candidate_id' => fn (array $attributes) => CandidateFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'vacancy_id' => fn (array $attributes) => VacancyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            // The applied stage of the vacancy, made the first time.
            'pipeline_stage_id' => fn (array $attributes) => PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $attributes['vacancy_id'])->where('type', StageType::Applied->value)->value('id') ?? PipelineStageFactory::new()->state(['tenant_id' => $attributes['tenant_id'], 'vacancy_id' => $attributes['vacancy_id'], 'pipeline_template_id' => null, 'type' => StageType::Applied]),
            'source_id' => fn (array $attributes) => SourceFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'disposition' => Disposition::Active,
            'applied_at' => now(),
        ];
    }

    public function rejected(): self
    {
        return $this->state(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    }
}
