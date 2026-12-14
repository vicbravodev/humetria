<?php

declare(strict_types=1);

namespace Database\Factories\Expenses;

use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Models\ExpenseReversal;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The payment of a reimbursement of its own company, made on Friday 20 November 2026 and undone by accounting on Monday 23.
 *
 * @extends Factory<ExpenseReversal>
 */
final class ExpenseReversalFactory extends Factory
{
    protected $model = ExpenseReversal::class;

    /**
     * @return array<model-property<ExpenseReversal>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'request_id' => fn (array $attributes) => ExpenseRequestFactory::new()->reimbursement()->state(['tenant_id' => $attributes['tenant_id']]),
            'kind' => ReversalKind::Payment,
            'reason' => 'Se marcó pagada antes de la transferencia.',
            'undone_by_user_id' => UserFactory::new(),
            'decided_at' => '2026-11-20 18:00:00',
            'undone_at' => '2026-11-23 17:00:00',
        ];
    }
}
