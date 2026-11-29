<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\Candidate;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A candidate with a unique email.
 *
 * @extends Factory<Candidate>
 */
final class CandidateFactory extends Factory
{
    protected $model = Candidate::class;

    /**
     * @return array<model-property<Candidate>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'name' => fake()->name(),
            'email' => fn () => fake()->unique()->safeEmail(),
            'mobile' => null,
            'linkedin_url' => null,
        ];
    }
}
