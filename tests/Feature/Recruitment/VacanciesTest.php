<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Compensation\Models\GradeSalary;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Recruitment\Actions\CloseVacancy;
use App\Modules\Recruitment\Actions\CreateVacancy;
use App\Modules\Recruitment\Actions\OpenVacancy;
use App\Modules\Recruitment\Actions\PauseVacancy;
use App\Modules\Recruitment\Actions\SaveCriteria;
use App\Modules\Recruitment\Actions\SaveVacancyQuestions;
use App\Modules\Recruitment\Actions\SetVacancyTeam;
use App\Modules\Recruitment\Actions\UpdateVacancy;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\ApplicationFactory;
use Database\Factories\Recruitment\HiringManagerFactory;
use Database\Factories\Recruitment\JobCriterionFactory;
use Database\Factories\Recruitment\RequisitionFactory;
use Database\Factories\Recruitment\VacancyFactory;
use Database\Factories\Recruitment\VacancyOpeningFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

mutates(CreateVacancy::class, UpdateVacancy::class, SaveCriteria::class, SaveVacancyQuestions::class, SetVacancyTeam::class, OpenVacancy::class, PauseVacancy::class, CloseVacancy::class);

beforeEach(function (): void {
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    $this->center = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'CEDIS Escobedo']);
});

/** A draft as the editor sends it: enough to save, not yet to publish. */
function vacancyForm(object $test, array $overrides = []): array
{
    return [
        'title' => 'Técnico de mantenimiento eléctrico',
        'work_center_id' => $test->center->id,
        'work_mode' => 'onsite',
        'employment_type' => 'FULL_TIME',
        'openings_count' => 3,
        'audience' => 'external',
        'ai_enabled' => false,
        ...$overrides,
    ];
}

/** Saves a new vacancy through the editor and returns it. */
function createVacancy(object $test, array $overrides = []): Vacancy
{
    $location = $test->post(route('tenant.recruitment.vacancies.store', $test->a), vacancyForm($test, $overrides))->assertSessionHasNoErrors()->headers->get('Location');
    workIn($test->a);

    return Vacancy::query()->findOrFail(Str::between((string) $location, '/vacancies/', '/edit'));
}

/** A vacancy of company A with the stages of the «Estándar» pipeline, made through the editor. */
function vacancyWithStages(object $test, string $title, VacancyStatus $status = VacancyStatus::Open): Vacancy
{
    $vacancy = createVacancy($test, ['title' => $title]);
    $vacancy->update([
        'status' => $status, 'published_at' => $status === VacancyStatus::Draft ? null : now(),
        'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH',
    ]);

    return $vacancy;
}

/** The stage of that type of the vacancy; the n-th one when it has several. */
function stageOf(Vacancy $vacancy, StageType $type, int $nth = 0): PipelineStage
{
    return PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', $type)->orderBy('position')->get()[$nth];
}

/** Collects what is logged from now on, as [message, context]. */
function collectLogs(): ArrayObject
{
    $lines = new ArrayObject;
    Log::listen(function (MessageLogged $logged) use ($lines): void {
        $lines[] = [$logged->message, $logged->context];
    });

    return $lines;
}

