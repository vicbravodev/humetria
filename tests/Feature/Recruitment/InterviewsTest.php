<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\RescheduleInterview;
use App\Modules\Recruitment\Actions\SaveInterviewKit;
use App\Modules\Recruitment\Actions\ScheduleInterview;
use App\Modules\Recruitment\Actions\SubmitScorecard;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Recruitment\Notifications\InterviewScheduled;
use App\Modules\Recruitment\Support\ScorecardData;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SaveInterviewKit::class, ScheduleInterview::class, RescheduleInterview::class, SubmitScorecard::class, Scorecard::class, App\Modules\Recruitment\Jobs\SendInterviewInvitation::class);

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
    // The team of the vacancy: a recruiter of the panel and a hiring manager who answers from the portal.
    $this->laura = memberOf($this->a, TenantRole::Recruiter);
    $this->laura->update(['name' => 'Laura Garza', 'email' => 'laura@acme.mx']);
    $this->boss = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Jesús Treviño', 'email' => 'jesus@acme.mx', 'job_title' => 'Jefe de mantenimiento']);
    HiringManager::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->boss->id]);
    foreach (["user:{$this->laura->id}", "employee:{$this->boss->id}"] as $key) {
        VacancyInterviewer::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'interviewer_key' => $key]);
    }
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Óscar Medina Ruiz', 'email' => 'oscar@example.com']);
    $this->application = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_stage_id' => interviewStage($this->vacancy)->id]);
});

/**
 * What «Agendar entrevista» sends: the first of December, noon to one in the company's clock, at the plant, with both.
 *
 * @return array<string, mixed>
 */
function interviewForm(object $test, array $overrides = []): array
{
    return [
        'stage_id' => interviewStage($test->vacancy)->id, 'date' => '2026-12-01', 'starts' => '12:00', 'ends' => '13:00',
        'location' => 'Av. Las Torres 1200, General Escobedo', 'meeting_url' => null,
        'interviewers' => ["user:{$test->laura->id}", "employee:{$test->boss->id}"], ...$overrides,
    ];
}

function scheduleFor(object $test, array $form, ?Application $application = null): TestResponse
{
    return $test->from(route('tenant.recruitment.candidates.show', [$test->a, $test->candidate->id]))
        ->post(route('tenant.recruitment.applications.interviews.store', [$test->a, ($application ?? $test->application)->id]), $form);
}

/** An .ics with its folded lines joined back, to read a long line whole. */
function unfoldIcs(string $ics): string
{
    return str_replace("\r\n ", '', $ics);
}

/** The invitations sent to an address, in the order they went. @return list<InterviewScheduled> */
function invitationsTo(string $email): array
{
    return Notification::sent(new AnonymousNotifiable, InterviewScheduled::class, fn (InterviewScheduled $mail, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === $email)->values()->all();
}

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
            'stageId' => interviewStage($this->vacancy)->id, 'stage' => 'Entrevista', 'locked' => false,
            'questions' => [['id' => $question->id, 'criterionId' => $this->dc3->id, 'text' => '¿Qué pasos sigue antes de abrir un tablero energizado?', 'anchors' => SaveInterviewKit::DEFAULT_ANCHORS]],
        ]])
        ->where('defaultAnchors', SaveInterviewKit::DEFAULT_ANCHORS));
});

