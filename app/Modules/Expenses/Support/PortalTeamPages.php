<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Contracts\Roster;
use App\Support\Mxn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What a manager reads in their portal to answer: only the requests that wait for them, each with its reason, its lines (above
 * the policy or not, and what the SAT said of each invoice) and at which of its levels it is. Nothing of who did not ask.
 */
final readonly class PortalTeamPages
{
    public const int PER_PAGE = 10; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Roster $roster) {}

    /** How many requests wait for this person's answer. */
    public static function pendingFor(string $approverId): int
    {
        return self::waitingFor($approverId)->count();
    }

    /**
     * The requests that wait for this person, the oldest first: the same queries whatever their number.
     *
     * @return LengthAwarePaginator<int, array{id: string, name: string, kindLabel: string, amount: string, startsOn: string, endsOn: string, reason: string, project: string|null, level: int, levels: int, lines: list<array{id: string, phase: string, status: string, rejectionReason: string|null, category: string, amount: string, accepted: string|null, exceedsPolicy: bool, spentOn: string|null, description: string|null, overrunReason: string|null, receipts: list<string>, deductible: bool, paidWith: string, sat: string|null, invoiceTotal: string|null, invoice?: array{issuer: string|null, rfc: string, uuid: string, total: string}|null}>}>
     */
    public function requests(string $approverId): LengthAwarePaginator
    {
        $page = self::waitingFor($approverId)->orderBy('created_at')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        $items = array_values($page->items());
        $people = $this->roster->findMany(array_values(array_unique(array_map(fn (ExpenseRequest $request): string => $request->employee_id, $items))));
        $projects = ExpenseProject::query()->whereKey(array_values(array_filter(array_map(fn (ExpenseRequest $request): ?string => $request->project_id, $items))))->pluck('name', 'id');
        $lines = PortalPages::linesOf(array_map(fn (ExpenseRequest $request): string => $request->id, $items));

        return $page->through(fn (ExpenseRequest $request): array => [
            'id' => $request->id,
            'name' => ($people[$request->employee_id] ?? null)->name ?? '',
            'kindLabel' => $request->kind->label(),
            'amount' => Mxn::plain($request->amount_cents),
            'startsOn' => $request->starts_on->toDateString(),
            'endsOn' => $request->ends_on->toDateString(),
            'reason' => $request->reason,
            'project' => is_string($name = $projects->get($request->project_id ?? '')) ? $name : null,
            'level' => $request->current_level,
            'levels' => $request->required_levels,
            'lines' => $lines[$request->id] ?? [],
        ]);
    }

    /**
     * @return Builder<ExpenseRequest>
     */
    public static function waitingFor(string $approverId): Builder
    {
        return ExpenseRequest::query()->where('approver_employee_id', $approverId)->where('status', RequestStatus::AwaitingManager);
    }
}
