<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\AccountingStep;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Someone of accounting, or the owner in its place, releases or rejects a whole advance, reviews a receipt of what was spent,
 * records how an overdue advance was resolved or marks a reimbursement paid, never of what they asked for themself (refused
 * before reading what was sent; the action refuses it again), save the owner with nobody else approving as accounting. Rejecting needs its reason, since the person reads it. A request the company does not have is left to the action: a 404.
 */
final class AccountingDecisionRequest extends FormRequest
{
    public function authorize(AccountingStep $step): bool
    {
        $user = $this->user();

        if ($user?->can('approve-expenses-accounting') !== true) {
            return false;
        }

        $employeeId = ExpenseRequest::query()->whereKey($this->route('expenseRequest'))->value('employee_id');

        return ! is_string($employeeId) || $step->mayDecide($user->id, $employeeId);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return match (true) {
            $this->routeIs('tenant.expenses.requests.reject', 'tenant.expenses.lines.reject') => ['reason' => ['required', 'string', 'min:5', 'max:500']],
            $this->routeIs('tenant.expenses.requests.overdue') => ['resolution' => ['required', Rule::enum(OverdueResolution::class)]],
            default => [],
        };
    }

    /** The user who decides. */
    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
