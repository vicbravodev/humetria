<?php

declare(strict_types=1);

namespace Database\Factories\Surveys;

use App\Modules\Surveys\Models\AnonymousResponse;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An anonymous response to an open application, with no group (the whole company), that answered one question.
 *
 * @extends Factory<AnonymousResponse>
 */
final class AnonymousResponseFactory extends Factory
{
    protected $model = AnonymousResponse::class;

    /**
     * @return array<model-property<AnonymousResponse>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'application_id' => fn (array $attributes) => ApplicationFactory::new()->open()->state(['tenant_id' => $attributes['tenant_id']]),
            'work_center_id' => null,
            'area_id' => null,
            'tenure_band' => null,
            'answers' => ['q_course' => 4],
        ];
    }
}