it('schedules an interview in UTC with its interviewers, and invites the candidate and each interviewer with the same event, each as its only attendee', function (): void {
    scheduleFor($this, interviewForm($this))->assertSessionHasNoErrors()->assertRedirect();

    $interview = Interview::query()->sole();
    expect($interview->starts_at->toIso8601String())->toBe('2026-12-01T18:00:00+00:00')
        ->and($interview->ends_at->toIso8601String())->toBe('2026-12-01T19:00:00+00:00')
        ->and($interview->pipeline_stage_id)->toBe(interviewStage($this->vacancy)->id)
        ->and($interview->sequence)->toBe(0)
        ->and(InterviewInterviewer::query()->pluck('interviewer_key')->sort()->values()->all())->toBe(["employee:{$this->boss->id}", "user:{$this->laura->id}"]);

    [$toCandidate] = invitationsTo('oscar@example.com');
    $mail = $toCandidate->toMail(new AnonymousNotifiable);
    expect($mail->subject)->toBe('Entrevista para Técnico de mantenimiento eléctrico')
        ->and($mail->greeting)->toBe('Hola, Óscar Medina Ruiz')
        ->and($mail->viewData['formal'])->toBeTrue()
        ->and($mail->viewData['company']->tradeName)->toBe('Aceros del Norte')
        ->and($mail->introLines)->toContain('Cuándo: martes 1 de diciembre de 2026, de 12:00 a 13:00 (hora de la Ciudad de México).', 'Dónde: Av. Las Torres 1200, General Escobedo.')
        ->and(str_starts_with((string) $mail->actionUrl, route('careers.status.show', 'acme').'/'))->toBeTrue()
        ->and($mail->rawAttachments[0]['name'])->toBe('entrevista.ics')
        ->and($mail->rawAttachments[0]['options']['mime'])->toBe('text/calendar; method=REQUEST; charset=UTF-8')
        ->and($mail->rawAttachments[0]['data'])->toBe($toCandidate->ics)
        ->and($toCandidate->ics)->toContain("UID:{$interview->id}@humetria", 'SEQUENCE:0', 'DTSTART:20261201T180000Z', 'ORGANIZER;CN="'.config('mail.from.name').'":mailto:'.config('mail.from.address'))
        // The personal link (a credential) and the interviewers' emails stay out of the file everyone gets.
        ->and(unfoldIcs($toCandidate->ics))->toContain('ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=FALSE:mailto:oscar@example.com')
        ->and($toCandidate->ics)->not->toContain(route('careers.status.show', 'acme'), 'laura@acme.mx', 'jesus@acme.mx');

    [$toLaura] = invitationsTo('laura@acme.mx');
    [$toBoss] = invitationsTo('jesus@acme.mx');
    $panel = $toLaura->toMail(new AnonymousNotifiable);
    expect($panel->subject)->toBe('Entrevista con Óscar Medina Ruiz para Técnico de mantenimiento eléctrico')
        ->and($panel->viewData['formal'] ?? false)->toBeFalse()
        ->and($panel->introLines)->toContain('Entrevistas a Óscar Medina Ruiz para Técnico de mantenimiento eléctrico.', 'Al terminar, da tu evaluación desde la ficha del candidato. No verás las de los demás hasta mandar la tuya.')
        ->and($panel->actionUrl)->toBe(route('tenant.recruitment.candidates.show', ['acme', $this->candidate->id, 'application' => $this->application->id]))
        ->and(unfoldIcs($toLaura->ics))->toBe(str_replace('mailto:oscar@example.com', 'mailto:laura@acme.mx', unfoldIcs($toCandidate->ics)))
        ->and(unfoldIcs($toLaura->ics))->not->toContain('oscar@example.com', 'jesus@acme.mx')
        ->and($toBoss->toMail(new AnonymousNotifiable)->actionUrl)->toBeNull()
        ->and(unfoldIcs($toBoss->ics))->toContain('ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=FALSE:mailto:jesus@acme.mx')
        ->and(unfoldIcs($toBoss->ics))->not->toContain('oscar@example.com', 'laura@acme.mx');
    Notification::assertSentOnDemandTimes(InterviewScheduled::class, 3);
});

it('takes a link instead of a place, and needs one of the two', function (): void {
    scheduleFor($this, interviewForm($this, ['location' => null, 'meeting_url' => 'https://meet.example.com/abc-defg-hij']))->assertSessionHasNoErrors();
    [$mail] = invitationsTo('oscar@example.com');
    expect($mail->toMail(new AnonymousNotifiable)->introLines)->toContain('Enlace: https://meet.example.com/abc-defg-hij');

    scheduleFor($this, interviewForm($this, ['location' => null, 'meeting_url' => null]))->assertSessionHasErrors(['location']);
    scheduleFor($this, interviewForm($this, ['location' => null, 'meeting_url' => 'no es un enlace']))->assertSessionHasErrors(['meeting_url']);
    expect(Interview::query()->count())->toBe(1);
});

