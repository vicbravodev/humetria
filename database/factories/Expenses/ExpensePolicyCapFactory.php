<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Models\ExpensePolicyCap;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A cap of a thousand pesos per line, on a policy and a category of its own company.
 *
 * @extends Factory<ExpensePolicyCap>
 */
final class ExpensePolicyCapFactory extends Factory
{
    protected $model = ExpensePolicyCap::class;

    /**
     * @return array<model-property<ExpensePolicyCap>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'policy_id' => fn (array $attributes) => ExpensePolicyFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'category_id' => fn (array $attributes) => ExpenseCategoryFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'max_cents' => 100_000,
        ];
    }
}
