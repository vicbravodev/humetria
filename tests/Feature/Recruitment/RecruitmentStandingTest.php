<?php

declare(strict_types=1);

use App\Modules\Recruitment\Contracts\RecruitmentStanding;
use App\Modules\Recruitment\Data\RecruitmentStandingData;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Support\EloquentRecruitmentStanding;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Recruitment\ApplicationFactory;
use Database\Factories\Recruitment\DataRequestFactory;
use Database\Factories\Recruitment\InterviewFactory;
use Database\Factories\Recruitment\InterviewInterviewerFactory;
use Database\Factories\Recruitment\OfferFactory;
use Database\Factories\Recruitment\PipelineStageFactory;
use Database\Factories\Recruitment\RequisitionFactory;
use Database\Factories\Recruitment\ScorecardFactory;
use Database\Factories\Recruitment\StageTransitionFactory;
use Database\Factories\Recruitment\VacancyFactory;

mutates(EloquentRecruitmentStanding::class);

beforeEach(function (): void {
    // 23:30 in Mexico City is already the 27th in UTC: the days left of a request are counted in the display zone.
    $this->travelTo('2026-11-27 05:30:00');
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
    $this->standing = resolve(RecruitmentStanding::class);
});

/** @return array<string, int> every stage at zero but the ones given */
function stagesWith(array $counts = []): array
{
    return [...array_fill_keys(array_map(fn (StageType $type): string => $type->value, StageType::cases()), 0), ...$counts];
}

/** Applications of `$tenant` in a stage of `$type` of `$vacancy`. */
function applicationsIn(Tenant $tenant, string $vacancyId, StageType $type, int $count, ?Closure $state = null): void
{
    $stage = PipelineStageFactory::new()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancyId, 'pipeline_template_id' => null, 'type' => $type]);
    $factory = ApplicationFactory::new()->count($count);

    ($state === null ? $factory : $state($factory))->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancyId, 'pipeline_stage_id' => $stage->id]);
}

it('tells a company with nothing yet', function (): void {
    workIn($this->a);

    expect($this->standing->current())->toEqual(new RecruitmentStandingData(0, stagesWith(), 0, 0, 0, 0, 0));
});

it('counts the open vacancies, the active applications by stage, the pending requisitions, the offers awaiting an answer and the ARCO requests due soon, only of the current company', function (): void {
    foreach ([$this->a, $this->b] as $tenant) {
        $open = VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id]);
        $second = VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id]);
        applicationsIn($tenant, $open->id, StageType::Applied, 3);
        applicationsIn($tenant, $second->id, StageType::Interview, 2);
        // Out of the count: decided applications, and the ones of a vacancy that is not open.
        applicationsIn($tenant, $open->id, StageType::Screening, 2, fn ($factory) => $factory->rejected());
        foreach ([VacancyStatus::Draft, VacancyStatus::Paused, VacancyStatus::Closed] as $status) {
            applicationsIn($tenant, VacancyFactory::new()->createOne(['tenant_id' => $tenant->id, 'status' => $status])->id, StageType::Offer, 1);
        }

        RequisitionFactory::new()->count(2)->create(['tenant_id' => $tenant->id]);
        RequisitionFactory::new()->approved()->create(['tenant_id' => $tenant->id]);

        OfferFactory::new()->sent()->create(['tenant_id' => $tenant->id]);
        OfferFactory::new()->create(['tenant_id' => $tenant->id]);
        OfferFactory::new()->sent()->accepted()->create(['tenant_id' => $tenant->id]);

        // Today is the 26th where the company is: 5 days left (the 1st) counts, 6 (the 2nd) does not, and an overdue one still does.
        DataRequestFactory::new()->create(['tenant_id' => $tenant->id, 'due_on' => '2026-12-01']);
        DataRequestFactory::new()->create(['tenant_id' => $tenant->id, 'due_on' => '2026-11-20']);
        DataRequestFactory::new()->create(['tenant_id' => $tenant->id, 'due_on' => '2026-12-02']);
        DataRequestFactory::new()->answered()->create(['tenant_id' => $tenant->id, 'due_on' => '2026-11-28']);
    }
    // Only B has more.
    VacancyFactory::new()->open()->count(4)->create(['tenant_id' => $this->b->id]);

    workIn($this->a);

    // Every count this test is about; the vacancies without their range (all of these) are counted in their own test.
    $expected = get_object_vars(new RecruitmentStandingData(2, stagesWith(['applied' => 3, 'interview' => 2]), 2, 1, 2, 0, 0));

    expect($this->standing->current())->toMatchObject(array_diff_key($expected, ['vacanciesWithoutRange' => true, 'vacancyWithoutRangeId' => true]));
});

