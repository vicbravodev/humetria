<?php

declare(strict_types=1);

namespace Database\Factories\Attendance;

use App\Modules\Attendance\Enums\WeekAnswerEvent;
use App\Modules\Attendance\Models\WeekAnswer;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A week of a person that went back to pending: the one of Monday 2 November 2026.
 *
 * @extends Factory<WeekAnswer>
 */
final class WeekAnswerFactory extends Factory
{
    protected $model = WeekAnswer::class;

    /**
     * @return array<model-property<WeekAnswer>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'week_start' => '2026-11-02',
            'event' => WeekAnswerEvent::Reopened,
        ];
    }
}
