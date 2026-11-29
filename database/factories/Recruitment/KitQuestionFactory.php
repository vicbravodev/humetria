<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\KitQuestion;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A question of a kit of its company, tied to a requirement.
 *
 * @extends Factory<KitQuestion>
 */
final class KitQuestionFactory extends Factory
{
    protected $model = KitQuestion::class;

    /**
     * @return array<model-property<KitQuestion>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'interview_kit_id' => fn (array $attributes) => InterviewKitFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'job_criterion_id' => fn (array $attributes) => JobCriterionFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'text' => 'Cuéntenos de una falla que resolvió en la línea.',
            'anchors' => ['No da ejemplo', 'Ejemplo vago', 'Ejemplo claro', 'Ejemplo claro con resultado medible'],
            'position' => 0,
        ];
    }
}
