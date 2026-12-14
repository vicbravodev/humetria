<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Requests;

use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\Pesos;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Someone of accounting, or the owner in its place, releases an advance (all of it, or the amount typed) or rejects it whole, reviews a receipt of what was spent,
 * records how an overdue advance was resolved or marks a reimbursement paid, never of what they asked for themself (refused
 * before reading what was sent; the action refuses it again), save the owner with nobody else approving as accounting. Rejecting needs its reason, since the person reads it. A request the company does not have is left to the action: a 404.
 *
 * Undoing one of those decisions (C-29) needs its reason too, which only accounting reads, and is never of what the user may
 * have asked for, not even the owner alone.
 */
final class AccountingDecisionRequest extends FormRequest
{
    private const array UNDO = ['tenant.expenses.requests.undo-paid', 'tenant.expenses.requests.undo-returned', 'tenant.expenses.lines.undo', 'tenant.expenses.requests.undo-release', 'tenant.expenses.requests.undo-reject'];

    public function authorize(AccountingStep $step): bool
    {
        $user = $this->user();

        if ($user?->can('approve-expenses-accounting') !== true) {
            return false;
        }

        $employeeId = ExpenseRequest::query()->whereKey($this->route('expenseRequest'))->value('employee_id');

        if (! is_string($employeeId)) {
            return true;
        }

        return $this->routeIs(...self::UNDO) ? ! $step->askedBy($user->id, $employeeId) : $step->mayDecide($user->id, $employeeId);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return match (true) {
            $this->routeIs('tenant.expenses.requests.reject', 'tenant.expenses.lines.reject', ...self::UNDO) => ['reason' => ['required', 'string', 'min:5', 'max:500']],
            $this->routeIs('tenant.expenses.requests.overdue') => ['resolution' => ['required', Rule::enum(OverdueResolution::class)]],
            // What is given of an advance, all that was approved when left empty; the action holds it to that amount.
            $this->routeIs('tenant.expenses.requests.release') => ['amount' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || Pesos::toCents($value) === null) {
                    $fail('El :attribute debe ser un monto en pesos, como 1500 o 1500.50, sin comas.');
                }
            }]],
            default => [],
        };
    }

    /** What accounting gives of an advance, or null to give all that was approved. */
    public function releasedCents(): ?int
    {
        return $this->filled('amount') ? Pesos::toCents($this->string('amount')->toString()) : null;
    }

    /** The user who decides. */
    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
