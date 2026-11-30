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
 * Deletes a policy of a staff group or a job grade with its caps (diseño §5.5): its people go back to the general rule. The
 * general one of the company is never deleted: it is the rule of whoever has no other. The lines already captured keep whether they
 * were above the policy: they hold no link to it.
 */
final readonly class DeletePolicy
{
    /**
     * @throws ModelNotFoundException<ExpensePolicy> when it is not of the company
     * @throws ValidationException when it is the general one
     */
    public function handle(string $policyId): void
    {
        $policy = DB::transaction(function () use ($policyId): ExpensePolicy {
            $policy = ExpensePolicy::query()->lockForUpdate()->findOrFail($policyId, ['id', 'tenant_id', 'scope']);

            if ($policy->scope === PolicyScope::Default) {
                throw ValidationException::withMessages(['policy' => 'La política de toda la empresa no se borra: es la regla de quien no tiene otra.']);
            }

            $policy->caps()->delete();
            $policy->delete();

            return $policy;
        });

        Log::info('expenses.policy_deleted', ['policy_id' => $policy->id, 'scope' => $policy->scope->value]);
    }
}
