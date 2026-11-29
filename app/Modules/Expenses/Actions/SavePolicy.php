<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\PolicyScope;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Organization\Contracts\JobGrades;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A policy of expenses (diseño §5.5), added or changed: whom it goes to (the whole company, a staff group or a job grade,
 * one policy each) and its caps, in whole cents: the most per line of each category in use and the most without invoice.
 * The caps it is saved with replace the ones it had. Whether a receipt over its cap may be accepted for the cap (on by default).
 */
final readonly class SavePolicy
{
    private const array STAFF_GROUPS = ['unionized', 'trusted']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private CurrentTenant $tenant, private JobGrades $jobGrades) {}

    /**
     * @param  array<string, int>  $caps  the most per line, by category id
     *
     * @throws ValidationException
     */
    public function handle(string $name, PolicyScope $scope, ?string $staffGroup, ?string $jobGradeId, ?int $noInvoiceCapCents, array $caps, bool $acceptUpToCap = true, ?string $policyId = null, ?int $noInvoiceRequestCapCents = null): ExpensePolicy
    {
        $policy = $policyId === null ? new ExpensePolicy(['tenant_id' => $this->tenant->id()]) : ExpensePolicy::query()->findOrFail($policyId);
        $target = [
            'scope' => $scope,
            'staff_group' => $scope === PolicyScope::StaffGroup ? $staffGroup : null,
            'job_grade_id' => $scope === PolicyScope::JobGrade ? $jobGradeId : null,
        ];

        $this->check($target, $caps, $policy);

        try {
            // Its own savepoint: a target taken in between fails only this save, not the caller's transaction.
            DB::transaction(function () use ($policy, $name, $target, $noInvoiceCapCents, $noInvoiceRequestCapCents, $caps, $acceptUpToCap): void {
                $policy->fill(['name' => trim($name), ...$target, 'no_invoice_cap_cents' => $noInvoiceCapCents, 'no_invoice_request_cap_cents' => $noInvoiceRequestCapCents, 'accept_up_to_cap' => $acceptUpToCap])->save();
                $policy->caps()->delete();

                foreach ($caps as $categoryId => $maxCents) {
                    $policy->caps()->create(['tenant_id' => $policy->tenant_id, 'category_id' => $categoryId, 'max_cents' => $maxCents]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['scope' => self::taken($scope)]);
        }

        Log::info('expenses.policy_saved', ['policy_id' => $policy->id, 'scope' => $scope->value, 'caps' => count($caps)]);

        return $policy;
    }

    /**
     * @param  array{scope: PolicyScope, staff_group: string|null, job_grade_id: string|null}  $target
     * @param  array<string, int>  $caps
     *
     * @throws ValidationException
     */
    private function check(array $target, array $caps, ExpensePolicy $policy): void
    {
        $categoryIds = array_keys($caps);

        $error = match (true) { // @pest-mutate-ignore: TrueToFalse
            $target['scope'] === PolicyScope::StaffGroup && ! in_array($target['staff_group'], self::STAFF_GROUPS, true) => ['staff_group' => 'Elige sindicalizados o de confianza.'],
            $target['scope'] === PolicyScope::JobGrade && ($target['job_grade_id'] === null || $this->jobGrades->find($target['job_grade_id']) === null) => ['job_grade_id' => 'Ese nivel de puesto no existe.'],
            ExpensePolicy::query()->where($target)->whereKeyNot($policy->id)->exists() => ['scope' => self::taken($target['scope'])],
            $categoryIds !== [] && ExpenseCategory::query()->whereNull('archived_at')->whereKey($categoryIds)->count() !== count($categoryIds) => ['caps' => 'Una de las categorías ya no está en uso. Vuelve a abrir la política.'],
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages($error);
        }
    }

    private static function taken(PolicyScope $scope): string
    {
        return match ($scope) {
            PolicyScope::Default => 'Ya hay una política para toda la empresa.',
            PolicyScope::StaffGroup => 'Ya hay una política para ese grupo de personal.',
            PolicyScope::JobGrade => 'Ya hay una política para ese nivel de puesto.',
        };
    }
}
