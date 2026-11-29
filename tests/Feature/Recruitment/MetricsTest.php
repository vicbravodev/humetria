<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\Metrics;
use App\Modules\Recruitment\Support\MetricsData;
use App\Modules\Recruitment\Support\MetricsFilter;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\RequisitionFactory;
use Inertia\Testing\AssertableInertia as Assert;

mutates(Metrics::class);

// Métricas (design §6.8): the standard definitions of the research §3.6 (ISO/TS 30430), each said on the screen. Everything
// comes from the history of the stages, which keeps vacancy, stage types, source, date, a copy of the application's id, its
// day of application and whether it was internal when the retention deletes the candidate, so the numbers never change for
// it. Counts of processes, not answers of people: no minimum per group. No rate can pass 100 %.

beforeEach(function (): void {
    // 18:00 in UTC is 12:00 in Mexico City.
    $this->travelTo('2026-11-27 18:00:00');
    $this->a = Tenant::factory()->create(['slug' => 'acme']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->careers = Source::system(SystemSource::CareersPage);
    $this->internal = Source::system(SystemSource::InternalCandidate);
    $this->referrals = Source::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Referidos']);
    $this->apodaca = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Planta Apodaca']);
    $this->escobedo = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'CEDIS Escobedo']);
});

/** A day at 12:00 in Mexico City, in UTC. */
function metricsDay(string $day): CarbonImmutable
{
    return CarbonImmutable::parse("{$day} 18:00:00", 'UTC');
}

/**
 * One application through the process: each step is [event, from, to, day]. Returns its candidate.
 *
 * @param  list<array{0: TransitionEvent, 1: ?StageType, 2: StageType, 3: string}>  $steps
 * @param  bool  $internal  someone of the company (an employee), whatever the source
 */
function metricsJourney(Vacancy $vacancy, Source $source, array $steps, Disposition $disposition, bool $internal = false): Candidate
{
    $candidate = Candidate::factory()->create(['tenant_id' => $vacancy->tenant_id]);
    $application = Application::factory()->create([
        'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'candidate_id' => $candidate->id, 'source_id' => $source->id,
        'employee_id' => $internal ? Employee::factory()->create(['tenant_id' => $vacancy->tenant_id])->id : null,
        'disposition' => $disposition, 'disposed_at' => $disposition === Disposition::Active ? null : now(), 'applied_at' => metricsDay($steps[0][3]),
    ]);

    foreach ($steps as [$event, $from, $to, $day]) {
        StageTransition::factory()->create([
            'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id, 'event' => $event,
            'from_type' => $from, 'to_type' => $to, 'source_id' => $source->id, 'occurred_at' => metricsDay($day),
        ]);
    }

    return $candidate;
}

/**
 * The year of the company: Mantenimiento in Apodaca came from a requisition approved on September 1; Almacén in Escobedo was
 * opened by RH on October 1. Six applications, three hired (one from inside), one offer declined.
 *
 * @return list<Candidate> the three no longer in the process, the ones the retention may delete
 */
