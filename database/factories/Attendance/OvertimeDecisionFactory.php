<?php

declare(strict_types=1);

namespace Database\Factories\Attendance;

use App\Models\User;
use App\Modules\Attendance\Enums\OvertimeVerdict;
use App\Modules\Attendance\Models\OvertimeDecision;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * RH authorized the hour of overtime of Monday 2 November 2026.
 *
 * @extends Factory<OvertimeDecision>
 */
final class OvertimeDecisionFactory extends Factory
{
    protected $model = OvertimeDecision::class;

    /**
     * @return array<model-property<OvertimeDecision>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'date' => '2026-11-02',
            'minutes' => 60,
            'decision' => OvertimeVerdict::Authorized,
            'reason' => 'Cierre de inventario del mes.',
            'decided_by' => User::factory(),
        ];
    }

    public function notAuthorized(): self
    {
        return $this->state(['decision' => OvertimeVerdict::NotAuthorized]);
    }
}