it('refuses an interview that ends before it starts, one in the past and a day that does not exist', function (): void {
    scheduleFor($this, interviewForm($this, ['starts' => '13:00', 'ends' => '12:00']))->assertSessionHasErrors(['ends']);
    scheduleFor($this, interviewForm($this, ['starts' => '13:00', 'ends' => '13:00']))->assertSessionHasErrors(['ends']);
    scheduleFor($this, interviewForm($this, ['date' => '2026-11-27', 'starts' => '11:00', 'ends' => '11:30']))->assertSessionHasErrors(['starts']);
    scheduleFor($this, interviewForm($this, ['date' => '2026-02-30']))->assertSessionHasErrors(['date']);
    scheduleFor($this, interviewForm($this, ['starts' => '25:00']))->assertSessionHasErrors(['starts']);

    expect(Interview::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('takes interviewers only from the team of the vacancy, and an employee only while RH keeps them as hiring manager', function (): void {
    $outsider = memberOf($this->a, TenantRole::Recruiter);
    scheduleFor($this, interviewForm($this, ['interviewers' => ["user:{$outsider->id}"]]))->assertSessionHasErrors(['interviewers']);
    scheduleFor($this, interviewForm($this, ['interviewers' => []]))->assertSessionHasErrors(['interviewers']);

    HiringManager::query()->delete();
    scheduleFor($this, interviewForm($this, ['interviewers' => ["employee:{$this->boss->id}"]]))->assertSessionHasErrors(['interviewers']);

    expect(Interview::query()->count())->toBe(0);
});

it('schedules only in an interview stage of its vacancy, and only an application still in the process', function (): void {
    scheduleFor($this, interviewForm($this, ['stage_id' => interviewStage($this->vacancy, StageType::Screening)->id]))->assertSessionHasErrors(['stage_id']);
    scheduleFor($this, interviewForm($this, ['stage_id' => interviewStage(interviewVacancy($this->a))->id]))->assertSessionHasErrors(['stage_id']);

    $this->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    scheduleFor($this, interviewForm($this))->assertSessionHasErrors(['stage_id']);

    expect(Interview::query()->count())->toBe(0);
});

it('needs review-candidates to schedule, and an application of another company is a 404', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    scheduleFor($this, interviewForm($this))->assertForbidden();

    $this->actingAs($this->owner);
    $b = Tenant::factory()->create();
    workIn($b);
    $theirs = Application::factory()->create(['tenant_id' => $b->id]);
    workIn($this->a);
    scheduleFor($this, [], $theirs)->assertNotFound()->assertSessionHasNoErrors();

    expect(Interview::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('logs the interview by its ids, never a name, a place or a link', function (): void {
    Log::spy();
    scheduleFor($this, interviewForm($this, ['meeting_url' => 'https://meet.example.com/abc-defg-hij']))->assertSessionHasNoErrors();

    Log::shouldHaveReceived('info')->with('recruitment.interview_scheduled', Mockery::on(fn (array $context): bool => $context === [
        'interview_id' => Interview::query()->sole()->id, 'application_id' => $this->application->id, 'interviewers' => 2, 'by' => $this->owner->id,
    ]))->once();
});

it('rescheduling sends an updated ics with the same UID and SEQUENCE+1', function (): void {
    scheduleFor($this, interviewForm($this))->assertSessionHasNoErrors();
    $interview = Interview::query()->sole();
    [$first] = invitationsTo('oscar@example.com');

    $this->put(route('tenant.recruitment.applications.interviews.update', [$this->a, $interview->id]), ['date' => '2026-12-02', 'starts' => '09:30', 'ends' => '10:15', 'location' => null, 'meeting_url' => 'https://meet.example.com/abc-defg-hij'])
        ->assertSessionHasNoErrors()->assertRedirect();

    $interview->refresh();
    [, $update] = invitationsTo('oscar@example.com');
    [, $toLaura] = invitationsTo('laura@acme.mx');
    $mail = $update->toMail(new AnonymousNotifiable);
    expect($interview->sequence)->toBe(1)
        ->and($interview->starts_at->toIso8601String())->toBe('2026-12-02T15:30:00+00:00')
        ->and($interview->location)->toBeNull()
        ->and($update->ics)->toContain("UID:{$interview->id}@humetria", 'SEQUENCE:1', 'DTSTART:20261202T153000Z', 'DTEND:20261202T161500Z')
        ->and($first->ics)->toContain('SEQUENCE:0')
        ->and($mail->subject)->toBe('Nueva fecha: Entrevista para Técnico de mantenimiento eléctrico')
        ->and($mail->introLines)->toContain('Esta invitación reemplaza la anterior.', 'Cuándo: miércoles 2 de diciembre de 2026, de 9:30 a 10:15 (hora de la Ciudad de México).')
        ->and(unfoldIcs($toLaura->ics))->toBe(str_replace('mailto:oscar@example.com', 'mailto:laura@acme.mx', unfoldIcs($update->ics)))
        ->and($toLaura->toMail(new AnonymousNotifiable)->subject)->toBe('Nueva fecha: entrevista con Óscar Medina Ruiz para Técnico de mantenimiento eléctrico')
        ->and(InterviewInterviewer::query()->count())->toBe(2);
    Notification::assertSentOnDemandTimes(InterviewScheduled::class, 6);
});

it('reschedules only an interview of this company, into the future, for whoever reviews candidates', function (): void {
    scheduleFor($this, interviewForm($this))->assertSessionHasNoErrors();
    $interview = Interview::query()->sole();
    $move = fn (array $form): TestResponse => $this->from('/')->put(route('tenant.recruitment.applications.interviews.update', [$this->a, $interview->id]), $form);

    $move(['date' => '2026-11-20', 'starts' => '09:00', 'ends' => '10:00', 'location' => 'Planta'])->assertSessionHasErrors(['starts']);
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    $move(['date' => '2026-12-02', 'starts' => '09:00', 'ends' => '10:00', 'location' => 'Planta'])->assertForbidden();
    $this->actingAs($this->owner);
    $b = Tenant::factory()->create();
    workIn($b);
    $theirs = Interview::factory()->create(['tenant_id' => $b->id]);
    workIn($this->a);
    $this->put(route('tenant.recruitment.applications.interviews.update', [$this->a, $theirs->id]), [])->assertNotFound()->assertSessionHasNoErrors();
    $this->put(route('tenant.recruitment.applications.interviews.update', [$this->a, $theirs->id]), ['date' => '2026-12-02', 'starts' => '09:00', 'ends' => '10:00', 'location' => 'Planta'])->assertNotFound();

    expect($interview->refresh()->sequence)->toBe(0)
        ->and(Interview::query()->withoutGlobalScopes()->whereKey($theirs->id)->value('sequence'))->toBe(0);
});

it('invites nobody who left: a candidate blocked or out of the process, an interviewer without an email', function (): void {
    $this->boss->update(['email' => null]);
    $this->candidate->update(['blocked_at' => now()]);

    scheduleFor($this, interviewForm($this))->assertSessionHasNoErrors();

    expect(invitationsTo('oscar@example.com'))->toBe([])
        ->and(invitationsTo('laura@acme.mx'))->toHaveCount(1);
    Notification::assertSentOnDemandTimes(InterviewScheduled::class, 1);
});

it('the candidate page offers the interview stages and the team of the vacancy, and lists its interviews in the company clock', function (): void {
    scheduleFor($this, interviewForm($this))->assertSessionHasNoErrors();
    $interview = Interview::query()->sole();

    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertInertia(fn (Assert $page) => $page
        ->where('scheduling', [
            'stageId' => interviewStage($this->vacancy)->id,
            'stages' => [['value' => interviewStage($this->vacancy)->id, 'label' => 'Entrevista']],
            'team' => [['value' => "user:{$this->laura->id}", 'label' => 'Laura Garza', 'hint' => 'Panel'], ['value' => "employee:{$this->boss->id}", 'label' => 'Jesús Treviño · Jefe de mantenimiento', 'hint' => 'Desde su portal']],
        ])
        ->where('interviews.0', fn ($row): bool => collect($row)->only(['id', 'stage', 'when', 'date', 'starts', 'ends', 'location', 'meetingUrl', 'upcoming'])->all() === [
            'id' => $interview->id, 'stage' => 'Entrevista', 'when' => 'mar 1 dic, 12:00', 'date' => '2026-12-01', 'starts' => '12:00', 'ends' => '13:00',
            'location' => 'Av. Las Torres 1200, General Escobedo', 'meetingUrl' => null, 'upcoming' => true,
        ]));

    $this->application->update(['disposition' => Disposition::Withdrawn, 'disposed_at' => now()]);
    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertInertia(fn (Assert $page) => $page->where('scheduling', null));
});

/** An interview scheduled with Laura and Jesús, its stage with a kit of two questions. @return array{Interview, KitQuestion, KitQuestion} */
function interviewWithKit(object $test): array
{
    saveKit($test, [['job_criterion_id' => $test->dc3->id, 'text' => 'Primera'], ['job_criterion_id' => $test->plc->id, 'text' => 'Segunda']]);
    scheduleFor($test, interviewForm($test))->assertSessionHasNoErrors();
    [$first, $second] = KitQuestion::query()->orderBy('position')->get()->all();

    return [Interview::query()->sole(), $first, $second];
}

function scoreAs(object $test, User $who, Interview $interview, array $form): TestResponse
{
    return $test->actingAs($who)->from(route('tenant.recruitment.candidates.show', [$test->a, $test->candidate->id]))
        ->post(route('tenant.recruitment.applications.scorecards.store', [$test->a, $interview->id]), $form);
}

it('takes the scorecard of an interviewer: every question scored 1 to 4, a recommendation, and the notes encrypted', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    Log::spy();

    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 3, $second->id => 2], 'recommendation' => 'yes', 'notes' => 'Explica con orden.'])
        ->assertSessionHasNoErrors()->assertRedirect();

    $card = Scorecard::query()->sole();
    expect($card->interviewer_key)->toBe("user:{$this->laura->id}")
        ->and($card->scores)->toBe([$first->id => 3, $second->id => 2])
        ->and($card->recommendation)->toBe(Recommendation::Yes)
        ->and($card->notes)->toBe('Explica con orden.')
        ->and($card->submitted_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and(DB::table('scorecards')->value('notes'))->not->toContain('Explica');
    Log::shouldHaveReceived('info')->with('recruitment.scorecard_submitted', ['scorecard_id' => $card->id, 'interview_id' => $interview->id])->once();
});

it('a scorecard needs every question scored and a recommendation', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);

    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 3]])->assertSessionHasErrors(["scores.{$second->id}", 'recommendation']);
    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 5, $second->id => 0], 'recommendation' => 'maybe'])->assertSessionHasErrors(["scores.{$first->id}", "scores.{$second->id}", 'recommendation']);
    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 3, $second->id => 3, '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c' => 4], 'recommendation' => 'yes'])->assertSessionHasErrors(['scores']);

    expect(Scorecard::query()->count())->toBe(0);
});