function metricsYear(object $test): array
{
    $requisition = RequisitionFactory::new()->approved()->createOne(['tenant_id' => $test->a->id, 'work_center_id' => $test->apodaca->id, 'decided_at' => metricsDay('2026-09-01')]);
    $maintenance = Vacancy::factory()->open()->create([
        'tenant_id' => $test->a->id, 'work_center_id' => $test->apodaca->id, 'area' => 'Mantenimiento', 'origin' => VacancyOrigin::Requisition,
        'requisition_id' => $requisition->id, 'published_at' => metricsDay('2026-09-05'),
    ]);
    $warehouse = Vacancy::factory()->open()->create(['tenant_id' => $test->a->id, 'work_center_id' => $test->escobedo->id, 'area' => 'Almacén', 'published_at' => metricsDay('2026-10-01')]);
    [$applied, $moved, $offer, $accepted, $hired] = [TransitionEvent::Applied, TransitionEvent::Moved, TransitionEvent::Offer, TransitionEvent::Accepted, TransitionEvent::Hired];
    [$a, $s, $i, $e, $o, $h] = [StageType::Applied, StageType::Screening, StageType::Interview, StageType::Assessment, StageType::Offer, StageType::Hired];

    // Fill 30 days (September 1 to October 1), hire 21 (September 10 to October 1).
    metricsJourney($maintenance, $test->careers, [[$applied, null, $a, '2026-09-10'], [$moved, $a, $s, '2026-09-15'], [$moved, $s, $i, '2026-09-20'], [$offer, $i, $o, '2026-09-25'], [$accepted, $o, $o, '2026-10-01'], [$hired, $o, $h, '2026-10-05']], Disposition::Hired);
    // From inside: fill 40, hire 29.
    metricsJourney($maintenance, $test->internal, [[$applied, null, $a, '2026-09-12'], [$moved, $a, $s, '2026-09-14'], [$moved, $s, $i, '2026-09-18'], [$moved, $i, $e, '2026-09-22'], [$offer, $e, $o, '2026-09-28'], [$accepted, $o, $o, '2026-10-11'], [$hired, $o, $h, '2026-10-12']], Disposition::Hired, internal: true);
    $gone = [
        metricsJourney($maintenance, $test->careers, [[$applied, null, $a, '2026-09-15'], [$moved, $a, $s, '2026-09-16'], [TransitionEvent::Rejected, $s, $s, '2026-09-17']], Disposition::Rejected),
        // Straight to the interview, then the offer, declined.
        metricsJourney($warehouse, $test->referrals, [[$applied, null, $a, '2026-10-02'], [$moved, $a, $i, '2026-10-05'], [$offer, $i, $o, '2026-10-10'], [TransitionEvent::Declined, $o, $o, '2026-10-12'], [TransitionEvent::Rejected, $o, $o, '2026-10-20']], Disposition::Rejected),
        metricsJourney($warehouse, $test->careers, [[$applied, null, $a, '2026-10-05'], [TransitionEvent::Withdrawn, $a, $a, '2026-10-06']], Disposition::Withdrawn),
    ];
    // Fill 33 (October 1 to November 3), hire 31.
    metricsJourney($warehouse, $test->referrals, [[$applied, null, $a, '2026-10-03'], [$moved, $a, $s, '2026-10-04'], [$moved, $s, $i, '2026-10-06'], [$offer, $i, $o, '2026-10-15'], [$accepted, $o, $o, '2026-11-03'], [$hired, $o, $h, '2026-11-05']], Disposition::Hired);

    return $gone;
}

function metricsFor(?string $center = null, ?string $area = null, string $from = '2025-12-01', string $to = '2026-11-30'): MetricsData
{
    $zone = config()->string('app.display_timezone');

    return resolve(Metrics::class)->for(new MetricsFilter($center, $area, CarbonImmutable::parse($from, $zone)->startOfDay()->utc(), CarbonImmutable::parse($to, $zone)->endOfDay()->utc()));
}

it('computes each metric by its standard definition', function (): void {
    metricsYear($this);
    $metrics = metricsFor();

    expect($metrics->timeToFillDays)->toBe(33.0)
        ->and($metrics->timeToHireDays)->toBe(29.0)
        ->and($metrics->stageConversion)->toBe(['applied' => 6, 'screening' => 5, 'interview' => 4, 'assessment' => 4, 'offer' => 4, 'hired' => 3])
        ->and($metrics->hiresBySource)->toBe([['name' => 'Candidato interno', 'hires' => 1], ['name' => 'Página de empleos', 'hires' => 1], ['name' => 'Referidos', 'hires' => 1]])
        ->and($metrics->offersAnswered)->toBe(4)
        ->and($metrics->offersAccepted)->toBe(3)
        ->and($metrics->offerAcceptanceRate)->toBe(75.0)
        ->and($metrics->hires)->toBe(3)
        ->and($metrics->internalHires)->toBe(1)
        ->and($metrics->internalFillRate)->toBe(33.3)
        ->and($metrics->timeToFillByMonth)->toBe(['2026-10' => 35.0, '2026-11' => 33.0])
        ->and($metrics->empty())->toBeFalse();
});

