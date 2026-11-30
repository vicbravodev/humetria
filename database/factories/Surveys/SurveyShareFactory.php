<?php

declare(strict_types=1);

namespace Database\Factories\Surveys;

use App\Models\User;
use App\Modules\Surveys\Models\SurveyShare;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A survey of the company shared with a member.
 *
 * @extends Factory<SurveyShare>
 */
final class SurveyShareFactory extends Factory
{
    protected $model = SurveyShare::class;

    /**
     * @return array<model-property<SurveyShare>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'survey_id' => fn (array $attributes) => SurveyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'user_id' => User::factory(),
        ];
    }
}