it('creates a draft that copies the stages of the chosen pipeline and one row per opening', function (): void {
    $vacancy = createVacancy($this);

    expect($vacancy->only(['title', 'slug', 'work_center_id', 'audience', 'status', 'origin']))->toBe([
        'title' => 'Técnico de mantenimiento eléctrico',
        'slug' => 'tecnico-de-mantenimiento-electrico',
        'work_center_id' => $this->center->id,
        'audience' => App\Modules\Recruitment\Enums\VacancyAudience::External,
        'status' => VacancyStatus::Draft,
        'origin' => VacancyOrigin::Hr,
    ])
        ->and(PipelineStage::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->pluck('name')->all())
        ->toBe(['Postulación', 'Filtro', 'Entrevista con RH', 'Entrevista con el área', 'Evaluación', 'Oferta', 'Contratado'])
        ->and(VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', 'open')->count())->toBe(3);
});

it('gives a repeated title the next free number in its address', function (): void {
    // Each one as it was made: created in the same second, their order in the table is not theirs.
    $slugs = [createVacancy($this)->slug, createVacancy($this)->slug, createVacancy($this, ['title' => 'Técnico de Mantenimiento  Eléctrico'])->slug];

    expect($slugs)->toBe(['tecnico-de-mantenimiento-electrico', 'tecnico-de-mantenimiento-electrico-2', 'tecnico-de-mantenimiento-electrico-3']);
});

it('never gives a vacancy the address the candidate\'s follow-up page keeps (seguimiento)', function (): void {
    expect(createVacancy($this, ['title' => 'Seguimiento'])->slug)->toBe('seguimiento-2')
        ->and(createVacancy($this, ['title' => 'Seguimiento'])->slug)->toBe('seguimiento-3');
});

it('gives the ad of a vacancy as plain text, to copy to a job board', function (): void {
    $vacancy = createVacancy($this);
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $text = $this->getJson(route('tenant.recruitment.vacancies.ad', [$this->a, $vacancy->id]))->assertOk()->json('text');

    expect($text)->toStartWith('Técnico de mantenimiento eléctrico · Aceros del Norte')
        ->toContain(App\Modules\Recruitment\Support\RecruitmentDefaults::NON_DISCRIMINATION)
        ->toContain('Postúlese en: '.url('/empleos/acme/tecnico-de-mantenimiento-electrico'))
        ->not->toMatch('/<[^>]+>/');
});

it('gives no ad without view-recruitment, of another company or of a vacancy only for the company\'s own people', function (): void {
    $vacancy = createVacancy($this);
    $internal = createVacancy($this, ['title' => 'Interna', 'audience' => 'internal']);
    $other = Tenant::factory()->create();
    $theirs = Vacancy::factory()->create(['tenant_id' => $other->id]);

    $this->getJson(route('tenant.recruitment.vacancies.ad', [$this->a, $theirs->id]))->assertNotFound();
    $this->getJson(route('tenant.recruitment.vacancies.ad', [$this->a, $internal->id]))->assertNotFound();
    $this->actingAs(memberOf($this->a, TenantRole::Complaints))
        ->getJson(route('tenant.recruitment.vacancies.ad', [$this->a, $vacancy->id]))->assertForbidden();
});

it('lists vacancies paginated with tabs Abiertas/Borradores/Cerradas and their counts', function (): void {
    vacancyWithStages($this, 'Operador de montacargas');
    vacancyWithStages($this, 'Supervisor nocturno', VacancyStatus::Paused);
    vacancyWithStages($this, 'Analista de nómina', VacancyStatus::Draft);
    vacancyWithStages($this, 'Almacenista', VacancyStatus::Closed);
    VacancyFactory::new()->open()->createOne(['tenant_id' => Tenant::factory()->create()->id, 'title' => 'Vacante de otra empresa']);

    $this->get(route('tenant.recruitment.vacancies.index', $this->a))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/vacancies')
        ->where('tab', 'open')
        ->where('counts', ['open' => 2, 'draft' => 1, 'closed' => 1])
        ->where('summary', ['openVacancies' => 2, 'seatsToFill' => 6])
        ->where('canManage', true)
        ->has('vacancies.data', 2)
        ->where('vacancies.data.0.title', 'Operador de montacargas')
        ->where('vacancies.data.1.title', 'Supervisor nocturno')
        ->where('vacancies.data.1.status', 'paused')
        ->where('vacancies.data.0.where', 'CEDIS Escobedo · Presencial · Abierta por RH')
        ->where('vacancies.data.0.seats', ['filled' => 0, 'total' => 3])
        ->has('vacancies.current_page')
        ->has('vacancies.links'));

    $this->get(route('tenant.recruitment.vacancies.index', [$this->a, 'tab' => 'draft']))->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'draft')->has('vacancies.data', 1)->where('vacancies.data.0.title', 'Analista de nómina'));
    $this->get(route('tenant.recruitment.vacancies.index', [$this->a, 'tab' => 'closed']))->assertInertia(fn (Assert $page) => $page
        ->has('vacancies.data', 1)->where('vacancies.data.0.title', 'Almacenista'));
});

it('pages the vacancies twenty at a time', function (): void {
    VacancyFactory::new()->open()->count(21)->create(['tenant_id' => $this->a->id]);

    $this->get(route('tenant.recruitment.vacancies.index', $this->a))->assertInertia(fn (Assert $page) => $page
        ->has('vacancies.data', 20)->where('vacancies.total', 21));
});