it('takes only the recommendation when the stage has no kit', function (): void {
    scheduleFor($this, interviewForm($this))->assertSessionHasNoErrors();

    scoreAs($this, $this->laura, Interview::query()->sole(), ['recommendation' => 'strong_no'])->assertSessionHasNoErrors();

    expect(Scorecard::query()->sole()->scores)->toBe([]);
});

it('cannot submit twice', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    $form = ['scores' => [$first->id => 3, $second->id => 2], 'recommendation' => 'yes'];

    scoreAs($this, $this->laura, $interview, $form)->assertSessionHasNoErrors();
    scoreAs($this, $this->laura, $interview, $form)->assertSessionHasErrors(['recommendation']);

    expect(Scorecard::query()->count())->toBe(1);
});

it('a cancelled interview takes no scorecard from the panel: 404', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    $interview->update(['cancelled_at' => now()]);

    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 3, $second->id => 2], 'recommendation' => 'yes'])->assertNotFound();

    expect(Scorecard::query()->count())->toBe(0);
});

it('cannot edit after submit', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 3, $second->id => 2], 'recommendation' => 'yes', 'notes' => 'Primera impresión.']);

    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 1, $second->id => 1], 'recommendation' => 'strong_no', 'notes' => 'Cambié de opinión.'])->assertSessionHasErrors();
    $this->actingAs($this->laura)->put(route('tenant.recruitment.applications.scorecards.store', [$this->a, $interview->id]), ['recommendation' => 'no'])->assertMethodNotAllowed();

    $card = Scorecard::query()->sole();
    expect($card->scores)->toBe([$first->id => 3, $second->id => 2])
        ->and($card->recommendation)->toBe(Recommendation::Yes)
        ->and($card->notes)->toBe('Primera impresión.');
});

