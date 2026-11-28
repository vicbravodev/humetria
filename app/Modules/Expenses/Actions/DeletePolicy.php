<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\PolicyScope;
use App\Modules\Expenses\Models\ExpensePolicy;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a policy of expenses with its caps (diseño §5.5): the people of its staff group or job grade go back to the general
 * rule. The general one of the company is kept while it is the only policy. The lines already captured keep whether they
 * were above the policy: they hold no link to it.
 */
final readonly class DeletePolicy
{
    /**
     * @throws ModelNotFoundException<ExpensePolicy> when it is not of the company
     * @throws ValidationException when it is the general one and the only policy
     */
    public function handle(string $policyId): void
    {
        $policy = DB::transaction(function () use ($policyId): ExpensePolicy {
            // Every policy of the company locked: two deletes at once never leave it without its last one.
            $policies = ExpensePolicy::query()->lockForUpdate()->get(['id', 'tenant_id', 'scope']);
            $policy = $policies->find($policyId) ?? throw (new ModelNotFoundException)->setModel(ExpensePolicy::class, [$policyId]);

            if ($policy->scope === PolicyScope::Default && $policies->count() === 1) {
                throw ValidationException::withMessages(['policy' => 'La política de toda la empresa no se borra mientras sea la única.']);
            }

            $policy->caps()->delete();
            $policy->delete();

            return $policy;
        });

        Log::info('expenses.policy_deleted', ['policy_id' => $policy->id, 'scope' => $policy->scope->value]);
    }
}
