<?php

declare(strict_types=1);

namespace Database\Factories\Attendance;

use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\OvertimeDay;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An hour of overtime on Monday 2 November 2026, waiting for RH.
 *
 * @extends Factory<OvertimeDay>
 */
final class OvertimeDayFactory extends Factory
{
    protected $model = OvertimeDay::class;

    /**
     * @return array<model-property<OvertimeDay>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'date' => '2026-11-02',
            'minutes' => 60,
            'status' => OvertimeStatus::Pending,
        ];
    }
}