it('an interviewer not on the interview gets 404', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    $form = ['scores' => [$first->id => 3, $second->id => 2], 'recommendation' => 'yes'];

    // The owner reviews candidates but is not on this interview: a 404, before anything sent is read.
    scoreAs($this, $this->owner, $interview, [])->assertNotFound()->assertSessionHasNoErrors();
    scoreAs($this, memberOf($this->a, TenantRole::Recruiter), $interview, $form)->assertNotFound();
    scoreAs($this, $this->laura, $interview, $form)->assertSessionHasNoErrors();

    $b = Tenant::factory()->create();
    workIn($b);
    $theirs = Interview::factory()->create(['tenant_id' => $b->id]);
    workIn($this->a);
    scoreAs($this, $this->laura, $theirs, $form)->assertNotFound();

    expect(Scorecard::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('submits for an employee of the portal by their key, the way Task 18 will', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);

    $card = resolve(SubmitScorecard::class)->handle($interview, "employee:{$this->boss->id}", new ScorecardData([$first->id => 4, $second->id => 3], Recommendation::StrongYes, null));

    expect($card->interviewer_key)->toBe("employee:{$this->boss->id}")
        ->and(fn () => resolve(SubmitScorecard::class)->handle($interview, 'user:'.$this->owner->id, new ScorecardData([$first->id => 4, $second->id => 3], Recommendation::Yes, null)))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

it('an interviewer cannot see others before submitting', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    $boss = "employee:{$this->boss->id}";
    $laura = "user:{$this->laura->id}";
    resolve(SubmitScorecard::class)->handle($interview, $boss, new ScorecardData([$first->id => 4, $second->id => 3], Recommendation::StrongYes, 'Muy bien.'));

    expect(Scorecard::query()->visibleTo($laura)->count())->toBe(0)
        ->and(Scorecard::query()->visibleTo($boss)->pluck('interviewer_key')->all())->toBe([$boss])
        ->and(Scorecard::query()->visibleTo('user:'.$this->owner->id)->count())->toBe(0);

    // On the page of the candidate Laura, who reviews candidates, sees that Jesús sent his, not what it says.
    $this->actingAs($this->laura)->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertInertia(fn (Assert $page) => $page
        ->where('scorecards', [])
        ->where('interviews.0.interviewers', [['name' => 'Jesús Treviño', 'status' => 'hidden'], ['name' => 'Laura Garza', 'status' => 'pending']])
        ->where('evaluation', [
            'interviewId' => $interview->id, 'title' => 'Entrevista · mar 1 dic, 12:00',
            'questions' => [
                ['id' => $first->id, 'criterion' => 'Constancia DC-3 vigente', 'text' => 'Primera', 'anchors' => SaveInterviewKit::DEFAULT_ANCHORS],
                ['id' => $second->id, 'criterion' => 'Manejo de PLC', 'text' => 'Segunda', 'anchors' => SaveInterviewKit::DEFAULT_ANCHORS],
            ],
        ]));

    // The owner, not on the interview, reads every scorecard sent.
    $this->actingAs($this->owner)->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertInertia(fn (Assert $page) => $page
        ->where('scorecards', [['who' => 'Jesús Treviño', 'stage' => 'Entrevista', 'recommendation' => 'strong_yes', 'average' => 3.5, 'notes' => 'Muy bien.']])
        ->where('interviews.0.interviewers', [['name' => 'Jesús Treviño', 'status' => 'shown'], ['name' => 'Laura Garza', 'status' => 'pending']])
        ->where('evaluation', null));

    // Once Laura sends hers, she reads both, and has nothing left to send.
    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 2, $second->id => 2], 'recommendation' => 'no'])->assertSessionHasNoErrors();
    expect(Scorecard::query()->visibleTo($laura)->count())->toBe(2);
    $this->actingAs($this->laura)->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertInertia(fn (Assert $page) => $page
        ->has('scorecards', 2)
        ->where('interviews.0.interviewers', [['name' => 'Jesús Treviño', 'status' => 'shown'], ['name' => 'Laura Garza', 'status' => 'shown']])
        ->where('evaluation', null));
});

