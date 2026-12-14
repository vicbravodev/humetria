<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use App\Support\Mxn;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What RH sets of Gastos: the rules of the company, the work centers where it is on and who approves for a person when
 * the org chart does not say it. The tabs count what is on, whichever is open.
 *
 * @phpstan-type SettingData array{approvalLevels: int, threshold: string|null, escalationBusinessDays: int, proofBusinessDays: int, blockOpenAdvances: bool, isrCapWarnings: bool, undoDays: int|null}
 * @phpstan-type CenterRow array{id: string, name: string, enabled: bool, people: int, open: int}
 * @phpstan-type ApproverRow array{employeeId: string, employee: string, approverId: string, approver: string}
 */
final readonly class SettingsPages
{
    public const int PER_PAGE = 15;

    /** The tabs, the first is the default. */
    public const array TABS = ['rules', 'centers', 'approvers'];

    public function __construct(private WorkCenters $centers, private Roster $roster, private CenterRequests $requests) {}

    /**
     * @return array{tab: string, counts: array{centers: int, approvers: int}, setting: SettingData, centers: LengthAwarePaginator<int, CenterRow>, approvers: LengthAwarePaginator<int, ApproverRow>}
     */
    public function show(string $tab): array
    {
        $setting = ExpenseSetting::forCurrent();

        return [
            'tab' => in_array($tab, self::TABS, true) ? $tab : self::TABS[0],
            'counts' => ['centers' => ExpenseCenter::query()->count(), 'approvers' => ExpenseApproverOverride::query()->count()],
            'setting' => [
                'approvalLevels' => $setting->approval_levels,
                'threshold' => $setting->threshold_cents === null ? null : Mxn::plain($setting->threshold_cents),
                'escalationBusinessDays' => $setting->escalation_business_days,
                'proofBusinessDays' => $setting->proof_business_days,
                'blockOpenAdvances' => $setting->block_open_advances,
                'isrCapWarnings' => $setting->isr_cap_warnings,
                'undoDays' => $setting->undo_days,
            ],
            'centers' => $this->centers(),
            'approvers' => $this->approvers(),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, CenterRow>
     */
    private function centers(): LengthAwarePaginator
    {
        $page = $this->centers->activePage(self::PER_PAGE, 'centers');
        $ids = array_values(array_map(fn (WorkCenterSummary $center): string => $center->id, $page->items()));
        $on = ExpenseCenter::query()->whereIn('work_center_id', $ids)->pluck('work_center_id')->flip()->all();
        $people = $this->roster->activeIdsInMany($ids);
        $open = $this->requests->openIn($ids);

        return $page->through(fn (WorkCenterSummary $center): array => [
            'id' => $center->id,
            'name' => $center->name,
            'enabled' => isset($on[$center->id]),
            'people' => count($people[$center->id] ?? []),
            'open' => $open[$center->id] ?? 0,
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, ApproverRow>
     */
    private function approvers(): LengthAwarePaginator
    {
        $page = ExpenseApproverOverride::query()->orderBy('created_at')->orderBy('id')->paginate(self::PER_PAGE, pageName: 'approvers')->withQueryString();
        $people = $this->roster->findMany(array_values(array_unique([
            ...array_map(fn (ExpenseApproverOverride $override): string => $override->employee_id, $page->items()),
            ...array_map(fn (ExpenseApproverOverride $override): string => $override->approver_employee_id, $page->items()),
        ])));

        return $page->through(fn (ExpenseApproverOverride $override): array => [
            'employeeId' => $override->employee_id,
            'employee' => $people[$override->employee_id]->name ?? '',
            'approverId' => $override->approver_employee_id,
            'approver' => $people[$override->approver_employee_id]->name ?? '',
        ]);
    }
}
