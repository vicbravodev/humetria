<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Contracts\RecruitmentStanding;
use App\Modules\Recruitment\Data\RecruitmentStandingData;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Vacancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/** The counts of the current company's recruitment, each one query, and the median time to fill of the last 12 months. */
final readonly class EloquentRecruitmentStanding implements RecruitmentStanding
{
    public function __construct(private Metrics $metrics) {}

    /** An ARCO request is due soon with this many days or less left. */
    public const int DUE_SOON_DAYS = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** An application nobody has moved is waiting for its review after this many days. */
    private const int REVIEW_DAYS = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function current(): RecruitmentStandingData
    {
        $active = Application::query()
            ->join('pipeline_stages', 'pipeline_stages.id', '=', 'applications.pipeline_stage_id')
            ->join('vacancies', 'vacancies.id', '=', 'applications.vacancy_id')
            ->where('vacancies.status', VacancyStatus::Open->value)
            ->where('applications.disposition', Disposition::Active->value);
        $stages = [];

        // ponytail: one count per type (six), typed by the database; a grouped query if the stages ever multiply.
        foreach (StageType::cases() as $type) {
            $stages[$type->value] = (clone $active)->where('pipeline_stages.type', $type->value)->count();
        }

        $dueBy = CarbonImmutable::now(config()->string('app.display_timezone'))->addDays(self::DUE_SOON_DAYS)->toDateString();
        $withoutRange = fn (): EloquentBuilder => Vacancy::query()->where('status', '<>', VacancyStatus::Closed->value)
            ->where(fn (EloquentBuilder $missing) => $missing->whereNull('salary_min_cents')->orWhereNull('salary_max_cents')->orWhereNull('salary_unit'));
        $interviews = Interview::query()->join('applications', 'applications.id', '=', 'interviews.application_id')->where('applications.disposition', Disposition::Active->value)
            ->whereNull('interviews.cancelled_at');

        return new RecruitmentStandingData(
            Vacancy::query()->where('status', VacancyStatus::Open->value)->count(),
            $stages,
            Requisition::query()->where('status', RequisitionStatus::Pending->value)->count(),
            Offer::query()->where('status', OfferStatus::Sent->value)->count(),
            DataRequest::owed()->where('due_on', '<=', $dueBy)->count(),
            (clone $interviews)->where('interviews.starts_at', '>', CarbonImmutable::now())->count(),
            (clone $interviews)->where('interviews.starts_at', '<=', CarbonImmutable::now())
                ->join('interview_interviewers', 'interview_interviewers.interview_id', '=', 'interviews.id')
                ->whereNotExists(fn (Builder $sent) => $sent->selectRaw('1')->from('scorecards')->whereColumn('scorecards.interview_id', 'interviews.id')
                    ->whereColumn('scorecards.interviewer_key', 'interview_interviewers.interviewer_key')->whereNotNull('scorecards.submitted_at'))
                ->count(),
            Offer::query()->where('status', OfferStatus::PendingApproval->value)->count(),
            Application::query()->where('disposition', Disposition::Hired->value)
                ->where('disposed_at', '>=', CarbonImmutable::now(config()->string('app.display_timezone'))->startOfMonth()->utc())->count(),
            $this->metrics->timeToFill(new MetricsFilter(null, null, CarbonImmutable::now()->subYear(), CarbonImmutable::now())),
            $this->erasedThisMonth(),
            $withoutRange()->count(),
            $withoutRange()->orderBy('created_at')->orderBy('id')->first(['id'])?->id,
            (clone $active)->where('pipeline_stages.type', StageType::Applied->value)->where('applications.applied_at', '<', CarbonImmutable::now()->subDays(self::REVIEW_DAYS))->count(),
        );
    }

    /** The blocked whose `block_days` end before the month ends in the company's zone: the retention erases them by then. */
    private function erasedThisMonth(): int
    {
        $days = RecruitmentSetting::query()->value('block_days');

        return is_int($days) ? Candidate::query()->whereNotNull('blocked_at')
            ->where('blocked_at', '<=', CarbonImmutable::now(config()->string('app.display_timezone'))->endOfMonth()->utc()->subDays($days))->count() : 0;
    }
}
