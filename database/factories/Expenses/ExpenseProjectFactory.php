<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Models\ExpenseProject;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A project of the company in use.
 *
 * @extends Factory<ExpenseProject>
 */
final class ExpenseProjectFactory extends Factory
{
    protected $model = ExpenseProject::class;

    /**
     * @return array<model-property<ExpenseProject>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'name' => 'Proyecto '.fake()->unique()->numberBetween(1, 99999),
        ];
    }

    public function archived(): self
    {
        return $this->state(['archived_at' => now()]);
    }
}
