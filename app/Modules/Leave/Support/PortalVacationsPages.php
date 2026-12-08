<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Modules\Leave\Actions\CancelRequest;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Models\LeaveType;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What «Mis vacaciones» shows a person in their portal: only what is theirs. Days and dates, never an amount; the note
 * they wrote is not sent back.
 */
final class PortalVacationsPages
{
    public const int PER_PAGE = 10;

    /**
     * @return array{today: string, periods: list<array{year: int, granted: int, available: int, enjoyBy: string, mayPrescribe: bool}>, advanced: int, teamPending: int, statements: list<array{id: string, year: int}>, requests: LengthAwarePaginator<int, array{id: string, type: string|null, startsOn: string, endsOn: string, workingDays: int, status: string, statusLabel: string, hadBalance: bool|null, rejectionReason: string|null, canCancel: bool}>, types: list<array{id: string, name: string}>}
     */
    public static function for(string $employeeId): array
    {
        return [
            'today' => PeriodWindow::today()->toDateString(),
            'periods' => self::periods($employeeId),
            'advanced' => max(0, -(Balances::advanced([$employeeId])[$employeeId] ?? 0)),
            // Days asked and not answered yet: told apart from the balance, which only moves when someone decides.
            'waiting' => Balances::waiting([$employeeId])[$employeeId] ?? 0,
            'requests' => self::requests($employeeId),
            'statements' => self::statements($employeeId),
            'teamPending' => PortalTeamPages::pendingFor($employeeId),
            'types' => self::types(),
        ];
    }

    /**
     * The annual statements the person has yet to confirm they received, the oldest first.
     *
     * @return list<array{id: string, year: int}>
     */
    private static function statements(string $employeeId): array
    {
        $pending = LeaveStatement::query()->where('employee_id', $employeeId)->whereNull('acknowledged_at')->orderBy('issued_at')->orderBy('id')->get(['id', 'leave_entitlement_id']);
        $years = LeaveEntitlement::query()->whereIn('id', $pending->pluck('leave_entitlement_id'))->get(['id', 'anniversary_on'])->mapWithKeys(fn (LeaveEntitlement $period): array => [$period->id => $period->anniversary_on->year]);

        return array_values($pending->map(fn (LeaveStatement $statement): array => ['id' => $statement->id, 'year' => $years->get($statement->leave_entitlement_id, 0)])->all());
    }

    /**
     * The periods that still have days, from the oldest. One that is past its eighteen months is marked, never taken off
     * (criterio C-11).
     *
     * @return list<array{year: int, granted: int, available: int, enjoyBy: string, mayPrescribe: bool}>
     */
    private static function periods(string $employeeId): array
    {
        $today = PeriodWindow::today()->toDateString();
        $periods = array_values(array_filter(Balances::of([$employeeId])[$employeeId] ?? [], fn (PeriodBalance $period): bool => $period->left() > 0));
        $granted = LeaveEntitlement::query()->whereIn('id', array_map(fn (PeriodBalance $period): string => $period->entitlementId, $periods))->get(['id', 'statutory_days', 'extra_days'])->keyBy('id');

        return array_map(fn (PeriodBalance $period): array => [
            'year' => $period->anniversaryOn->year,
            'granted' => ($granted[$period->entitlementId]->statutory_days ?? 0) + ($granted[$period->entitlementId]->extra_days ?? 0),
            'available' => $period->left(),
            'enjoyBy' => $period->enjoyBy->toDateString(),
            'mayPrescribe' => $today > $period->prescribesOn->toDateString(),
        ], $periods);
    }

    /**
     * Their requests, the newest dates first. The type is theirs to read: they chose it.
     *
     * @return LengthAwarePaginator<int, array{id: string, type: string|null, startsOn: string, endsOn: string, workingDays: int, status: string, statusLabel: string, hadBalance: bool|null, rejectionReason: string|null, canCancel: bool}>
     */
    private static function requests(string $employeeId): LengthAwarePaginator
    {
        $page = LeaveRequest::query()->where('employee_id', $employeeId)->orderByDesc('starts_on')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();
        $types = LeaveType::query()->whereIn('id', $page->getCollection()->pluck('leave_type_id')->filter()->unique()->values())->get(['id', 'name'])->mapWithKeys(fn (LeaveType $type): array => [$type->id => $type->name]);

        return $page->through(fn (LeaveRequest $request): array => self::row($request, $request->leave_type_id === null ? null : $types->get($request->leave_type_id, 'Permiso')));
    }

    /**
     * One request of the person as their list shows it, after the app asks for it or cancels it.
     *
     * @return array{id: string, type: string|null, startsOn: string, endsOn: string, workingDays: int, status: string, statusLabel: string, hadBalance: bool|null, rejectionReason: string|null, canCancel: bool}
     */
    public static function one(LeaveRequest $request): array
    {
        return self::row($request, $request->leave_type_id === null ? null : (LeaveType::query()->whereKey($request->leave_type_id)->first(['id', 'name'])->name ?? 'Permiso'));
    }

    /**
     * What the app's «Vacaciones» reads (contract docs/api/jornada.md §3.1): the person's days and requests as the portal shows
     * them, a page of requests at a time, and the holidays of the year ahead for its calendar.
     *
     * @return array{today: string, periods: list<array{year: int, granted: int, available: int, enjoyBy: string, mayPrescribe: bool}>, advanced: int, waiting: int, requests: array{data: list<array<string, mixed>>, page: int, lastPage: int, total: int}, types: list<array{id: string, name: string}>, holidays: list<string>}
     */
    public static function forApp(string $employeeId): array
    {
        $today = PeriodWindow::today();
        $requests = self::requests($employeeId);

        return [
            'today' => $today->toDateString(),
            'periods' => self::periods($employeeId),
            'advanced' => max(0, -(Balances::advanced([$employeeId])[$employeeId] ?? 0)),
            'waiting' => Balances::waiting([$employeeId])[$employeeId] ?? 0,
            'requests' => ['data' => array_values($requests->items()), 'page' => $requests->currentPage(), 'lastPage' => $requests->lastPage(), 'total' => $requests->total()],
            'types' => self::types(),
            'holidays' => resolve(Absences::class)->holidaysBetween($today, $today->addYear()),
        ];
    }

    /**
     * @return array{id: string, type: string|null, startsOn: string, endsOn: string, workingDays: int, status: string, statusLabel: string, hadBalance: bool|null, rejectionReason: string|null, canCancel: bool}
     */
    private static function row(LeaveRequest $request, ?string $type): array
    {
        return [
            'id' => $request->id,
            'type' => $type,
            'startsOn' => $request->starts_on->toDateString(),
            'endsOn' => $request->ends_on->toDateString(),
            'workingDays' => $request->working_days,
            'status' => $request->status->value,
            'statusLabel' => $request->status->label(),
            'hadBalance' => $request->had_balance,
            'rejectionReason' => $request->rejection_reason,
            'canCancel' => CancelRequest::openToRequester($request),
        ];
    }

    /**
     * The leave types the person may ask for, by name.
     *
     * @return list<array{id: string, name: string}>
     */
    private static function types(): array
    {
        return array_values(LeaveType::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'name'])->map(fn (LeaveType $type): array => ['id' => $type->id, 'name' => $type->name])->all());
    }
}
