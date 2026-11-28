<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\SaveInterviewKit;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SaveInterviewKit::class);

// Structured interviews: the kit of each interview stage (questions tied to a criterion of the profile, scored 1 to 4 with
// an anchor per level, in a fixed order), the interview with its calendar invitation, and each interviewer's scorecard,
// which nobody on the interview sees before sending theirs.

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = interviewVacancy($this->a);
    $this->dc3 = JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Constancia DC-3 vigente', 'kind' => CriterionKind::Required, 'position' => 0]);
    $this->plc = JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Manejo de PLC', 'kind' => CriterionKind::Preferred, 'position' => 1]);
});

/** A vacancy with the six stages of the «Estándar» pipeline. */
function interviewVacancy(Tenant $tenant): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico']);
    $stages = [['Postulados', StageType::Applied], ['Filtro', StageType::Screening], ['Entrevista', StageType::Interview], ['Evaluación', StageType::Assessment], ['Oferta', StageType::Offer], ['Contratados', StageType::Hired]];

    foreach ($stages as $position => [$name, $type]) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => $name, 'type' => $type, 'position' => $position]);
    }

    return $vacancy;
}

function interviewStage(Vacancy $vacancy, StageType $type = StageType::Interview): PipelineStage
{
    return PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('type', $type)->firstOrFail();
}

/** @param  list<array<string, mixed>>  $questions */
function saveKit(object $test, array $questions, ?PipelineStage $stage = null, ?Vacancy $vacancy = null): TestResponse
{
    $vacancy ??= $test->vacancy;

    return $test->from(route('tenant.recruitment.vacancies.edit', [$test->a, $vacancy->id]))
        ->put(route('tenant.recruitment.vacancies.kits.update', [$test->a, $vacancy->id, ($stage ?? interviewStage($vacancy))->id]), ['questions' => $questions]);
}

/** @return list<array{criterion: string, text: string, anchors: list<string>}> */
function kitOf(PipelineStage $stage): array
{
    $kit = InterviewKit::query()->where('pipeline_stage_id', $stage->id)->first();

    return $kit === null ? [] : KitQuestion::query()->where('interview_kit_id', $kit->id)->orderBy('position')->get()
        ->map(fn (KitQuestion $question): array => ['criterion' => $question->job_criterion_id, 'text' => $question->text, 'anchors' => $question->anchors])->all();
}

it('saves the kit of an interview stage in its order, each question with the four anchors it starts with', function (): void {
    saveKit($this, [
        ['job_criterion_id' => $this->plc->id, 'text' => 'Cuénteme de una vez que cambió la lógica de un PLC.'],
        ['job_criterion_id' => $this->dc3->id, 'text' => '¿Qué pasos sigue antes de abrir un tablero energizado?', 'anchors' => ['No los conoce', 'Los conoce a medias', 'Los sigue', 'Los enseña']],
    ])->assertSessionHasNoErrors()->assertRedirect(route('tenant.recruitment.vacancies.edit', [$this->a, $this->vacancy->id]));

    expect(kitOf(interviewStage($this->vacancy)))->toBe([
        ['criterion' => $this->plc->id, 'text' => 'Cuénteme de una vez que cambió la lógica de un PLC.', 'anchors' => SaveInterviewKit::DEFAULT_ANCHORS],
        ['criterion' => $this->dc3->id, 'text' => '¿Qué pasos sigue antes de abrir un tablero energizado?', 'anchors' => ['No los conoce', 'Los conoce a medias', 'Los sigue', 'Los enseña']],
    ])->and(SaveInterviewKit::DEFAULT_ANCHORS)->toBe(['No lo demuestra', 'Lo hace con ayuda', 'Lo hace solo', 'Lo enseña a otros']);
});

it('keeps the id of a question that stays, since the scorecards point at it, and drops the one no longer sent', function (): void {
    saveKit($this, [['job_criterion_id' => $this->dc3->id, 'text' => 'Primera'], ['job_criterion_id' => $this->plc->id, 'text' => 'Segunda']]);
    [$first, $second] = KitQuestion::query()->orderBy('position')->get()->all();

    saveKit($this, [['id' => $second->id, 'job_criterion_id' => $this->plc->id, 'text' => 'Segunda, ahora primera', 'anchors' => $second->anchors]])->assertSessionHasNoErrors();

    expect(KitQuestion::query()->pluck('text', 'id')->all())->toBe([$second->id => 'Segunda, ahora primera'])
        ->and(KitQuestion::query()->find($first->id))->toBeNull()
        ->and(InterviewKit::query()->count())->toBe(1);
});

