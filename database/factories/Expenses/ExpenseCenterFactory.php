<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Models\ExpenseCenter;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\Tenancy\WorkCenterFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A work center of its own company where Gastos is on.
 *
 * @extends Factory<ExpenseCenter>
 */
final class ExpenseCenterFactory extends Factory
{
    protected $model = ExpenseCenter::class;

    /**
     * @return array<model-property<ExpenseCenter>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'work_center_id' => fn (array $attributes) => WorkCenterFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
        ];
    }
}
