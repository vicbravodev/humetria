<?php

declare(strict_types=1);

namespace Database\Factories\WorkerAccess;

use App\Modules\WorkerAccess\Models\WorkerBadge;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * A badge in use whose code nobody knows, with no PIN yet.
 *
 * @extends Factory<WorkerBadge>
 */
final class WorkerBadgeFactory extends Factory
{
    protected $model = WorkerBadge::class;

    /**
     * @return array<model-property<WorkerBadge>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->createOne(['tenant_id' => $attributes['tenant_id']])->id,
            'code_hash' => WorkerBadge::hashCode(WorkerBadge::newCode()),
        ];
    }

    /** With this code, as printed. */
    public function withCode(string $code): static
    {
        return $this->state(['code_hash' => WorkerBadge::hashCode($code)]);
    }

    /** With this PIN chosen. */
    public function withPin(string $pin = '482913'): static
    {
        return $this->state(['pin_hash' => Hash::make($pin), 'pin_set_at' => CarbonImmutable::now()]);
    }

    /** Revoked, for `$reason` (reissued, revoked_by_hr or left_company). */
    public function revoked(string $reason = 'revoked_by_hr'): static
    {
        return $this->state(['revoked_at' => CarbonImmutable::now(), 'revoked_reason' => $reason]);
    }
}
