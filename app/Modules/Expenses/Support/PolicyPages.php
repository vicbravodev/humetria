<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\PolicyScope;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Organization\Contracts\JobGrades;
use App\Support\Mxn;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The policies of expenses: the one of the whole company first, then those of a staff group and those of a job grade, each
 * with whom it goes to, its caps in pesos as the form shows them and whether it can be deleted; and the categories in use, to cap each.
 *
 * @phpstan-type PolicyRow array{id: string, name: string, scope: string, staffGroup: string|null, jobGradeId: string|null, target: string, noInvoiceCap: string|null, noInvoiceRequestCap: string|null, caps: array<string, string>, acceptUpToCap: bool, deletable: bool}
 */
final readonly class PolicyPages
{
    public const int PER_PAGE = 15;

    public function __construct(private JobGrades $jobGrades) {}

    /**
     * @return array{policies: LengthAwarePaginator<int, PolicyRow>, categories: list<array{id: string, name: string}>}
     */
    public function index(): array
    {
        $policies = ExpensePolicy::query()->with('caps')
            ->orderByRaw("case scope when 'default' then 0 when 'staff_group' then 1 else 2 end")->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString();
        $gradeIds = array_values(array_filter(array_map(fn (ExpensePolicy $policy): ?string => $policy->job_grade_id, $policies->items())));
        $grades = $this->jobGrades->findMany($gradeIds);

        return [
            'policies' => $policies->through(fn (ExpensePolicy $policy): array => [
                'id' => $policy->id,
                'name' => $policy->name,
                'scope' => $policy->scope->value,
                'staffGroup' => $policy->staff_group,
                'jobGradeId' => $policy->job_grade_id,
                'target' => match ($policy->scope) {
                    PolicyScope::Default => 'Toda la empresa',
                    PolicyScope::StaffGroup => $policy->staff_group === 'unionized' ? 'Sindicalizados' : 'De confianza',
                    PolicyScope::JobGrade => ($grade = $grades[$policy->job_grade_id ?? ''] ?? null) === null ? 'Nivel de puesto' : "{$grade->category} · {$grade->level}",
                },
                'noInvoiceCap' => $policy->no_invoice_cap_cents === null ? null : Mxn::plain($policy->no_invoice_cap_cents),
                'noInvoiceRequestCap' => $policy->no_invoice_request_cap_cents === null ? null : Mxn::plain($policy->no_invoice_request_cap_cents),
                'caps' => $policy->caps->mapWithKeys(fn (ExpensePolicyCap $cap): array => [$cap->category_id => Mxn::plain($cap->max_cents)])->all(),
                'acceptUpToCap' => $policy->accept_up_to_cap,
                // The general one is everyone's fallback: never deleted (DeletePolicy).
                'deletable' => $policy->scope !== PolicyScope::Default,
            ]),
            'categories' => array_values(ExpenseCategory::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(fn (ExpenseCategory $category): array => ['id' => $category->id, 'name' => $category->name])->all()),
        ];
    }
}
