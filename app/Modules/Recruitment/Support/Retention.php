<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Context;
use Throwable;

/**
 * The clocks of a company's candidates (design §6.9), of those the retention runs on (Candidate::subjectToRetention):
 *
 * - The base clock starts at the person's last disposition (the latest `disposed_at` of their applications), or later when a
 *   person the company hired left it (`employment_ended_at`, I4), or when a return unblocked them (`retention_starts_at`, set by Apply, AddCandidateManually and ApplyInternally), or when they were
 *   added if no application of theirs ended; it runs `retention_months`.
 * - A valid consent to the talent pool runs `talent_pool_months` from its latest giving (a renewal is a new row). It never
 *   ends the data before the base clock does: the later of the two blocks the person.
 * - Once blocked, `block_days` later they are erased.
 *
 * A demo company is left out: its reset rebuilds it.
 */
final readonly class Retention
{
    /**
     * When the base clock starts, for a row of `candidates`. Postgres' GREATEST skips the nulls. When they were added counts
     * only without any disposition: a merged person (MergeCandidates) may hold dispositions older than their row.
     */
    private const string BASE = 'GREATEST(candidates.retention_starts_at, candidates.employment_ended_at, COALESCE((SELECT max(applications.disposed_at) FROM applications WHERE applications.candidate_id = candidates.id), candidates.created_at))';

    /** The latest valid consent to the talent pool, for a row of `candidates`; null without one. */
    private const string POOL = "(SELECT max(candidate_consents.given_at) FROM candidate_consents WHERE candidate_consents.candidate_id = candidates.id AND candidate_consents.purpose = 'talent_pool' AND candidate_consents.revoked_at IS NULL)";

    /** The reminder to renew the talent pool leaves this many days before it ends. */
    public const int REMIND_DAYS = 30; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Companies $companies, private DemoCompanies $demos) {}

    /**
     * Runs `$work` in each company with candidates and settings, but the demo, as the system; one company's failure never
     * stops the others.
     *
     * @param  Closure(RecruitmentSetting, string): int  $work  how many people it changed
     * @return int how many in all
     */
    public function inEachCompany(Closure $work, bool $skipStopped = false): int
    {
        $total = 0;

        foreach (Candidate::query()->withoutGlobalScopes()->distinct()->orderBy('tenant_id')->pluck('tenant_id') as $tenantId) {
            if (! is_string($tenantId) || $this->demos->isDemo($tenantId)) {
                continue;
            }

            try {
                Context::scope(function () use ($tenantId, $work, $skipStopped, &$total): void {
                    $company = $this->companies->enter($tenantId);
                    $setting = RecruitmentSetting::query()->first();

                    if ($setting !== null && ! ($skipStopped && $company->stopped('recruitment'))) {
                        $total += $work($setting, $tenantId);
                    }
                }, ['user_id' => null]);
            } catch (Throwable $failure) {
                report($failure);
            }
        }

        return $total;
    }

    /**
     * Whom the clock reached and is not blocked yet.
     *
     * @return Builder<Candidate>
     */
    public function expired(RecruitmentSetting $setting): Builder
    {
        return Candidate::subjectToRetention()->whereNull('blocked_at')
            ->whereRaw('GREATEST('.self::BASE.' + make_interval(months => ?), '.self::POOL.' + make_interval(months => ?)) <= ?', [$setting->retention_months, $setting->talent_pool_months, CarbonImmutable::now()]);
    }

    /**
     * Whom the block already kept `block_days`: they are erased.
     *
     * @return Builder<Candidate>
     */
    public function erasable(RecruitmentSetting $setting): Builder
    {
        return Candidate::subjectToRetention()->whereNotNull('blocked_at')->where('blocked_at', '<=', CarbonImmutable::now()->subDays($setting->block_days));
    }

    /**
     * The consents to the talent pool that end within REMIND_DAYS and were not reminded: each the latest of its person, who
     * has an email, is not blocked, and whose data the talent pool keeps (it ends after the base clock), so «we will erase
     * your data when it ends» is true.
     *
     * @return Builder<CandidateConsent>
     */
    public function renewable(RecruitmentSetting $setting): Builder
    {
        $now = CarbonImmutable::now();
        $months = $setting->talent_pool_months;

        return CandidateConsent::query()->where('purpose', ConsentPurpose::TalentPool)->whereNull('revoked_at')->whereNull('renewal_reminded_at')
            ->whereRaw('given_at + make_interval(months => ?) > ?', [$months, $now])
            ->whereRaw('given_at + make_interval(months => ?) <= ?', [$months, $now->addDays(self::REMIND_DAYS)])
            ->whereNotExists(fn (QueryBuilder $newer) => $newer->from('candidate_consents as newer')->whereColumn('newer.candidate_id', 'candidate_consents.candidate_id')
                ->where('newer.purpose', ConsentPurpose::TalentPool->value)->whereNull('newer.revoked_at')->whereColumn('newer.given_at', '>', 'candidate_consents.given_at'))
            ->whereIn('candidate_id', $this->keptByPool($setting)->select('id')->whereNull('blocked_at')->whereNotNull('email'));
    }

    /** Whether the talent pool is what keeps the person's data, so it is erased when the pool ends (the status page says so). */
    public function poolKeepsData(RecruitmentSetting $setting, string $candidateId): bool
    {
        return $this->keptByPool($setting)->whereKey($candidateId)->exists();
    }

    /**
     * Whom the retention runs on and whose valid talent pool ends after the base clock: the pool is what keeps their data.
     *
     * @return Builder<Candidate>
     */
    private function keptByPool(RecruitmentSetting $setting): Builder
    {
        return Candidate::subjectToRetention()
            ->whereRaw(self::BASE.' + make_interval(months => ?) <= '.self::POOL.' + make_interval(months => ?)', [$setting->retention_months, $setting->talent_pool_months]);
    }
}
