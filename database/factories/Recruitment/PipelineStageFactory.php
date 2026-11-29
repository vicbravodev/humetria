<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\PipelineStage;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A screening stage of a template of its own company.
 *
 * @extends Factory<PipelineStage>
 */
final class PipelineStageFactory extends Factory
{
    protected $model = PipelineStage::class;

    /**
     * @return array<model-property<PipelineStage>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'pipeline_template_id' => fn (array $attributes) => PipelineTemplateFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'vacancy_id' => null,
            'name' => 'Filtro',
            'type' => StageType::Screening,
            'position' => 1,
            'notify_candidate' => false,
        ];
    }
}