it('search by title', function (): void {
    vacancyWithStages($this, 'Operador de montacargas');
    vacancyWithStages($this, 'Técnico eléctrico');

    $this->get(route('tenant.recruitment.vacancies.index', [$this->a, 'q' => 'tecnico']))->assertInertia(fn (Assert $page) => $page
        ->where('filters.q', 'tecnico')
        ->has('vacancies.data', 1)
        ->where('vacancies.data.0.title', 'Técnico eléctrico'));
});

it('filters by work center', function (): void {
    vacancyWithStages($this, 'Operador de montacargas');
    $plant = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Planta Apodaca']);
    $other = vacancyWithStages($this, 'Soldador');
    $other->update(['work_center_id' => $plant->id]);

    $this->get(route('tenant.recruitment.vacancies.index', [$this->a, 'center' => $plant->id]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.center', ['value' => $plant->id, 'label' => 'Planta Apodaca'])
        ->has('vacancies.data', 1)
        ->where('vacancies.data.0.title', 'Soldador'));
});

it('counts the active applications by the six columns of the strip, two interview stages in one', function (): void {
    $vacancy = vacancyWithStages($this, 'Operador de montacargas');
    ApplicationFactory::new()->count(3)->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => stageOf($vacancy, StageType::Applied)->id]);
    ApplicationFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => stageOf($vacancy, StageType::Interview)->id]);
    ApplicationFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => stageOf($vacancy, StageType::Interview, 1)->id]);
    ApplicationFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => stageOf($vacancy, StageType::Applied)->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now()]);

    $this->get(route('tenant.recruitment.vacancies.index', $this->a))->assertInertia(fn (Assert $page) => $page
        ->where('vacancies.data.0.stages', ['applied' => 3, 'screening' => 0, 'interview' => 2, 'assessment' => 0, 'offer' => 0, 'hired' => 0])
        ->where('vacancies.data.0.todo', '3 por revisar'));
});

it('per-stage counts come in one query', function (): void {
    $first = vacancyWithStages($this, 'Vacante 1');
    ApplicationFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $first->id, 'pipeline_stage_id' => stageOf($first, StageType::Applied)->id]);
    $this->get(route('tenant.recruitment.vacancies.index', $this->a))->assertOk();
    DB::enableQueryLog();
    $this->get(route('tenant.recruitment.vacancies.index', $this->a))->assertOk();
    $forOne = count(DB::getQueryLog());
    DB::disableQueryLog();

    foreach (range(2, 5) as $n) {
        $vacancy = vacancyWithStages($this, "Vacante {$n}");
        ApplicationFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => stageOf($vacancy, StageType::Interview)->id]);
        ApplicationFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => stageOf($vacancy, StageType::Offer)->id]);
    }

    $this->expectsDatabaseQueryCount($forOne);
    $this->get(route('tenant.recruitment.vacancies.index', $this->a))->assertOk()->assertInertia(fn (Assert $page) => $page->has('vacancies.data', 5));
});

it('a vacancy cannot open without at least one required criterion and a salary range', function (): void {
    $vacancy = createVacancy($this);
    $open = fn () => $this->post(route('tenant.recruitment.vacancies.open', [$this->a, $vacancy->id]));

    $open()->assertSessionHasErrors(['criteria', 'salary_min']);
    JobCriterionFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'kind' => CriterionKind::Preferred]);
    $vacancy->update(['salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH']);
    $open()->assertSessionHasErrors(['criteria'])->assertSessionDoesntHaveErrors('salary_min');
    JobCriterionFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'kind' => CriterionKind::Required]);
    $open()->assertSessionHasNoErrors();

    expect($vacancy->refresh()->status)->toBe(VacancyStatus::Open)
        ->and($vacancy->published_at)->not->toBeNull();
});

it('refuses to save an open or paused vacancy without its range, keeping what it had', function (VacancyStatus $status): void {
    $vacancy = vacancyWithStages($this, 'Operador de montacargas', $status);
    $criteria = ['criteria' => [['text' => 'Licencia de montacargas', 'kind' => 'required']]];
    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, [...$criteria, 'salary_min' => '18000', 'salary_max' => '22000', 'salary_unit' => 'MONTH']))->assertSessionHasNoErrors();

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, [...$criteria, 'title' => 'Sin rango']))
        ->assertSessionHasErrors('salary_min');

    expect($vacancy->refresh()->only(['title', 'salary_min_cents', 'status']))->toBe(['title' => 'Técnico de mantenimiento eléctrico', 'salary_min_cents' => 1_800_000, 'status' => $status]);
})->with(['open' => VacancyStatus::Open, 'paused' => VacancyStatus::Paused]);

