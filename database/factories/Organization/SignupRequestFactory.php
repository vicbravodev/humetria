<?php

declare(strict_types=1);

namespace Database\Factories\Organization;

use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SignupRequest>
 */
final class SignupRequestFactory extends Factory
{
    protected $model = SignupRequest::class;

    /**
     * @return array<model-property<SignupRequest>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'signup_link_id' => fn (array $attributes) => SignupLinkFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'work_center_id' => fn (array $attributes) => SignupLink::query()->withoutGlobalScopes()->whereKey($attributes['signup_link_id'])->value('work_center_id'),
            'name' => fake()->name(),
            'gender' => Gender::Female,
            'email' => fake()->unique()->safeEmail(),
            'mobile' => '+5281'.fake()->unique()->numerify('########'),
            'job_title' => 'Operador',
            'area_name' => null,
            'status' => SignupRequestStatus::Pending,
            'duplicate_match' => null,
            'matched_employee_id' => null,
            'notice_version' => 1,
            'decided_by_user_id' => null,
            'decided_at' => null,
            'employee_id' => null,
        ];
    }

    public function approved(): self
    {
        return $this->state(['status' => SignupRequestStatus::Approved, 'decided_at' => now()]);
    }

    public function rejected(): self
    {
        return $this->state(['status' => SignupRequestStatus::Rejected, 'decided_at' => now()]);
    }

    public function matching(SignupMatch $match): self
    {
        return $this->state(['duplicate_match' => $match]);
    }
}