it('metrics are identical before and after the candidates are deleted by retention', function (): void {
    $gone = metricsYear($this);
    // Accepted, then did not show up and was rejected: the retention deletes them too, and their sample stays.
    $o = StageType::Offer;
    $gone[] = metricsJourney(Vacancy::query()->where('area', 'Almacén')->firstOrFail(), $this->careers, [[TransitionEvent::Applied, null, StageType::Applied, '2026-10-04'], [TransitionEvent::Offer, StageType::Applied, $o, '2026-10-08'], [TransitionEvent::Accepted, $o, $o, '2026-10-09'], [TransitionEvent::Rejected, $o, $o, '2026-10-12']], Disposition::Rejected);
    $before = metricsFor();

    // Hire: [21, 29, 31, 5]; fill: [30, 40, 33, 8].
    expect($before->timeToHireDays)->toBe(25.0)->and($before->timeToFillDays)->toBe(31.5)->and($before->offerAcceptanceRate)->toBe(80.0);

    // What the retention deletes: the candidates with no application in the process nor hired, and their offers with them.
    Candidate::query()->whereKey(array_map(fn (Candidate $candidate): string => $candidate->id, $gone))->delete();

    expect(Application::query()->count())->toBe(3)
        ->and(StageTransition::query()->whereNull('application_id')->count())->toBe(14)
        ->and(metricsFor())->toEqual($before);
});

it('an application that goes back and forward counts once, and a second offer after a decline answers twice', function (): void {
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id, 'published_at' => metricsDay('2026-10-01')]);
    [$a, $s, $o, $h] = [StageType::Applied, StageType::Screening, StageType::Offer, StageType::Hired];
    metricsJourney($vacancy, $this->careers, [
        [TransitionEvent::Applied, null, $a, '2026-10-02'], [TransitionEvent::Moved, $a, $s, '2026-10-03'], [TransitionEvent::Moved, $s, $a, '2026-10-04'],
        [TransitionEvent::Moved, $a, $s, '2026-10-05'], [TransitionEvent::Offer, $s, $o, '2026-10-06'], [TransitionEvent::Declined, $o, $o, '2026-10-07'],
        [TransitionEvent::Accepted, $o, $o, '2026-10-09'], [TransitionEvent::Hired, $o, $h, '2026-10-10'],
    ], Disposition::Hired);

    $metrics = metricsFor();

    expect($metrics->stageConversion)->toBe(['applied' => 1, 'screening' => 1, 'interview' => 1, 'assessment' => 1, 'offer' => 1, 'hired' => 1])
        ->and($metrics->offersAnswered)->toBe(2)
        ->and($metrics->offersAccepted)->toBe(1)
        ->and($metrics->offerAcceptanceRate)->toBe(50.0);
});

it('someone of the company counts as an internal hire whatever the source they came by', function (): void {
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id, 'published_at' => metricsDay('2026-10-01')]);
    [$a, $o, $h] = [StageType::Applied, StageType::Offer, StageType::Hired];
    $steps = [[TransitionEvent::Applied, null, $a, '2026-10-02'], [TransitionEvent::Offer, $a, $o, '2026-10-05'], [TransitionEvent::Accepted, $o, $o, '2026-10-06'], [TransitionEvent::Hired, $o, $h, '2026-10-07']];
    // RH marked them as an employee: they keep the careers page as their source.
    metricsJourney($vacancy, $this->careers, $steps, Disposition::Hired, internal: true);
    // The internal source with nobody of the company behind it is not someone of the company.
    metricsJourney($vacancy, $this->internal, $steps, Disposition::Hired);
    metricsJourney($vacancy, $this->referrals, $steps, Disposition::Hired);

    expect(metricsFor()->internalHires)->toBe(1)->and(metricsFor()->internalFillRate)->toBe(33.3);
});

