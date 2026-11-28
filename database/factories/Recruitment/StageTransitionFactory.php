<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Models\StageTransition;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The entry of an application of its company to the applied stage.
 *
 * @extends Factory<StageTransition>
 */
final class StageTransitionFactory extends Factory
{
    protected $model = StageTransition::class;

    /**
     * @return array<model-property<StageTransition>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'vacancy_id' => fn (array $attributes) => VacancyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'application_id' => fn (array $attributes) => ApplicationFactory::new()->state(['tenant_id' => $attributes['tenant_id'], 'vacancy_id' => $attributes['vacancy_id']]),
            'event' => TransitionEvent::Applied,
            'from_type' => null,
            'to_type' => StageType::Applied,
            'source_id' => fn (array $attributes) => SourceFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'actor_key' => 'candidate',
            'occurred_at' => now(),
        ];
    }
}
