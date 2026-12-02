<?php

declare(strict_types=1);

namespace Database\Factories\WorkerAccess;

use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\WorkerAccess\Models\NoticeMute;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NoticeMute>
 */
final class NoticeMuteFactory extends Factory
{
    protected $model = NoticeMute::class;

    /**
     * @return array<model-property<NoticeMute>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'employee_id' => fn (array $attributes) => EmployeeFactory::new()->createOne(['tenant_id' => $attributes['tenant_id']])->id,
            'topic' => NoticeTopic::Attendance,
        ];
    }
}