it('empties the kit when it is saved with no questions', function (): void {
    saveKit($this, [['job_criterion_id' => $this->dc3->id, 'text' => 'Primera']]);

    $this->from(route('tenant.recruitment.vacancies.edit', [$this->a, $this->vacancy->id]))
        ->put(route('tenant.recruitment.vacancies.kits.update', [$this->a, $this->vacancy->id, interviewStage($this->vacancy)->id]))->assertSessionHasNoErrors();

    expect(kitOf(interviewStage($this->vacancy)))->toBe([]);
});

it('a question without a criterion is rejected', function (): void {
    saveKit($this, [['text' => '¿Qué pasos sigue antes de abrir un tablero energizado?']])->assertSessionHasErrors(['questions.0.job_criterion_id']);

    expect(KitQuestion::query()->count())->toBe(0);
});

it('rejects a criterion of another vacancy, a blank question, an anchor left empty and a scale other than four', function (): void {
    $other = JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => interviewVacancy($this->a)->id]);

    saveKit($this, [
        ['job_criterion_id' => $other->id, 'text' => 'Otra vacante'],
        ['job_criterion_id' => $this->dc3->id, 'text' => '  '],
        ['job_criterion_id' => $this->dc3->id, 'text' => 'Ancla vacía', 'anchors' => ['Uno', '', 'Tres', 'Cuatro']],
        ['job_criterion_id' => $this->dc3->id, 'text' => 'Tres niveles', 'anchors' => ['Uno', 'Dos', 'Tres']],
    ])->assertSessionHasErrors(['questions.0.job_criterion_id', 'questions.1.text', 'questions.2.anchors.1', 'questions.3.anchors']);

    expect(KitQuestion::query()->count())->toBe(0);
});

it('has a kit only for an interview stage of that vacancy; any other stage, or a vacancy of another company, is a 404', function (): void {
    saveKit($this, [['job_criterion_id' => $this->dc3->id, 'text' => 'Filtro']], interviewStage($this->vacancy, StageType::Screening))->assertNotFound();
    saveKit($this, [['job_criterion_id' => $this->dc3->id, 'text' => 'Otra vacante']], interviewStage(interviewVacancy($this->a)))->assertNotFound();

    $b = Tenant::factory()->create();
    workIn($b);
    $theirs = interviewVacancy($b);
    workIn($this->a);
    saveKit($this, [['job_criterion_id' => $this->dc3->id, 'text' => 'Ajena']], interviewStage($theirs), $theirs)->assertNotFound();

    expect(KitQuestion::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('needs manage-vacancies to change a kit', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));
    saveKit($this, [['job_criterion_id' => $this->dc3->id, 'text' => 'Sí']])->assertSessionHasNoErrors();

    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    saveKit($this, [['job_criterion_id' => $this->dc3->id, 'text' => 'No']])->assertForbidden();

    expect(array_column(kitOf(interviewStage($this->vacancy)), 'text'))->toBe(['Sí']);
});

it('the editor shows each interview stage with its kit', function (): void {
    saveKit($this, [['job_criterion_id' => $this->dc3->id, 'text' => '¿Qué pasos sigue antes de abrir un tablero energizado?']]);
    $question = KitQuestion::query()->sole();

    $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $this->vacancy->id]))->assertInertia(fn (Assert $page) => $page
        ->where('kits', [[
            'stageId' => interviewStage($this->vacancy)->id, 'stage' => 'Entrevista',
            'questions' => [['id' => $question->id, 'criterionId' => $this->dc3->id, 'text' => '¿Qué pasos sigue antes de abrir un tablero energizado?', 'anchors' => SaveInterviewKit::DEFAULT_ANCHORS]],
        ]])
        ->where('defaultAnchors', SaveInterviewKit::DEFAULT_ANCHORS));
});