it('refuses to save an open or paused vacancy without a required criterion, keeping the ones it had', function (VacancyStatus $status): void {
    $vacancy = vacancyWithStages($this, 'Operador de montacargas', $status);
    $range = ['salary_min' => '18000', 'salary_max' => '22000', 'salary_unit' => 'MONTH'];
    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, [...$range, 'criteria' => [['text' => 'Licencia de montacargas', 'kind' => 'required']]]))->assertSessionHasNoErrors();

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, [...$range, 'criteria' => [['text' => 'Inglés', 'kind' => 'preferred']]]))
        ->assertSessionHasErrors('criteria');
    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, $range))->assertSessionHasErrors('criteria');

    expect(JobCriterion::query()->where('vacancy_id', $vacancy->id)->pluck('text')->all())->toBe(['Licencia de montacargas']);
})->with(['open' => VacancyStatus::Open, 'paused' => VacancyStatus::Paused]);

it('saves a draft without its range or its criteria', function (): void {
    $vacancy = vacancyWithStages($this, 'Operador de montacargas', VacancyStatus::Draft);

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this))->assertSessionHasNoErrors();
    expect($vacancy->refresh()->salary_min_cents)->toBeNull();
});

it('publishes from the editor only when the vacancy is complete, saving nothing otherwise', function (): void {
    $this->post(route('tenant.recruitment.vacancies.store', $this->a), vacancyForm($this, ['publish' => true]))->assertSessionHasErrors(['criteria', 'salary_min']);
    workIn($this->a);
    expect(Vacancy::query()->count())->toBe(0);

    $this->post(route('tenant.recruitment.vacancies.store', $this->a), vacancyForm($this, [
        'publish' => true,
        'salary_min' => '18000', 'salary_max' => '22000', 'salary_unit' => 'MONTH',
        'criteria' => [['text' => 'Constancia DC-3 vigente', 'kind' => 'required']],
    ]))->assertSessionHasNoErrors();
    workIn($this->a);

    expect(Vacancy::query()->sole()->only(['status', 'salary_min_cents', 'salary_max_cents']))
        ->toBe(['status' => VacancyStatus::Open, 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000]);
});

it('refuses a range whose top is under its bottom', function (): void {
    $this->post(route('tenant.recruitment.vacancies.store', $this->a), vacancyForm($this, ['salary_min' => '22000', 'salary_max' => '18000', 'salary_unit' => 'MONTH']))
        ->assertSessionHasErrors('salary_max');
});

it('the range is prefilled from GradeSalaries when Compensation is on and editable when it is off', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));
    $grade = JobGrade::factory()->create(['tenant_id' => $this->a->id, 'category' => 'Técnico', 'level' => 'B']);
    GradeSalary::factory()->create(['tenant_id' => $this->a->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 65_000, 'effective_from' => '2026-01-01']);

    // The editor offers the tabulator's figure with each grade, so RH sees it and decides whether to use it.
    $this->getJson(route('tenant.recruitment.options.grades', [$this->a, 'q' => 'tecn']))->assertOk()
        ->assertExactJson([['value' => $grade->id, 'label' => 'Técnico · B', 'dailySalary' => 650, 'hint' => 'El tabulador da $650.00 al día.']]);

    // Nothing is written that RH did not send.
    $untyped = createVacancy($this, ['job_grade_id' => $grade->id]);
    expect([$untyped->salary_min_cents, $untyped->salary_max_cents, $untyped->salary_unit])->toBe([null, null, null]);
    $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $untyped->id]))->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/vacancy-edit')
        ->where('tabulator', ['dailySalary' => 650, 'grade' => 'Técnico · B']));

    $typed = createVacancy($this, ['job_grade_id' => $grade->id, 'salary_min' => '650', 'salary_max' => '800', 'salary_unit' => 'DAY']);
    expect([$typed->salary_min_cents, $typed->salary_max_cents])->toBe([65_000, 80_000]);

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['recruitment'], CarbonImmutable::now(config()->string('app.display_timezone')));

    $this->getJson(route('tenant.recruitment.options.grades', [$this->a, 'q' => 'tecn']))->assertExactJson([['value' => $grade->id, 'label' => 'Técnico · B', 'dailySalary' => null]]);
    $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $untyped->id]))->assertInertia(fn (Assert $page) => $page->where('tabulator', null));
    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $untyped->id]), vacancyForm($this, ['salary_min' => '15000', 'salary_max' => '17000', 'salary_unit' => 'MONTH']))->assertSessionHasNoErrors();
    expect($untyped->refresh()->salary_min_cents)->toBe(1_500_000);
});

