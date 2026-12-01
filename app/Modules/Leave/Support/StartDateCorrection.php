<?php

declare(strict_types=1);

namespace App\Modules\Leave\Support;

use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeavePolicy;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Leave\Models\LeaveTermination;
use App\Modules\Organization\Contracts\Seniority;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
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
     * @param  iterable<LeaveTermination>  $departures  the person's settled departures, not voided
     * @return array{moves: list<array{period: LeaveEntitlement, years: int}>, unplaced: list<LeaveEntitlement>}
     */
    public static function plan(CarbonImmutable $start, iterable $periods, iterable $departures): array
    {
        $ended = [];

        foreach ($departures as $departure) {
            if ($departure->terminated_on->toDateString() < $start->toDateString()) {
                $ended[] = $departure->terminated_on->toDateString();
            }
        }

        $moves = [];
        $unplaced = [];

        foreach ($periods as $period) {
            $anniversary = $period->anniversary_on;

            // A period on or before the start belongs to an earlier relation when a departure ended it (whoever came back with
            // a new date); else the date was moved past it, and RH looks at it.
            if ($anniversary->toDateString() <= $start->toDateString()) {
                if (array_filter($ended, fn (string $day): bool => $day >= $anniversary->toDateString()) === []) {
                    $unplaced[] = $period;
                }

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
     * @param  iterable<LeaveTermination>  $departures  the person's settled departures, not voided
     */
    public function raise(string $employeeId, CarbonImmutable $start, iterable $periods, iterable $departures): void
    {
        $plan = self::plan($start, $periods, $departures);

        if ($plan['moves'] === [] && $plan['unplaced'] === []) {
            return;
        }

        $review = LeaveStartDateReview::query()->firstOrCreate(['employee_id' => $employeeId, 'start_on' => $start->toDateString()], ['tenant_id' => $this->tenant->id(), 'raised_at' => now()]);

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

        return array_map(fn (LeaveEntitlement $period): string => $period->anniversary_on->toDateString(), self::plan($start, $periods, self::departuresOf($employeeId))['unplaced']);
    }

    /**
     * The open review of a person for their record: the date to confirm, the one their periods were granted with, what it
     * does to each period of the current relation and what it cannot place. Null when there is none.
     *
     * @return array{id: string, startOn: string, previousOn: string|null, periods: list<array{anniversaryOn: string, fromYears: int, toYears: int, fromDays: int, toDays: int}>, unplaced: list<string>, canConfirm: bool}|null
     */
    public function review(string $employeeId, ?CarbonImmutable $start, bool $canConfirm): ?array
    {
        if ($start === null) {
            return null;
        }

        $review = LeaveStartDateReview::query()->where('employee_id', $employeeId)->whereNull('confirmed_at')->latest('raised_at')->first();

        if ($review === null) {
            return null;
        }

        $periods = LeaveEntitlement::query()->where('employee_id', $employeeId)->orderBy('anniversary_on')->get();
        $plan = self::plan($start, $periods, self::departuresOf($employeeId));
        $moves = [];

        foreach ($plan['moves'] as ['period' => $period, 'years' => $years]) {
            $moves[$period->id] = $years;
        }

        $placed = $periods->reject(fn (LeaveEntitlement $period): bool => in_array($period, $plan['unplaced'], true) || $period->anniversary_on->toDateString() <= $start->toDateString());
        $first = $placed->first();

        return [
            'id' => $review->id,
            'startOn' => $start->toDateString(),
            'previousOn' => $first === null ? null : $first->anniversary_on->subYearsNoOverflow($first->years_of_service)->toDateString(),
            'periods' => array_values($placed->map(function (LeaveEntitlement $period) use ($moves): array {
                $years = $moves[$period->id] ?? $period->years_of_service;
                $days = self::daysOf($period, $years);

                return [
                    'anniversaryOn' => $period->anniversary_on->toDateString(), 'fromYears' => $period->years_of_service, 'toYears' => $years,
                    'fromDays' => $period->statutory_days + $period->extra_days, 'toDays' => $days['statutory'] + $days['extra'],
                ];
            })->all()),
            'unplaced' => array_map(fn (LeaveEntitlement $period): string => $period->anniversary_on->toDateString(), $plan['unplaced']),
            'canConfirm' => $canConfirm,
        ];
    }

    /**
     * The days a period holds as a given year of service: an anniversary's, those of that year under the policy it was
     * granted with (criterio C-15); an opening balance keeps the company's own count.
     *
     * @return array{statutory: int, extra: int}
     */
    public static function daysOf(LeaveEntitlement $period, int $years): array
    {
        if ($period->source !== LeaveEntitlement::ANNIVERSARY || $years === $period->years_of_service) {
            return ['statutory' => $period->statutory_days, 'extra' => $period->extra_days];
        }

        $policy = $period->leave_policy_id === null ? null : LeavePolicy::query()->with('rows')->find($period->leave_policy_id);
        $terms = $policy === null ? PolicyTerms::statutory(LeaveSetting::query()->sole()->statutory_work_week) : PolicyResolver::termsOf($policy);

        return $terms->daysFor($years, $period->anniversary_on);
    }

    /**
     * The settled departures of a person, not voided: the relations they ended.
     *
     * @return Collection<int, LeaveTermination>
     */
    public static function departuresOf(string $employeeId): Collection
    {
        return LeaveTermination::query()->where('employee_id', $employeeId)->whereNotNull('settled_at')->whereNull('voided_at')->get(['employee_id', 'terminated_on', 'returned_on']);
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
