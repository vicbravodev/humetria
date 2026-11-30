<?php

declare(strict_types=1);

namespace Database\Factories\Surveys;

use App\Models\User;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Survey;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An anonymous survey of a company, made by a member, with its mode not locked yet.
 *
 * @extends Factory<Survey>
 */
final class SurveyFactory extends Factory
{
    protected $model = Survey::class;

    /**
     * @return array<model-property<Survey>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'name' => 'NPS de capacitación',
            'mode' => SurveyMode::Anonymous,
            'owner_user_id' => User::factory(),
        ];
    }

    public function anonymous(): self
    {
        return $this->state(['mode' => SurveyMode::Anonymous]);
    }

    public function identified(): self
    {
        return $this->state(['mode' => SurveyMode::Identified, 'name' => 'Evaluación del curso']);
    }
}