it('a vacancy from an approved requisition cannot change level, openings or range', function (): void {
    $requisition = RequisitionFactory::new()->createOne(['tenant_id' => $this->a->id, 'status' => App\Modules\Recruitment\Enums\RequisitionStatus::Approved]);
    $vacancy = VacancyFactory::new()->createOne([
        'tenant_id' => $this->a->id, 'origin' => VacancyOrigin::Requisition, 'requisition_id' => $requisition->id,
        'job_category' => 'Técnico', 'job_level' => 'B', 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH',
    ]);
    VacancyOpeningFactory::new()->count(2)->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id]);
    $other = JobGrade::factory()->create(['tenant_id' => $this->a->id, 'category' => 'Supervisor', 'level' => 'A']);

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, [
        'title' => 'Técnico B de mantenimiento', 'job_grade_id' => $other->id, 'openings_count' => 5,
        'salary_min' => '30000', 'salary_max' => '40000', 'salary_unit' => 'DAY',
    ]))->assertSessionHasNoErrors();
    workIn($this->a);

    expect($vacancy->refresh()->only(['title', 'job_category', 'job_level', 'salary_min_cents', 'salary_max_cents', 'salary_unit']))->toBe([
        'title' => 'Técnico B de mantenimiento', 'job_category' => 'Técnico', 'job_level' => 'B',
        'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH',
    ])
        ->and(VacancyOpening::query()->where('vacancy_id', $vacancy->id)->count())->toBe(2);
    $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $vacancy->id]))->assertInertia(fn (Assert $page) => $page
        ->where('vacancy.locked', true)->where('vacancy.openingsCount', 2));
});

it('adds openings and cancels the open ones left over, never one already filled', function (): void {
    $vacancy = createVacancy($this);
    VacancyOpening::query()->where('vacancy_id', $vacancy->id)->first()?->update(['status' => 'filled']);

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, ['openings_count' => 5]))->assertSessionHasNoErrors();
    expect(VacancyOpening::query()->where('vacancy_id', $vacancy->id)->whereIn('status', ['open', 'filled'])->count())->toBe(5);

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, ['openings_count' => 1]))->assertSessionHasNoErrors();
    expect(VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', 'filled')->count())->toBe(1)
        ->and(VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', 'open')->count())->toBe(0);

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, ['openings_count' => 0]))->assertSessionHasErrors('openings_count');
});

it('saves the criteria and the questions in their order, keeping the ones that stay', function (): void {
    $vacancy = createVacancy($this, [
        'criteria' => [['text' => 'Constancia DC-3 vigente', 'kind' => 'required'], ['text' => 'Manejo de PLC', 'kind' => 'preferred']],
        'questions' => [
            ['text' => '¿Cuenta con constancia DC-3 vigente?', 'type' => 'yes_no', 'knockout' => true, 'knockout_answer' => ['yes']],
            ['text' => '¿Cuántos años de experiencia tiene?', 'type' => 'choice', 'options' => ['Menos de 1', '1 a 2', 'Más de 2'], 'knockout' => false],
        ],
    ]);
    $kept = JobCriterion::query()->where('text', 'Manejo de PLC')->sole();

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, [
        'criteria' => [['id' => $kept->id, 'text' => 'Manejo de PLC Allen-Bradley', 'kind' => 'preferred'], ['text' => 'Lectura de diagramas', 'kind' => 'required']],
        'questions' => [['text' => '¿Puede rolar turnos?', 'type' => 'yes_no', 'knockout' => false]],
    ]))->assertSessionHasNoErrors();

    expect(JobCriterion::query()->where('vacancy_id', $vacancy->id)->orderBy('position')->get()->map(fn (JobCriterion $c): array => [$c->text, $c->kind->value])->all())
        ->toBe([['Manejo de PLC Allen-Bradley', 'preferred'], ['Lectura de diagramas', 'required']])
        ->and(JobCriterion::query()->where('text', 'Manejo de PLC Allen-Bradley')->sole()->id)->toBe($kept->id)
        ->and(VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->pluck('text')->all())->toBe(['¿Puede rolar turnos?']);
});

