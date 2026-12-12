<?php

declare(strict_types=1);

namespace Database\Factories\Organization;

use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Models\SignupLink;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\Tenancy\WorkCenterFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SignupLink>
 */
final class SignupLinkFactory extends Factory
{
    protected $model = SignupLink::class;

    /**
     * @return array<model-property<SignupLink>, mixed>
     */
    public function definition(): array
    {
        $token = Str::random(32);

        return [
            'tenant_id' => TenantFactory::new(),
            'work_center_id' => fn (array $attributes) => WorkCenterFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'area_id' => null,
            'status' => SignupLinkStatus::Open,
            'expires_at' => now()->addDays(14),
            'keyword' => null,
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => $token,
            'created_by_user_id' => null,
            'closed_at' => null,
        ];
    }

    /** The link with this token in its address. */
    public function withToken(string $token): self
    {
        return $this->state(['token_hash' => hash('sha256', $token), 'token_encrypted' => $token]);
    }

    public function paused(): self
    {
        return $this->state(['status' => SignupLinkStatus::Paused]);
    }

    public function closed(): self
    {
        return $this->state(['status' => SignupLinkStatus::Closed, 'closed_at' => now()]);
    }

    public function expired(): self
    {
        return $this->state(['expires_at' => now()->subDay()]);
    }
}
