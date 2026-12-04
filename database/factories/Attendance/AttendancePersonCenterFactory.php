<?php

declare(strict_types=1);

namespace Database\Factories\Attendance;

use App\Modules\Attendance\Models\AttendancePersonCenter;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\Tenancy\WorkCenterFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A center a person of the company may also mark in, in the next free slot.
 *
 * @extends Factory<AttendancePersonCenter>
 */
final class AttendancePersonCenterFactory extends Factory
{
    protected $model = AttendancePersonCenter::class;

    /**
     * @return array<model-property<AttendancePersonCenter>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->createOne(['tenant_id' => $attributes['tenant_id']])->id,
            'work_center_id' => fn (array $attributes) => WorkCenterFactory::new()->createOne(['tenant_id' => $attributes['tenant_id']])->id,
            'slot' => fn (array $attributes) => AttendancePersonCenter::query()->withoutGlobalScopes()->where('employee_id', $attributes['employee_id'])->count() + 1,
        ];
    }
}