// Ruling R21: whoever wrote the notes reads them; RH not on the interview reads every one; a co-interviewer reads the
// scores and the call of the others, never their notes; a manager of the portal never reads anyone else's.
it('shows the notes of a scorecard to its author and to RH not on the interview, never to a co-interviewer', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    resolve(SubmitScorecard::class)->handle($interview, "employee:{$this->boss->id}", new ScorecardData([$first->id => 4, $second->id => 3], Recommendation::Yes, 'Nota de Jesús'));
    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 2, $second->id => 2], 'recommendation' => 'no', 'notes' => 'Nota de Laura'])->assertSessionHasNoErrors();
    $notes = fn (User $viewer): array => collect($this->actingAs($viewer)->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->inertiaProps('scorecards'))->pluck('notes', 'who')->all();

    expect($notes($this->owner))->toBe(['Jesús Treviño' => 'Nota de Jesús', 'Laura Garza' => 'Nota de Laura'])
        ->and($notes($this->laura))->toBe(['Jesús Treviño' => null, 'Laura Garza' => 'Nota de Laura'])
        ->and(json_encode($this->actingAs($this->laura)->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->inertiaProps()))->not->toContain('Nota de Jesús');
});

it('gives a manager of the portal their own notes only, the way Task 18 reads them', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    resolve(SubmitScorecard::class)->handle($interview, "employee:{$this->boss->id}", new ScorecardData([$first->id => 4, $second->id => 3], Recommendation::Yes, 'Nota de Jesús'));
    scoreAs($this, $this->laura, $interview, ['scores' => [$first->id => 2, $second->id => 2], 'recommendation' => 'no', 'notes' => 'Nota de Laura']);
    $boss = "employee:{$this->boss->id}";
    $outsider = 'employee:9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c';
    $read = fn (string $viewer, bool $onInterview): array => Scorecard::query()->orderBy('interviewer_key')->get()
        ->map(fn (Scorecard $card): ?string => $card->notesFor($viewer, $onInterview))->all();

    expect($read($boss, true))->toBe(['Nota de Jesús', null])
        ->and($read($outsider, false))->toBe([null, null])
        ->and($read("user:{$this->laura->id}", true))->toBe([null, 'Nota de Laura'])
        ->and($read("user:{$this->owner->id}", false))->toBe(['Nota de Jesús', 'Nota de Laura']);
});