it('counts the interviews still to come and the scorecards still owed of the ones held, of applications in the process, only of the current company', function (): void {
    foreach ([$this->a, $this->b] as $tenant) {
        $vacancy = VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id]);
        $active = ApplicationFactory::new()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id]);
        $rejected = ApplicationFactory::new()->rejected()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id]);
        $held = InterviewFactory::new()->createOne(['tenant_id' => $tenant->id, 'application_id' => $active->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour()]);
        InterviewFactory::new()->count(2)->create(['tenant_id' => $tenant->id, 'application_id' => $active->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
        InterviewFactory::new()->createOne(['tenant_id' => $tenant->id, 'application_id' => $rejected->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
        // Three on the one held: one sent, two still owed.
        foreach (['user:1', 'user:2', 'user:3'] as $key) {
            InterviewInterviewerFactory::new()->createOne(['tenant_id' => $tenant->id, 'interview_id' => $held->id, 'interviewer_key' => $key]);
        }
        ScorecardFactory::new()->createOne(['tenant_id' => $tenant->id, 'interview_id' => $held->id, 'interviewer_key' => 'user:1']);
    }

    workIn($this->a);

    expect($this->standing->current())->toMatchObject(['interviewsUpcoming' => 2, 'scorecardsPending' => 2]);
});

it('tells the median time to fill of the offers accepted in the last 12 months, of this company only', function (): void {
    foreach ([$this->a, $this->b] as $tenant) {
        workIn($tenant);
        $vacancy = VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id, 'published_at' => '2026-09-01 18:00:00']);

        // 30 and 40 days; one accepted 13 months ago does not count.
        foreach (['2026-10-01 18:00:00', '2026-10-11 18:00:00', '2025-10-01 18:00:00'] as $day) {
            StageTransitionFactory::new()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'event' => TransitionEvent::Accepted, 'from_type' => StageType::Offer, 'to_type' => StageType::Offer, 'occurred_at' => $day]);
        }
    }

    workIn($this->a);
    expect($this->standing->current()->timeToFillDays)->toBe(35.0);

    workIn(Tenant::factory()->create());
    expect($this->standing->current()->timeToFillDays)->toBeNull();
});

it('counts the blocked candidates the retention erases before the month ends in Mexico, of this company only', function (): void {
    foreach ([$this->a, $this->b] as $tenant) {
        Database\Factories\Recruitment\RecruitmentSettingFactory::new()->createOne(['tenant_id' => $tenant->id, 'block_days' => 30]);

        // Erased on November 19 (overdue, the next run), on the 29th, and at 23:00 of the 30th in Mexico; the fourth on December 1.
        foreach (['2026-10-20 18:00:00', '2026-10-30 18:00:00', '2026-11-01 05:00:00', '2026-11-01 07:00:00'] as $blocked) {
            Database\Factories\Recruitment\CandidateFactory::new()->createOne(['tenant_id' => $tenant->id, 'blocked_at' => $blocked]);
        }

        Database\Factories\Recruitment\CandidateFactory::new()->createOne(['tenant_id' => $tenant->id]);
    }

    workIn($this->a);
    expect($this->standing->current()->candidatesErasedThisMonth)->toBe(3);

    workIn(Tenant::factory()->create());
    expect($this->standing->current()->candidatesErasedThisMonth)->toBe(0);
});

it('counts the vacancies not closed without their whole salary range, the oldest first, only of the current company', function (): void {
    foreach ([$this->b, $this->a] as $tenant) {
        $range = ['salary_min_cents' => 1_200_000, 'salary_max_cents' => 1_500_000, 'salary_unit' => 'MONTH'];
        // Complete: out, whatever its status.
        VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id, ...$range]);
        VacancyFactory::new()->createOne(['tenant_id' => $tenant->id, ...$range]);
        // A draft without any range, a paused one without its maximum, an open one without its unit: in.
        VacancyFactory::new()->createOne(['tenant_id' => $tenant->id, 'created_at' => now()->subDays(3)]);
        VacancyFactory::new()->createOne(['tenant_id' => $tenant->id, 'status' => VacancyStatus::Paused, ...$range, 'salary_max_cents' => null, 'created_at' => now()->subDays(2)]);
        VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id, ...$range, 'salary_unit' => null, 'created_at' => now()->subDay()]);
        // A closed one owes nothing.
        VacancyFactory::new()->createOne(['tenant_id' => $tenant->id, 'status' => VacancyStatus::Closed]);
    }

    workIn($this->a);
    $oldest = App\Modules\Recruitment\Models\Vacancy::query()->whereNull('salary_min_cents')->where('status', VacancyStatus::Draft)->sole();

    expect($this->standing->current())->toMatchObject(['vacanciesWithoutRange' => 3, 'vacancyWithoutRangeId' => $oldest->id]);

    workIn(Tenant::factory()->create());
    expect($this->standing->current())->toMatchObject(['vacanciesWithoutRange' => 0, 'vacancyWithoutRangeId' => null]);
});

it('counts the active applications of open vacancies still in their first stage after more than 5 days, only of the current company', function (): void {
    foreach ([$this->a, $this->b] as $tenant) {
        $open = VacancyFactory::new()->open()->createOne(['tenant_id' => $tenant->id]);
        // 5 days exactly is not yet; a second more is.
        applicationsIn($tenant, $open->id, StageType::Applied, 2, fn ($factory) => $factory->state(['applied_at' => now()->subDays(5)->subSecond()]));
        ApplicationFactory::new()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $open->id, 'pipeline_stage_id' => App\Modules\Recruitment\Models\PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $open->id)->sole()->id, 'applied_at' => now()->subDays(5)]);
        // Reviewed (moved on), decided, or of a vacancy that is not open: out.
        applicationsIn($tenant, $open->id, StageType::Screening, 1, fn ($factory) => $factory->state(['applied_at' => now()->subDays(9)]));
        ApplicationFactory::new()->rejected()->createOne(['tenant_id' => $tenant->id, 'vacancy_id' => $open->id, 'pipeline_stage_id' => App\Modules\Recruitment\Models\PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $open->id)->where('type', StageType::Applied->value)->sole()->id, 'applied_at' => now()->subDays(9)]);
        applicationsIn($tenant, VacancyFactory::new()->createOne(['tenant_id' => $tenant->id, 'status' => VacancyStatus::Paused])->id, StageType::Applied, 1, fn ($factory) => $factory->state(['applied_at' => now()->subDays(9)]));
    }

    workIn($this->a);
    expect($this->standing->current()->applicationsAwaitingReview)->toBe(2);

    workIn(Tenant::factory()->create());
    expect($this->standing->current()->applicationsAwaitingReview)->toBe(0);
});
