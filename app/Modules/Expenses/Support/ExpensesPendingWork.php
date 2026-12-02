<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Support\BusinessDays;
use App\Support\Mxn;
use Illuminate\Database\Eloquent\Builder;

/**
 * What Gastos leaves in Pendientes for whoever approves as accounting: the advances to release and the reviews with a
 * receipt left to look at, the one that has waited longest first, due after the company's business days. Never what the
 * person asked for themself, nor anything for whom the roster cannot tell apart, save the owner with nobody else approving
 * as accounting (as AccountingStep decides).
 */
final readonly class ExpensesPendingWork implements PendingWork
{
    public function __construct(private Roster $roster, private AccountingStep $accounting, private Companies $companies) {}

    public function module(): string
    {
        return 'expenses';
    }

    public function appliesTo(User $user): bool
    {
        // Who may resolve it and open the page it links to (RoutePermissions), never a row that answers 403.
        return $user->can('view-expenses') && $user->can('approve-expenses-accounting');
    }

    public function count(User $user): int
    {
        if (! $this->appliesTo($user)) {
            return 0;
        }

        return $this->waiting($user)->count();
    }

    public function items(User $user, int $limit): array
    {
        if (! $this->appliesTo($user)) {
            return [];
        }

        $requests = $this->waiting($user)->orderBy('step_started_on')->orderBy('id')->limit($limit)->get();
        $people = $this->roster->findMany(array_values(array_unique($requests->map(fn (ExpenseRequest $request): string => $request->employee_id)->all())));
        $days = ExpenseSetting::forCurrent()->escalation_business_days;
        $slug = $this->companies->current()->slug;

        return array_values($requests->map(fn (ExpenseRequest $request): PendingItem => new PendingItem(
            'expenses',
            self::title($request),
            ($people[$request->employee_id] ?? null)?->name,
            ($people[$request->employee_id] ?? null)?->areaName,
            $request->step_started_on->toDateString(),
            BusinessDays::add($request->step_started_on, $days)->toDateString(),
            route('tenant.expenses.requests.show', ['tenant' => $slug, 'expenseRequest' => $request->id], absolute: false),
            $request->status === RequestStatus::AwaitingAccounting ? 'Aprobar' : 'Revisar',
        ))->all());
    }

    /** @return Builder<ExpenseRequest> */
    private function waiting(User $user): Builder
    {
        $own = $this->roster->idsByEmail($user->email);

        // Whom the roster cannot tell apart from whoever asked decides nothing, so nothing waits on them (money A4).
        return ExpenseRequest::whereWaitingOnAccounting(ExpenseRequest::query())
            ->unless($this->accounting->ownerAlone($user->id), fn (Builder $requests) => $own === [] ? $requests->whereRaw('false') : $requests->whereNotIn('employee_id', $own));
    }

    /** «Anticipo por $12,840.00 MXN», «Reembolso por $950.50 MXN» or, of an advance being proven, «Comprobación por revisar». */
    private static function title(ExpenseRequest $request): string
    {
        return $request->status === RequestStatus::InReview && $request->kind === RequestKind::Advance
            ? 'Comprobación por revisar'
            : $request->kind->label().' por '.Mxn::withCode($request->amount_cents);
    }
}
