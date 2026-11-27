<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Models\ExpenseLine;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An estimated line of $1,000 of a request of its own company, in a category of the company.
 *
 * @extends Factory<ExpenseLine>
 */
final class ExpenseLineFactory extends Factory
{
    protected $model = ExpenseLine::class;

    /**
     * @return array<model-property<ExpenseLine>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'request_id' => fn (array $attributes) => ExpenseRequestFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'phase' => LinePhase::Estimate,
            'category_id' => fn (array $attributes) => ExpenseCategoryFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'amount_cents' => 1_000_00,
        ];
    }

    /** What was spent on Tuesday 10 November, still without its receipt. */
    public function actual(): self
    {
        return $this->state(['phase' => LinePhase::Actual, 'spent_on' => '2026-11-10']);
    }
}