it('rewrites a question that stays, keeping its id', function (): void {
    $vacancy = createVacancy($this, ['questions' => [['text' => '¿Cuenta con licencia?', 'type' => 'yes_no', 'knockout' => false]]]);
    $kept = VacancyQuestion::query()->where('vacancy_id', $vacancy->id)->sole();

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, [
        'questions' => [['text' => 'Escriba algo', 'type' => 'text', 'knockout' => false], ['id' => $kept->id, 'text' => '¿Cuenta con licencia federal?', 'type' => 'yes_no', 'knockout' => true, 'knockout_answer' => ['yes']]],
    ]))->assertSessionHasNoErrors();

    expect($kept->refresh()->only(['text', 'knockout', 'knockout_answer', 'position']))->toBe(['text' => '¿Cuenta con licencia federal?', 'knockout' => true, 'knockout_answer' => ['yes'], 'position' => 1]);
});

it('refuses a knockout answer that is not one of the options of the question', function (): void {
    $this->post(route('tenant.recruitment.vacancies.store', $this->a), vacancyForm($this, [
        'questions' => [
            ['text' => '¿Cuenta con licencia?', 'type' => 'yes_no', 'knockout' => true, 'knockout_answer' => ['maybe']],
            ['text' => 'Escolaridad', 'type' => 'choice', 'options' => ['Secundaria', 'Preparatoria'], 'knockout' => true, 'knockout_answer' => ['Licenciatura']],
            ['text' => 'Cuéntenos de usted', 'type' => 'text', 'knockout' => true, 'knockout_answer' => ['yes']],
        ],
    ]))->assertSessionHasErrors(['questions.0.knockout_answer', 'questions.1.knockout_answer', 'questions.2.knockout']);
});

it('sets the hiring manager and the interviewers, only among those who may be', function (): void {
    $manager = HiringManagerFactory::new()->createOne(['tenant_id' => $this->a->id]);
    $reviewer = memberOf($this->a, TenantRole::Hr);
    $stranger = HiringManagerFactory::new()->createOne(['tenant_id' => Tenant::factory()->create()->id]);

    $vacancy = createVacancy($this, ['hiring_manager_employee_id' => $manager->employee_id, 'interviewers' => ["user:{$reviewer->id}", "employee:{$manager->employee_id}"]]);

    expect($vacancy->hiring_manager_employee_id)->toBe($manager->employee_id)
        ->and(VacancyInterviewer::query()->where('vacancy_id', $vacancy->id)->pluck('interviewer_key')->sort()->values()->all())
        ->toBe(["employee:{$manager->employee_id}", "user:{$reviewer->id}"]);

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, [
        'hiring_manager_employee_id' => $stranger->employee_id, 'interviewers' => ["employee:{$stranger->employee_id}"],
    ]))->assertSessionHasErrors(['hiring_manager_employee_id', 'interviewers.0']);
});

