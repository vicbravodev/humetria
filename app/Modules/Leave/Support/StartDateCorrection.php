<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Organization\Contracts\Seniority;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * What a corrected start date (hire date or recognized seniority) does to the periods already granted with the earlier one
 * (criterio C-21). Each period of the current relation is placed on the anniversary of the new date nearest to its own: when
 * that is its own year (a correction of some days), it stays as it is; when the year changes and its day is that
 * anniversary, it moves to that year; any other is left for RH to look at. Nothing moves until RH confirms the date.
 */
final readonly class StartDateCorrection
{
    public function __construct(private Seniority $seniority, private CurrentTenant $tenant) {}

    /**
     * @param  iterable<LeaveEntitlement>  $periods  the person's
     * @return array{moves: list<array{period: LeaveEntitlement, years: int}>, unplaced: list<LeaveEntitlement>}
     */
    public static function plan(CarbonImmutable $start, iterable $periods): array
    {
        $moves = [];
        $unplaced = [];

        foreach ($periods as $period) {
            $anniversary = $period->anniversary_on;

            // A period on or before the start belongs to an earlier relation: whoever came back with a new date.
            if ($anniversary->toDateString() <= $start->toDateString()) {
                continue;
            }

            $years = self::nearestYear($start, $anniversary);

            if ($years === $period->years_of_service) {
                continue;
            }

            if ($start->addYearsNoOverflow($years)->toDateString() === $anniversary->toDateString()) {
                $moves[] = ['period' => $period, 'years' => $years];
            } else {
                $unplaced[] = $period;
            }
        }

        return ['moves' => $moves, 'unplaced' => $unplaced];
    }

    /**
     * After the daily grant reads a person's periods: when their start date leaves any period out of its year, RH is asked
     * to look at it, once per start date.
     *
     * @param  iterable<LeaveEntitlement>  $periods  the person's
     */
    public function raise(string $employeeId, CarbonImmutable $start, iterable $periods): void
    {
        $plan = self::plan($start, $periods);

        if ($plan['moves'] === [] && $plan['unplaced'] === []) {
            return;
        }

        $review = LeaveStartDateReview::query()->firstOrCreate(['employee_id' => $employeeId, 'start_on' => $start->toDateString()], ['tenant_id' => $this->tenant->id()]);

        if ($review->wasRecentlyCreated) {
            Log::info('leave.start_date_review_raised', ['employee_id' => $employeeId]);
        }
    }

    /**
     * The anniversaries of the periods of a person that their start date cannot place, for RH to look at.
     *
     * @return list<string>
     */
    public function unplaced(string $employeeId): array
    {
        $start = $this->seniority->startDatesFor([$employeeId])[$employeeId] ?? null;

        if ($start === null) {
            return [];
        }

        $periods = LeaveEntitlement::query()->where('employee_id', $employeeId)->orderBy('anniversary_on')->get();

        return array_map(fn (LeaveEntitlement $period): string => $period->anniversary_on->toDateString(), self::plan($start, $periods)['unplaced']);
    }

    /** The year of service whose anniversary is nearest to the day: of two at the same distance, the later. Never before the first. */
    private static function nearestYear(CarbonImmutable $start, CarbonImmutable $day): int
    {
        $limit = $day->addMonthsNoOverflow(6)->toDateString();
        $years = 1;

        while ($start->addYearsNoOverflow($years + 1)->toDateString() <= $limit) {
            $years++;
        }

        return $years;
    }
}