it('the board reads the evaluations in and the next interview from what was scheduled and sent', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    resolve(SubmitScorecard::class)->handle($interview, "employee:{$this->boss->id}", new ScorecardData([$first->id => 4, $second->id => 3], Recommendation::Yes, null));

    $this->get(route('tenant.recruitment.vacancies.show', [$this->a, $this->vacancy->id, 'stage' => 'interview']))->assertInertia(fn (Assert $page) => $page
        ->where('lanes', fn ($lanes): bool => collect($lanes)->flatMap(fn ($lane) => $lane['cards'])->firstWhere('id', $this->application->id) === null
            ? false
            : collect(collect($lanes)->flatMap(fn ($lane) => $lane['cards'])->firstWhere('id', $this->application->id))->only(['next', 'score'])->all() === [
                'next' => ['text' => 'Entrevista el 1 dic, 12:00', 'icon' => 'calendar'],
                'score' => ['label' => 'Evaluaciones', 'met' => 1, 'of' => 2],
            ]));
});

it('does not move an interview of an application no longer in the process, nor one that already has a scorecard sent', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    $move = fn (): TestResponse => $this->from('/')->put(route('tenant.recruitment.applications.interviews.update', [$this->a, $interview->id]), ['date' => '2026-12-02', 'starts' => '09:00', 'ends' => '10:00', 'location' => 'Planta']);

    $this->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    $move()->assertSessionHasErrors(['date' => ScheduleInterview::NOT_SCHEDULABLE]);

    $this->application->update(['disposition' => Disposition::Active, 'disposed_at' => null]);
    resolve(SubmitScorecard::class)->handle($interview, "employee:{$this->boss->id}", new ScorecardData([$first->id => 4, $second->id => 3], Recommendation::Yes, null));
    $move()->assertSessionHasErrors(['date' => 'Esta entrevista ya tiene evaluaciones enviadas: ya ocurrió y no se puede mover.']);

    expect($interview->refresh()->sequence)->toBe(0);
    Notification::assertSentOnDemandTimes(InterviewScheduled::class, 3);
});

