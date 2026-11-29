<?php

declare(strict_types=1);

namespace Database\Factories\Surveys;

use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Models\Invitation;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A person of the company, invited to an open application by roster, sent and not yet answered, with no group in the
 * snapshot.
 *
 * @extends Factory<Invitation>
 */
final class InvitationFactory extends Factory
{
    protected $model = Invitation::class;

    /**
     * @return array<model-property<Invitation>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'application_id' => fn (array $attributes) => ApplicationFactory::new()->open()->state(['tenant_id' => $attributes['tenant_id']]),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'invited_at' => now(),
            'invitation_status' => InvitationStatus::Sent,
        ];
    }

    public function answered(): self
    {
        return $this->state(['answered' => true]);
    }

    public function cancelled(): self
    {
        return $this->state(['cancelled' => true]);
    }
}
