<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Models\ExpenseSetting;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A company that saved its Gastos settings: two levels, no threshold, the rest by default.
 *
 * @extends Factory<ExpenseSetting>
 */
final class ExpenseSettingFactory extends Factory
{
    protected $model = ExpenseSetting::class;

    /**
     * @return array<model-property<ExpenseSetting>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'approval_levels' => 2,
        ];
    }
}