it('the time to fill starts at the vacancy opened by RH when no requisition was approved', function (): void {
    metricsYear($this);

    // Only Almacén: from its publication, October 1, to the offer accepted November 3.
    expect(metricsFor(area: 'Almacén')->timeToFillDays)->toBe(33.0);

    // A requisition that was never approved does not start the clock.
    $pending = RequisitionFactory::new()->createOne(['tenant_id' => $this->a->id, 'work_center_id' => $this->escobedo->id, 'created_at' => metricsDay('2026-01-01')]);
    Vacancy::query()->where('area', 'Almacén')->update(['origin' => VacancyOrigin::Requisition, 'requisition_id' => $pending->id]);

    expect(metricsFor(area: 'Almacén')->timeToFillDays)->toBe(33.0);
});

it('filters by center, by area and by period, in the time of Mexico City', function (): void {
    metricsYear($this);

    $apodaca = metricsFor(center: $this->apodaca->id);
    expect($apodaca->stageConversion['applied'])->toBe(3)
        ->and($apodaca->hires)->toBe(2)
        ->and($apodaca->timeToFillDays)->toBe(35.0)
        ->and($apodaca->internalFillRate)->toBe(50.0);

    $warehouse = metricsFor(area: 'Almacén');
    expect($warehouse->stageConversion['applied'])->toBe(3)
        ->and($warehouse->hires)->toBe(1)
        ->and($warehouse->offerAcceptanceRate)->toBe(50.0);

    expect(metricsFor(center: $this->apodaca->id, area: 'Almacén')->empty())->toBeTrue();

    // From October 1 in Mexico City: the conversion follows the applications of the period, wherever they went later; the
    // hires and answers count on the day they happened. Nothing passes 100 %.
    $quarter = metricsFor(from: '2026-10-01', to: '2026-12-31');
    expect($quarter->stageConversion)->toBe(['applied' => 3, 'screening' => 2, 'interview' => 2, 'assessment' => 2, 'offer' => 2, 'hired' => 1])
        ->and($quarter->hires)->toBe(3)
        ->and($quarter->offersAccepted)->toBe(3)
        ->and($quarter->offersAnswered)->toBe(4)
        ->and($quarter->offerAcceptanceRate)->toBe(75.0);

    // Applied at 23:59 of September 30 in Mexico City, already October 1 in UTC: it is still September.
    $late = Application::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => Vacancy::query()->where('area', 'Almacén')->valueOrFail('id'), 'source_id' => $this->careers->id, 'applied_at' => '2026-10-01 05:59:00']);
    StageTransition::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $late->vacancy_id, 'application_id' => $late->id, 'source_id' => $this->careers->id, 'occurred_at' => '2026-10-01 05:59:00']);
    expect(metricsFor(from: '2026-10-01', to: '2026-12-31')->stageConversion['applied'])->toBe(3)
        ->and(metricsFor(from: '2026-09-01', to: '2026-09-30')->stageConversion['applied'])->toBe(4);
});

it('an empty period has no numbers, not zeros', function (): void {
    metricsYear($this);
    $metrics = metricsFor(from: '2025-01-01', to: '2025-12-31');

    expect($metrics->empty())->toBeTrue()
        ->and($metrics->timeToFillDays)->toBeNull()
        ->and($metrics->timeToHireDays)->toBeNull()
        ->and($metrics->offerAcceptanceRate)->toBeNull()
        ->and($metrics->internalFillRate)->toBeNull()
        ->and($metrics->hiresBySource)->toBe([])
        ->and($metrics->timeToFillByMonth)->toBe([]);
});

it('another company never counts', function (): void {
    metricsYear($this);
    $b = Tenant::factory()->create();
    workIn($b);
    resolve(EnsureRecruitmentDefaults::class)->handle();

    expect(metricsFor()->empty())->toBeTrue();
});

