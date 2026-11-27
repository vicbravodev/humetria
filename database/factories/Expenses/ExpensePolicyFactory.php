<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Enums\PolicyScope;
use App\Modules\Expenses\Models\ExpensePolicy;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The policy of its company for everyone, without caps.
 *
 * @extends Factory<ExpensePolicy>
 */
final class ExpensePolicyFactory extends Factory
{
    protected $model = ExpensePolicy::class;

    /**
     * @return array<model-property<ExpensePolicy>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'name' => 'Política '.fake()->unique()->numberBetween(1, 99999),
            'scope' => PolicyScope::Default,
        ];
    }
}
