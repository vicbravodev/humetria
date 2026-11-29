<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\PolicyScope;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Organization\Contracts\Roster;

/**
 * The caps each person's expenses follow (diseño §5.5), as in Vacaciones: the policy of their job grade, then the one of
 * their staff group, then the one of the whole company; with none, no caps.
 */
final readonly class PolicyResolver
{
    public function __construct(private Roster $roster) {}

    /**
     * The same queries for one person as for a thousand. Whoever is not of the company is left out.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, PolicyTerms> by employee id
     */
    public function for(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $byGrade = [];
        $byGroup = [];
        $default = new PolicyTerms;

        foreach (ExpensePolicy::query()->with('caps')->get() as $policy) {
            $terms = new PolicyTerms(
                $policy->caps->mapWithKeys(fn (ExpensePolicyCap $cap): array => [$cap->category_id => $cap->max_cents])->all(),
                $policy->no_invoice_cap_cents,
                $policy->accept_up_to_cap,
                $policy->no_invoice_request_cap_cents,
            );

            match ($policy->scope) {
                PolicyScope::JobGrade => $byGrade[$policy->job_grade_id ?? ''] = $terms,
                PolicyScope::StaffGroup => $byGroup[$policy->staff_group ?? ''] = $terms,
                PolicyScope::Default => $default = $terms,
            };
        }

        $resolved = [];

        foreach ($this->roster->findMany($employeeIds) as $id => $person) {
            $resolved[$id] = $byGrade[$person->jobGradeId ?? ''] ?? $byGroup[$person->staffGroup ?? ''] ?? $default;
        }

        return $resolved;
    }
}