it('shows the metrics with how each is calculated, filtered from the address', function (): void {
    metricsYear($this);

    $this->get(route('tenant.recruitment.metrics', [$this->a, 'center' => $this->apodaca->id, 'area' => 'Mantenimiento', 'period' => '12m']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('recruitment/metrics')
            ->where('empty', false)
            ->where('filters', ['center' => ['value' => $this->apodaca->id, 'label' => 'Planta Apodaca'], 'area' => 'Mantenimiento', 'period' => '12m'])
            ->where('periods.0', ['value' => '12m', 'label' => 'Últimos 12 meses'])
            ->where('summary', '2 plazas cubiertas en los últimos 12 meses. Cada cifra dice cómo se calcula.')
            ->where('kpis', [
                ['label' => 'Tiempo para cubrir', 'value' => '35 días', 'definition' => 'Mediana. De la requisición aprobada, o de la vacante abierta por RH, a la oferta aceptada (ISO/TS 30430).'],
                ['label' => 'Tiempo para contratar', 'value' => '25 días', 'definition' => 'Mediana. De la postulación a la oferta aceptada.'],
                ['label' => 'Ofertas aceptadas', 'value' => '100 %', 'definition' => 'De las ofertas respondidas en el periodo, las aceptadas: 2 de 2. 1 de las 2 plazas se cubrió con gente de la empresa.'],
            ])
            ->where('funnel.0', ['name' => 'Postulados', 'percent' => 100, 'text' => '3', 'note' => ''])
            ->where('funnel.1', ['name' => 'Filtro', 'percent' => 100, 'text' => '3', 'note' => '100 % pasa'])
            ->where('funnel.3', ['name' => 'Evaluación', 'percent' => 66.7, 'text' => '2', 'note' => '100 % de Entrevista'])
            ->where('funnel.5', ['name' => 'Contratados', 'percent' => 66.7, 'text' => '2', 'note' => '100 % de Oferta'])
            ->where('sources', [
                ['name' => 'Candidato interno', 'percent' => 100, 'text' => '1 contratado'],
                ['name' => 'Página de empleos', 'percent' => 100, 'text' => '1'],
            ])
            ->where('months', [
                ['key' => '2026-10', 'label' => 'oct', 'valueText' => '35', 'tooltip' => 'Octubre de 2026: 35 días', 'percent' => 100],
            ]));
});

it('one offer sent and one place filled read in the singular', function (): void {
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id, 'published_at' => metricsDay('2026-10-01')]);
    [$o, $h] = [StageType::Offer, StageType::Hired];
    metricsJourney($vacancy, $this->internal, [[TransitionEvent::Applied, null, StageType::Applied, '2026-10-02'], [TransitionEvent::Offer, StageType::Applied, $o, '2026-10-05'], [TransitionEvent::Accepted, $o, $o, '2026-10-06'], [TransitionEvent::Hired, $o, $h, '2026-10-07']], Disposition::Hired, internal: true);

    $this->get(route('tenant.recruitment.metrics', [$this->a, 'period' => 'quarter']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('summary', '1 plaza cubierta de octubre a diciembre de 2026. Cada cifra dice cómo se calcula.')
            ->where('kpis.0.value', '5 días')->where('kpis.1.value', '4 días')
            ->where('kpis.2.definition', 'De las ofertas respondidas en el periodo, las aceptadas: 1 de 1. La plaza se cubrió con gente de la empresa.'));
});

it('no note of the conversion passes 100 % when the period cuts the processes in half', function (): void {
    metricsYear($this);

    $funnel = $this->get(route('tenant.recruitment.metrics', [$this->a, 'period' => 'quarter']))->assertOk()->inertiaProps('funnel');

    expect(array_column($funnel, 'text'))->toBe(['3', '2', '2', '2', '2', '1'])
        ->and(array_column($funnel, 'note'))->toBe(['', '67 % pasa', '100 % de Filtro', '100 % de Entrevista', '100 % de Evaluación', '50 % de Oferta']);
});

