<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\RequisitionApproval;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The requisitions of the company by tab (waiting, approved, rejected, all; one sent back to its manager is only in all), searched by job or by who asked, a page at a
 * time; the waiting ones from the oldest. The people, the centers, the vacancies and the reasons of a page are read once.
 *
 * @phpstan-type RequisitionRow array{id: string, title: string, status: string, where: string, requester: string, reason: string, replaces: string|null, justification: string, salary: array{min: int|null, max: int|null, unit: string|null}, requestedOn: string, daysWaiting: int, decidedOn: string|null, note: string|null, vacancyId: string|null}
 */
final readonly class RequisitionsPage
{
    public const int PER_PAGE = 20;

    /** The tabs and the states each shows; the first is the default. */
    private const array TABS = [
        'pending' => [RequisitionStatus::Pending],
        'approved' => [RequisitionStatus::Approved],
        'rejected' => [RequisitionStatus::Rejected],
        'all' => [RequisitionStatus::Pending, RequisitionStatus::ChangesRequested, RequisitionStatus::Approved, RequisitionStatus::Rejected, RequisitionStatus::Withdrawn],
    ];

    public function __construct(private WorkCenters $workCenters, private Roster $roster) {}

    /**
     * @return array<string, mixed>
     */
    public function show(string $tab, string $search): array
    {
        $tab = array_key_exists($tab, self::TABS) ? $tab : 'pending';
        $byStatus = Requisition::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
        $counts = [];

        foreach (self::TABS as $name => $statuses) {
            $counts[$name] = array_sum(array_map(fn (RequisitionStatus $status): int => is_numeric($byStatus[$status->value] ?? null) ? (int) $byStatus[$status->value] : 0, $statuses));
        }

        return [
            'tab' => $tab,
            'counts' => $counts,
            'filters' => ['q' => $search],
            'remindAfterDays' => Requisition::REMIND_AFTER_DAYS,
            'requisitions' => $this->rows($tab, $search),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, RequisitionRow>
     */
    private function rows(string $tab, string $search): LengthAwarePaginator
    {
        $query = Requisition::query()->whereIn('status', self::TABS[$tab]);

        if (trim($search) !== '') {
            $asking = $this->roster->matchingIds(new RosterQuery(search: $search));
            $query->where(fn ($match) => $match->matching(['job_title'], $search)->orWhereIn('requested_by_employee_id', $asking));
        }

        $query = match ($tab) {
            'pending' => $query->orderBy('created_at'),
            'all' => $query->orderByDesc('created_at'),
            default => $query->orderByDesc('decided_at'),
        };
        $page = $query->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        $requisitions = array_values($page->getCollection()->all());
        $ids = array_map(fn (Requisition $requisition): string => $requisition->id, $requisitions);
        $people = $this->roster->findMany(array_values(array_unique(array_filter(array_merge(
            array_map(fn (Requisition $requisition): string => $requisition->requested_by_employee_id, $requisitions),
            array_map(fn (Requisition $requisition): ?string => $requisition->replaces_employee_id, $requisitions),
        )))));
        $centers = [];

        foreach ($this->workCenters->all() as $center) {
            $centers[$center->id] = $center->name;
        }

        $vacancies = Vacancy::query()->whereIn('requisition_id', $ids)->pluck('id', 'requisition_id')->all();
        $notes = RequisitionApproval::query()->whereIn('requisition_id', $ids)->whereNotNull('note')->pluck('note', 'requisition_id')->all();
        $now = now();
        $zone = config()->string('app.display_timezone');

        return $page->through(fn (Requisition $requisition): array => [
            'id' => $requisition->id,
            'title' => $requisition->job_title,
            'status' => $requisition->status->value,
            'where' => implode(' · ', array_filter([
                $centers[$requisition->work_center_id] ?? null,
                $requisition->area,
                $requisition->openings_count === 1 ? '1 plaza' : "{$requisition->openings_count} plazas",
            ])),
            'requester' => $people[$requisition->requested_by_employee_id]->name ?? '',
            'reason' => $requisition->reason,
            'replaces' => $requisition->replaces_employee_id === null ? null : ($people[$requisition->replaces_employee_id]->name ?? null),
            'justification' => $requisition->justification,
            'salary' => ['min' => $requisition->salary_min_cents, 'max' => $requisition->salary_max_cents, 'unit' => $requisition->salary_unit],
            'requestedOn' => $requisition->created_at->setTimezone($zone)->toDateString(),
            'daysWaiting' => intdiv($now->getTimestamp() - $requisition->created_at->getTimestamp(), 86_400),
            'decidedOn' => $requisition->decided_at?->setTimezone($zone)->toDateString(),
            'note' => $requisition->change_note ?? (isset($notes[$requisition->id]) && is_string($notes[$requisition->id]) ? $notes[$requisition->id] : null),
            'vacancyId' => isset($vacancies[$requisition->id]) && is_string($vacancies[$requisition->id]) ? $vacancies[$requisition->id] : null,
        ]);
    }
}