it('day-to-day tasks and benefits are capped and trimmed, and empty items are dropped', function (): void {
    $vacancy = createVacancy($this, [
        'daily_tasks' => ['  Revisar tableros eléctricos  ', '', '   ', 'Llenar la bitácora'],
        'benefits' => [' Vales de despensa ', null, 'Seguro de gastos médicos'],
        'extra_steps' => [['title' => '  Examen práctico ', 'time' => ' 1 hora '], ['title' => '', 'time' => '']],
        'schedule' => '  Lunes a viernes de 7 a 15 h ',
        'contract_type' => 'indefinite', 'probation_days' => 30, 'reports_to' => 'Jefe de mantenimiento', 'team_size' => 8,
    ]);

    // jsonb keeps the keys of each step in its own order.
    expect($vacancy->only(['daily_tasks', 'benefits', 'extra_steps', 'schedule', 'contract_type', 'probation_days', 'reports_to', 'team_size']))->toEqual([
        'daily_tasks' => ['Revisar tableros eléctricos', 'Llenar la bitácora'],
        'benefits' => ['Vales de despensa', 'Seguro de gastos médicos'],
        'extra_steps' => [['title' => 'Examen práctico', 'time' => '1 hora']],
        'schedule' => 'Lunes a viernes de 7 a 15 h',
        'contract_type' => 'indefinite', 'probation_days' => 30, 'reports_to' => 'Jefe de mantenimiento', 'team_size' => 8,
    ]);

    $this->post(route('tenant.recruitment.vacancies.store', $this->a), vacancyForm($this, [
        'daily_tasks' => array_map(fn (int $n): string => "Tarea {$n}", range(1, 11)),
        'benefits' => array_map(fn (int $n): string => "Prestación {$n}", range(1, 13)),
        'probation_days' => 181,
        'contract_type' => 'forever',
    ]))->assertSessionHasErrors(['daily_tasks', 'benefits', 'probation_days', 'contract_type']);
    $this->post(route('tenant.recruitment.vacancies.store', $this->a), vacancyForm($this, [
        'daily_tasks' => [...array_map(fn (int $n): string => "Tarea {$n}", range(1, 10)), '  '],
        'benefits' => array_map(fn (int $n): string => "Prestación {$n}", range(1, 12)),
    ]))->assertSessionHasNoErrors();
});

it('pauses an open vacancy and opens it again', function (): void {
    $vacancy = vacancyWithStages($this, 'Operador de montacargas');
    $logs = collectLogs();

    $this->post(route('tenant.recruitment.vacancies.pause', [$this->a, $vacancy->id]))->assertSessionHasNoErrors();
    expect($vacancy->refresh()->status)->toBe(VacancyStatus::Paused);
    $this->post(route('tenant.recruitment.vacancies.pause', [$this->a, $vacancy->id]))->assertSessionHasErrors('vacancy');

    expect(array_column($logs->getArrayCopy(), 0))->toContain('recruitment.vacancy_paused');
});

it('closing writes recruitment.vacancy_closed and an audit entry', function (): void {
    $vacancy = vacancyWithStages($this, 'Operador de montacargas');
    VacancyOpening::query()->where('vacancy_id', $vacancy->id)->first()?->update(['status' => 'filled']);
    $logs = collectLogs();

    $this->post(route('tenant.recruitment.vacancies.close', [$this->a, $vacancy->id]), ['reason' => 'Se cubrió con personal interno'])->assertSessionHasNoErrors();
    workIn($this->a);

    expect($vacancy->refresh()->only(['status', 'close_reason']))->toBe(['status' => VacancyStatus::Closed, 'close_reason' => 'Se cubrió con personal interno'])
        ->and($vacancy->closed_at)->not->toBeNull()
        ->and(VacancyOpening::query()->where('vacancy_id', $vacancy->id)->pluck('status')->sort()->values()->all())->toBe(['cancelled', 'cancelled', 'filled'])
        ->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.vacancy_closed')))
        ->toBe([['recruitment.vacancy_closed', ['vacancy_id' => $vacancy->id, 'by' => $this->owner->id]]])
        ->and(AuditEntry::query()->where('event', 'recruitment.vacancy_closed')->sole()->only(['tenant_id', 'subject_id']))
        ->toBe(['tenant_id' => $this->a->id, 'subject_id' => $vacancy->id]);

    $this->post(route('tenant.recruitment.vacancies.close', [$this->a, $vacancy->id]), ['reason' => 'Otra vez'])->assertSessionHasErrors('vacancy');
    $this->post(route('tenant.recruitment.vacancies.close', [$this->a, VacancyFactory::new()->createOne(['tenant_id' => $this->a->id])->id]), [])->assertSessionHasErrors('reason');
});

it('B gets 404 on A\'s vacancy', function (): void {
    $vacancy = createVacancy($this);
    $b = Tenant::factory()->create();
    $this->actingAs(memberOf($b, TenantRole::Owner));

    $this->get(route('tenant.recruitment.vacancies.edit', [$b, $vacancy->id]))->assertNotFound();
    $this->put(route('tenant.recruitment.vacancies.update', [$b, $vacancy->id]), vacancyForm($this))->assertNotFound();
    $this->post(route('tenant.recruitment.vacancies.open', [$b, $vacancy->id]))->assertNotFound();
    $this->post(route('tenant.recruitment.vacancies.pause', [$b, $vacancy->id]))->assertNotFound();
    $this->post(route('tenant.recruitment.vacancies.close', [$b, $vacancy->id]), ['reason' => 'x'])->assertNotFound();
    $this->get(route('tenant.recruitment.vacancies.index', $b))->assertInertia(fn (Assert $page) => $page->has('vacancies.data', 0));
});