it('an empty period shows the empty state, not zeros as facts', function (): void {
    metricsYear($this);

    $this->get(route('tenant.recruitment.metrics', [$this->a, 'period' => '2025']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('empty', true)->where('filters.period', '2025')
            ->where('summary', 'Sin plazas cubiertas en 2025. Cada cifra dice cómo se calcula.')
            ->where('kpis.0.value', 'Sin datos')->where('kpis.1.value', 'Sin datos')->where('kpis.2.value', 'Sin datos')
            ->where('kpis.2.definition', 'Ninguna oferta respondida en el periodo.')
            ->where('sources', [])->where('months', []));
});

it('an unknown period or center falls back to the last 12 months and every center', function (): void {
    metricsYear($this);

    $this->get(route('tenant.recruitment.metrics', [$this->a, 'period' => 'nonsense', 'center' => 'not-a-uuid']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters', ['center' => null, 'area' => null, 'period' => '12m'])->where('funnel.0.text', '6'));
    $this->get(route('tenant.recruitment.metrics', [$this->a, 'center' => fake()->uuid()]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.center', null)->where('funnel.0.text', '6'));
});

it('the periods are the last 12 months, this year, last year and this quarter', function (): void {
    $this->get(route('tenant.recruitment.metrics', [$this->a, 'period' => 'quarter']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('periods', [
            ['value' => '12m', 'label' => 'Últimos 12 meses'],
            ['value' => '2026', 'label' => '2026'],
            ['value' => '2025', 'label' => '2025'],
            ['value' => 'quarter', 'label' => 'Oct a dic 2026'],
        ])->where('filters.period', 'quarter'));
});

it('fixed query count', function (): void {
    metricsYear($this);
    $this->get(route('tenant.recruitment.metrics', $this->a))->assertOk();
    $count = function (): int {
        $queries = 0;
        Illuminate\Support\Facades\DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->get(route('tenant.recruitment.metrics', [$this->a, 'center' => $this->apodaca->id]))->assertOk();

        return $queries;
    };
    $small = $count();

    metricsYear($this);
    metricsYear($this);

    $this->expectsDatabaseQueryCount($small);
    $this->get(route('tenant.recruitment.metrics', [$this->a, 'center' => $this->apodaca->id]))->assertOk();
});

it('whoever sees recruitment sees the metrics, which carry no candidate', function (): void {
    $candidates = [...metricsYear($this)];
    Candidate::query()->first()?->update(['name' => 'Abril Montemayor', 'email' => 'abril@example.com']);

    $props = $this->actingAs(memberOf($this->a, TenantRole::Viewer))->get(route('tenant.recruitment.metrics', $this->a))->assertOk()->inertiaProps();

    expect(json_encode($props))->not->toContain('Abril')->not->toContain('abril@example.com')->not->toContain($candidates[0]->id);
    $this->actingAs(memberOf($this->a, TenantRole::Committee))->get(route('tenant.recruitment.metrics', $this->a))->assertForbidden();
});

it('names every month of the time-to-fill chart', function (): void {
    foreach (range(0, 11) as $n) {
        $month = CarbonImmutable::parse('2025-12-01')->addMonths($n)->format('Y-m');
        $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id, 'published_at' => metricsDay("{$month}-01")]);
        metricsJourney($vacancy, $this->careers, [[TransitionEvent::Applied, null, StageType::Applied, "{$month}-02"], [TransitionEvent::Offer, StageType::Applied, StageType::Offer, "{$month}-05"], [TransitionEvent::Accepted, StageType::Offer, StageType::Offer, "{$month}-11"]], Disposition::Active);
    }

    $months = $this->get(route('tenant.recruitment.metrics', [$this->a, 'period' => '12m']))->assertOk()->inertiaProps('months');

    expect(array_column($months, 'label'))->toBe(['dic', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov'])
        ->and(array_map(fn (string $tooltip): string => strstr($tooltip, ':', true) ?: '', array_column($months, 'tooltip')))->toBe([
            'Diciembre de 2025', 'Enero de 2026', 'Febrero de 2026', 'Marzo de 2026', 'Abril de 2026', 'Mayo de 2026', 'Junio de 2026',
            'Julio de 2026', 'Agosto de 2026', 'Septiembre de 2026', 'Octubre de 2026', 'Noviembre de 2026',
        ]);
});
