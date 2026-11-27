<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\ExpenseApproverOverride;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Leave\Contracts\Absences;
use App\Modules\Organization\Contracts\ReportingLines;
use App\Modules\Organization\Contracts\Roster;
use Carbon\CarbonImmutable;

/**
 * Who approves the expenses of a person (diseño §5.4): their reporting line from the direct manager up, with the
 * approver the company set for them in place of the first level only. Nobody approves their own request; whoever is
 * inactive or away that day is skipped, and with nobody left the request goes to accounting.
 */
final readonly class ApprovalChain
{
    public function __construct(private ReportingLines $lines, private Roster $roster, private Absences $absences) {}

    public function for(string $employeeId, int $amountCents): ApprovalPlan
    {
        $settings = ExpenseSetting::forCurrent();
        $aboveThreshold = $settings->threshold_cents !== null && $amountCents > $settings->threshold_cents;

        return new ApprovalPlan($settings->approval_levels + ($aboveThreshold ? 1 : 0), $this->approversOf($employeeId));
    }

    /**
     * The next approver after `$currentApproverId` (from the first when null, or when they are no longer in the line) who
     * is active and not away on `$today`; null when nobody is left: the request goes to accounting.
     */
    public function nextFrom(string $employeeId, ?string $currentApproverId, CarbonImmutable $today): ?string
    {
        $approvers = $this->approversOf($employeeId);
        $current = $currentApproverId === null ? false : array_search($currentApproverId, $approvers, true);
        $candidates = $current === false ? $approvers : array_slice($approvers, $current + 1);

        if ($candidates === []) {
            return null;
        }

        $people = $this->roster->findMany($candidates);
        $away = $this->absences->absentOn($today, $candidates);

        foreach ($candidates as $id) {
            if (($people[$id]->active ?? false) && ! in_array($id, $away, true)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Who approves for the person, from the first level up, whether they are active or away.
     *
     * @return list<string>
     */
    public function approversOf(string $employeeId): array
    {
        $chain = $this->lines->chainOf($employeeId);
        $override = ExpenseApproverOverride::query()->where('employee_id', $employeeId)->value('approver_employee_id');

        if (is_string($override)) {
            $chain[0] = $override;
        }

        return array_values(array_unique(array_filter($chain, fn (string $id): bool => $id !== $employeeId)));
    }
}