it('refuses a work center, a grade or a pipeline of another company', function (): void {
    $b = Tenant::factory()->create();
    $theirs = [
        'work_center_id' => WorkCenter::factory()->create(['tenant_id' => $b->id])->id,
        'job_grade_id' => JobGrade::factory()->create(['tenant_id' => $b->id])->id,
        'pipeline_template_id' => App\Modules\Recruitment\Models\PipelineTemplate::factory()->create(['tenant_id' => $b->id])->id,
    ];

    $this->post(route('tenant.recruitment.vacancies.store', $this->a), vacancyForm($this, $theirs))->assertSessionHasErrors(array_keys($theirs));
});

it('lets a viewer see the list and nothing else', function (): void {
    $vacancy = createVacancy($this);
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $this->get(route('tenant.recruitment.vacancies.index', $this->a))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $vacancy->id]))->assertForbidden();
    $this->get(route('tenant.recruitment.vacancies.create', $this->a))->assertForbidden();
});

it('opens the editor empty with the company\'s pipelines and its statement', function (): void {
    $this->get(route('tenant.recruitment.vacancies.create', $this->a))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/vacancy-edit')
        ->where('vacancy', null)
        ->has('templates', 1)
        ->where('templates.0.label', 'Estándar')
        ->where('statement', App\Modules\Recruitment\Support\RecruitmentDefaults::NON_DISCRIMINATION));
});

it('offers the centers, the grades and the areas of the company to whoever recruits', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));
    JobGrade::factory()->create(['tenant_id' => $this->a->id, 'category' => 'Técnico', 'level' => 'B']);
    App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Mantenimiento']);

    $this->getJson(route('tenant.recruitment.options.centers', [$this->a, 'q' => 'cedis']))->assertOk()->assertExactJson([['value' => $this->center->id, 'label' => 'CEDIS Escobedo']]);
    $this->getJson(route('tenant.recruitment.options.grades', [$this->a, 'q' => 'tecn']))->assertOk()->assertJsonPath('0.label', 'Técnico · B')->assertJsonPath('0.dailySalary', null);
    $this->getJson(route('tenant.recruitment.options.areas', [$this->a, 'q' => 'mant']))->assertOk()->assertExactJson([['value' => 'Mantenimiento', 'label' => 'Mantenimiento']]);
});

it('does not publish a vacancy that is already open or closed', function (VacancyStatus $status): void {
    $vacancy = vacancyWithStages($this, 'Operador de montacargas', $status);

    expect(fn () => resolve(OpenVacancy::class)->handle($vacancy))->toThrow(Illuminate\Validation\ValidationException::class, 'Esta vacante ya está publicada o cerrada.');
})->with([VacancyStatus::Open, VacancyStatus::Closed]);

it('does not close twice a vacancy someone else closed meanwhile', function (): void {
    $vacancy = vacancyWithStages($this, 'Operador de montacargas');
    Vacancy::query()->whereKey($vacancy->id)->update(['status' => VacancyStatus::Closed, 'closed_at' => now(), 'close_reason' => 'Ya no se necesita']);

    expect(fn () => resolve(CloseVacancy::class)->handle($vacancy, 'Se cubrió con personal interno', $this->owner->id))->toThrow(Illuminate\Validation\ValidationException::class, 'Esta vacante ya está cerrada.')
        ->and($vacancy->refresh()->close_reason)->toBe('Ya no se necesita');
});

it('keeps at least the openings already filled', function (): void {
    $vacancy = createVacancy($this, ['openings_count' => 3]);
    VacancyOpening::query()->where('vacancy_id', $vacancy->id)->limit(2)->update(['status' => 'filled']);

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), vacancyForm($this, ['openings_count' => 1]))
        ->assertSessionHasErrors(['openings_count' => 'Ya cubriste 2 plazas: deja al menos 2.']);
});
