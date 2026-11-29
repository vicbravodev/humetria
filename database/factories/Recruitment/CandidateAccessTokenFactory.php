<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\CandidateAccessToken;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An unused link of a candidate of its company, valid for a week.
 *
 * @extends Factory<CandidateAccessToken>
 */
final class CandidateAccessTokenFactory extends Factory
{
    protected $model = CandidateAccessToken::class;

    /**
     * @return array<model-property<CandidateAccessToken>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'candidate_id' => fn (array $attributes) => CandidateFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'token_hash' => fn () => hash('sha256', Str::random(40)),
            'expires_at' => now()->addWeek(),
        ];
    }
}
