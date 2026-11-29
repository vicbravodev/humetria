<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Models\ExpenseCategory;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A category of the company in use, with no SAT prefixes.
 *
 * @extends Factory<ExpenseCategory>
 */
final class ExpenseCategoryFactory extends Factory
{
    protected $model = ExpenseCategory::class;

    /**
     * @return array<model-property<ExpenseCategory>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'name' => 'Categoría '.fake()->unique()->numberBetween(1, 99999),
        ];
    }

    public function archived(): self
    {
        return $this->state(['archived_at' => now()]);
    }
}
