<?php

declare(strict_types=1);

namespace App\Modules\Leave\Actions;

use App\Actions\RecordAudit;
use App\Modules\Leave\Enums\EntryKind;
use App\Modules\Leave\Enums\Tranche;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveEntry;
use App\Modules\Leave\Models\LeavePolicy;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Support\EmployeeLock;
use App\Modules\Leave\Support\PolicyResolver;
use App\Modules\Leave\Support\PolicyTerms;
use App\Modules\Leave\Support\StartDateCorrection;
use App\Modules\Organization\Contracts\Seniority;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RH confirms a corrected start date (criterio C-21): each period it places on another year moves to it, with the days of
 * that year under the policy it was granted with (criterio C-15) and an adjustment of the ledger signed by RH for the
 * difference; its statement is issued again for the person to acknowledge. What it cannot place stays as it is: RH has
 * looked at it. Then whatever the date makes due is granted. Once: a confirmed review changes nothing.
 */
final readonly class ConfirmStartDate
{
    public function __construct(private Seniority $seniority, private RecordAudit $audit, private GrantEntitlements $grant) {}

    /**
     * @throws ModelNotFoundException<LeaveStartDateReview> when it is not of the current company
     */
    public function handle(string $reviewId, int $by): LeaveStartDateReview
    {
        $moved = 0;
        $days = 0;

        $review = DB::transaction(function () use ($reviewId, $by, &$moved, &$days): LeaveStartDateReview {
            $employeeId = LeaveStartDateReview::query()->findOrFail($reviewId, ['id', 'employee_id'])->employee_id;
            EmployeeLock::of($employeeId);
            $review = LeaveStartDateReview::query()->lockForUpdate()->findOrFail($reviewId);

            if ($review->confirmed_at !== null) {
                return $review;
            }

            $start = $this->seniority->startDatesFor([$employeeId])[$employeeId] ?? null;
            $moves = $start === null ? [] : StartDateCorrection::plan($start, LeaveEntitlement::query()->where('employee_id', $employeeId)->get())['moves'];

            foreach ($moves as ['period' => $period, 'years' => $years]) {
                $days += $this->move($period, $years, $by);
                $moved++;
            }

            $review->update(['confirmed_at' => now(), 'confirmed_by' => $by]);
            $this->audit->handle('leave.start_date_confirmed', $review, ['employee_id' => $employeeId, 'periods' => $moved, 'days' => $days]);

            return $review;
        });

        if ($review->wasChanged('confirmed_at')) {
            Log::info('leave.start_date_confirmed', ['employee_id' => $review->employee_id, 'periods' => $moved, 'days' => $days]);
            // What the date now makes due: the anniversary a period left when it moved down a year.
            $this->grant->grantFor($review->employee_id);
        }

        return $review;
    }

    /**
     * @return int the days the period gained (or lost, below zero)
     */
    private function move(LeaveEntitlement $period, int $years, int $by): int
    {
        $from = $period->years_of_service;
        $change = ['years_of_service' => $years];
        $gained = 0;

        // Days loaded as an opening balance are the company's own count: only the year changes.
        if ($period->source === LeaveEntitlement::ANNIVERSARY) {
            $days = $this->termsOf($period)->daysFor($years, $period->anniversary_on);
            $change += ['statutory_days' => $days['statutory'], 'extra_days' => $days['extra']];

            foreach ([[Tranche::Statutory, $days['statutory'] - $period->statutory_days], [Tranche::Extra, $days['extra'] - $period->extra_days]] as [$tranche, $delta]) {
                if ($delta !== 0) {
                    LeaveEntry::query()->create([
                        'tenant_id' => $period->tenant_id, 'employee_id' => $period->employee_id, 'leave_entitlement_id' => $period->id, 'kind' => EntryKind::Adjustment,
                        'tranche' => $tranche, 'days' => $delta, 'recorded_by' => $by, 'note' => "Fecha de ingreso corregida: el periodo del año {$from} pasa a ser del año {$years}.",
                    ]);
                    $gained += $delta;
                }
            }
        }

        $period->update($change);
        LeaveStatement::query()->where('leave_entitlement_id', $period->id)->update(['issued_at' => now(), 'acknowledged_at' => null]);

        return $gained;
    }

    private function termsOf(LeaveEntitlement $period): PolicyTerms
    {
        $policy = $period->leave_policy_id === null ? null : LeavePolicy::query()->with('rows')->find($period->leave_policy_id);

        return $policy === null ? PolicyTerms::statutory(LeaveSetting::query()->sole()->statutory_work_week) : PolicyResolver::termsOf($policy);
    }
}
