<?php

declare(strict_types=1);

namespace App\Modules\Leave\Actions;

use App\Modules\Leave\Jobs\SendDaysGranted;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveTermination;
use App\Modules\Leave\Support\PeriodWindow;
use App\Modules\Leave\Support\PolicyResolver;
use App\Modules\Leave\Support\PolicyTerms;
use App\Modules\Leave\Support\StartDateCorrection;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Contracts\Seniority;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The daily grant, for every company that uses Vacaciones: each active person gets the period of every anniversary from
 * the day the company started (criterio C-21) up to today that they do not have yet. So a day it did not run is made up
 * the next one, and running it again changes nothing. Anniversaries before the start are never granted: they come in as
 * opening balances. Whoever has no start date gets nothing and is counted, so RH completes it.
 */
final readonly class GrantEntitlements
{
    public function __construct(
        private Companies $companies,
        private WorkCenters $workCenters,
        private Roster $roster,
        private Seniority $seniority,
        private PolicyResolver $policies,
        private GrantEntitlement $grant,
        private ExpireExtraDays $expire,
        private WarnExpiringExtraDays $warn,
        private StartDateCorrection $correction,
    ) {}

    /**
     * @return int how many periods were granted
     */
    public function handle(): int
    {
        $granted = 0;

        foreach (LeaveSetting::query()->withoutGlobalScopes()->get(['tenant_id']) as $company) {
            try {
                // Each in its own company, as the system.
                Context::scope(function () use ($company, &$granted): void {
                    $granted += $this->grantIn($company->tenant_id);
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                // One company's failure never keeps the others from getting their periods.
                report($failure);
            }
        }

        Log::info('leave.entitlements_granted', ['granted' => $granted]);

        return $granted;
    }

    /**
     * The active people of the current company with no hire date nor recognized seniority: nothing can be granted to
     * them until RH completes it.
     *
     * @return list<string>
     */
    public function missingStartDate(): array
    {
        $active = $this->activeIds();

        return array_values(array_diff($active, array_keys($this->seniority->startDatesFor($active))));
    }

    /**
     * The periods one person of the current company is due and does not have, the same rule as the daily grant: so whoever
     * joins (or comes back) with seniority has their days at once. Nothing when the company does not use Vacaciones.
     *
     * @return int how many periods were granted
     */
    public function grantFor(string $employeeId): int
    {
        if (! LeaveSetting::query()->exists()) {
            return 0;
        }

        $setting = LeaveSetting::query()->sole();
        $start = $this->seniority->startDatesFor([$employeeId])[$employeeId] ?? null;

        if ($start === null) {
            return 0;
        }

        $terms = $this->policies->for([$employeeId])[$employeeId] ?? PolicyTerms::statutory($setting->statutory_work_week);
        $periods = LeaveEntitlement::query()->where('employee_id', $employeeId)->get(['employee_id', 'years_of_service', 'anniversary_on']);
        $this->correction->raise($employeeId, $start, $periods);
        $away = LeaveTermination::query()->where('employee_id', $employeeId)->whereNotNull('settled_at')->whereNull('voided_at')->get(['employee_id', 'terminated_on', 'returned_on']);
        $granted = 0;

        foreach (self::due($start, $setting->tracking_since, PeriodWindow::today(), $periods, $away) as $years => $anniversary) {
            $granted += $this->grant->handle($employeeId, $years, $anniversary, $terms) === null ? 0 : 1;
        }

        return $granted;
    }

    private function grantIn(string $tenantId): int
    {
        if ($this->companies->enter($tenantId)->stopped('vacations')) {
            return 0;
        }

        $setting = LeaveSetting::query()->sole();
        $today = PeriodWindow::today();
        $active = $this->activeIds();
        $starts = $this->seniority->startDatesFor($active);
        $terms = $this->policies->for(array_keys($starts));
        // ponytail: reads every period and settled departure of the company once a day; narrow to the people with an anniversary due if it grows.
        $periods = LeaveEntitlement::query()->get(['employee_id', 'years_of_service', 'anniversary_on'])->groupBy('employee_id')->all();
        $away = LeaveTermination::query()->whereNotNull('settled_at')->whereNull('voided_at')->get(['employee_id', 'terminated_on', 'returned_on'])->groupBy('employee_id')->all();
        $granted = 0;

        foreach ($starts as $employeeId => $start) {
            $newest = null;
            $this->correction->raise($employeeId, $start, $periods[$employeeId] ?? []);

            foreach (self::due($start, $setting->tracking_since, $today, $periods[$employeeId] ?? [], $away[$employeeId] ?? []) as $years => $anniversary) {
                // Whoever the roster cannot place still has the law.
                $period = $this->grant->handle($employeeId, $years, $anniversary, $terms[$employeeId] ?? PolicyTerms::statutory($setting->statutory_work_week));
                $granted += $period === null ? 0 : 1;
                $newest = $period ?? $newest;
            }

            // A run that makes up several anniversaries tells only the newest: the days the person has to ask for now.
            if ($newest !== null) {
                SendDaysGranted::dispatch($tenantId, $newest->id)->delay(PortalNotice::morning(config()->string('app.display_timezone')));
            }
        }

        // After granting: the cap of each grant has already taken its part. Then who is about to lose extra days is warned.
        $this->expire->handle();
        $this->warn->handle();
        $missing = count($active) - count($starts);

        if ($missing > 0) {
            Log::info('leave.start_date_missing', ['people' => $missing]);
        }

        return $granted;
    }

    /**
     * The anniversaries of one person, since the company started up to today, that are due and have no period yet: the
     * periods that count are the ones of the current relation (whoever came back with a new hire date starts again from
     * the first year), and an anniversary of the time away after a settled departure, up to the day they came back, was
     * never worked (criterio C-07).
     *
     * @param  iterable<LeaveEntitlement>  $periods  the person's
     * @param  iterable<LeaveTermination>  $away  the person's settled departures, not voided
     * @return array<int, CarbonImmutable> by year of service
     */
    private static function due(CarbonImmutable $start, CarbonImmutable $since, CarbonImmutable $today, iterable $periods, iterable $away): array
    {
        $had = [];

        foreach ($periods as $period) {
            if ($period->anniversary_on->toDateString() > $start->toDateString()) {
                $had[$period->years_of_service] = true;
            }
        }

        return array_filter(PeriodWindow::anniversaries($start, $since, $today), function (CarbonImmutable $anniversary, int $years) use ($had, $away, $today): bool {
            $day = $anniversary->toDateString();

            foreach ($away as $departure) {
                if ($day > $departure->terminated_on->toDateString() && $day <= ($departure->returned_on ?? $today)->toDateString()) {
                    return false;
                }
            }

            return ! isset($had[$years]);
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @return list<string>
     */
    private function activeIds(): array
    {
        $centers = array_map(fn (WorkCenterSummary $center): string => $center->id, $this->workCenters->all());

        return array_merge(...array_values($this->roster->activeIdsInMany($centers)));
    }
}