it('locks the kit of a stage once a scorecard against it was sent, and the editor says so', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);
    // While nothing was sent, the kit still changes.
    saveKit($this, [['id' => $first->id, 'job_criterion_id' => $this->dc3->id, 'text' => 'Primera, mejor dicha'], ['id' => $second->id, 'job_criterion_id' => $this->plc->id, 'text' => 'Segunda']])->assertSessionHasNoErrors();
    $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $this->vacancy->id]))->assertInertia(fn (Assert $page) => $page->where('kits.0.locked', false));

    resolve(SubmitScorecard::class)->handle($interview, "employee:{$this->boss->id}", new ScorecardData([$first->id => 4, $second->id => 3], Recommendation::Yes, null));

    foreach ([
        [['id' => $first->id, 'job_criterion_id' => $this->dc3->id, 'text' => 'Otra redacción'], ['id' => $second->id, 'job_criterion_id' => $this->plc->id, 'text' => 'Segunda']],
        [['id' => $second->id, 'job_criterion_id' => $this->plc->id, 'text' => 'Segunda'], ['id' => $first->id, 'job_criterion_id' => $this->dc3->id, 'text' => 'Primera, mejor dicha']],
        [['id' => $first->id, 'job_criterion_id' => $this->dc3->id, 'text' => 'Primera, mejor dicha', 'anchors' => ['a', 'b', 'c', 'd']], ['id' => $second->id, 'job_criterion_id' => $this->plc->id, 'text' => 'Segunda']],
        [['id' => $first->id, 'job_criterion_id' => $this->dc3->id, 'text' => 'Primera, mejor dicha']],
        [],
    ] as $questions) {
        saveKit($this, $questions)->assertSessionHasErrors(['questions' => SaveInterviewKit::LOCKED]);
    }

    expect(array_column(kitOf(interviewStage($this->vacancy)), 'text'))->toBe(['Primera, mejor dicha', 'Segunda'])
        ->and(kitOf(interviewStage($this->vacancy))[0]['anchors'])->toBe(SaveInterviewKit::DEFAULT_ANCHORS)
        ->and(SaveInterviewKit::LOCKED)->toContain('evaluaciones enviadas');
    $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $this->vacancy->id]))->assertInertia(fn (Assert $page) => $page->where('kits.0.locked', true));
});

it('the action itself names each question left without a score', function (): void {
    [$interview, $first, $second] = interviewWithKit($this);

    try {
        resolve(SubmitScorecard::class)->handle($interview, "employee:{$this->boss->id}", new ScorecardData([$first->id => 4], Recommendation::Yes, null));
        $errors = [];
    } catch (Illuminate\Validation\ValidationException $refused) {
        $errors = $refused->errors();
    }

    expect($errors)->toBe(["scores.{$second->id}" => ['Falta calificar esta pregunta.']])
        ->and(Scorecard::query()->count())->toBe(0);
});

it('sends no invitation for an interview that is gone', function (): void {
    App\Modules\Recruitment\Jobs\SendInterviewInvitation::dispatchSync($this->a->id, '0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5b', App\Modules\Recruitment\Jobs\SendInterviewInvitation::CANDIDATE, $this->owner->id);

    Notification::assertNothingSent();
});
