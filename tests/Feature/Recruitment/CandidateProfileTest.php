<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\MarkCandidateInternal;
use App\Modules\Recruitment\Actions\MoveApplication;
use App\Modules\Recruitment\Actions\RejectApplications;
use App\Modules\Recruitment\Actions\WithdrawApplication;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\QuestionType;
use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Http\Controllers\Panel\CandidateController;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyQuestion;
use App\Modules\Recruitment\Support\CandidateProfile;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(MarkCandidateInternal::class, CandidateProfile::class, App\Modules\Onboarding\Support\EloquentOnboardingFileOf::class, App\Modules\Recruitment\Support\ProfileOffer::class);

// The page of one candidate in the panel: who they are and how to reach them, their CV and its versions, each application
// with its history and answers, the scorecards, what the AI read, the offer and what they consented to. Only whoever
// reviews candidates opens it; every look and every download goes to the audit trail.

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    Storage::fake(config()->string('filesystems.recruitment_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = profileVacancy($this->a);
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Óscar Medina Ruiz', 'email' => 'oscar@example.com', 'mobile' => '+528123456789']);
    $this->application = profileApplication($this->vacancy, $this->candidate);
});

/** A vacancy with the six stages of the «Estándar» pipeline. */
function profileVacancy(Tenant $tenant, string $title = 'Técnico de mantenimiento eléctrico'): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => $title]);
    $stages = [['Postulados', StageType::Applied], ['Filtro', StageType::Screening], ['Entrevista', StageType::Interview], ['Evaluación', StageType::Assessment], ['Oferta', StageType::Offer], ['Contratados', StageType::Hired]];

    foreach ($stages as $position => [$name, $type]) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => $name, 'type' => $type, 'position' => $position]);
    }

    return $vacancy;
}

function profileStage(Vacancy $vacancy, StageType $type): PipelineStage
{
    return PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('type', $type)->firstOrFail();
}

/** The candidate applied to the vacancy from the careers page, and is now in that stage. */
function profileApplication(Vacancy $vacancy, Candidate $candidate, StageType $type = StageType::Applied, array $overrides = []): Application
{
    $source = Source::query()->where('name', 'Página de empleos')->first() ?? Source::factory()->create(['tenant_id' => $vacancy->tenant_id, 'name' => 'Página de empleos']);
    $application = Application::factory()->create(['tenant_id' => $vacancy->tenant_id, 'candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => profileStage($vacancy, $type)->id, 'source_id' => $source->id, 'applied_at' => now()->subDays(9), ...$overrides]);
    StageTransition::factory()->create(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'application_id' => $application->id, 'from_type' => null, 'to_type' => StageType::Applied, 'source_id' => $source->id, 'actor_key' => 'candidate', 'occurred_at' => now()->subDays(9)]);

    return $application;
}

function profilePage(object $test, ?Candidate $candidate = null, array $query = []): Illuminate\Testing\TestResponse
{
    return $test->get(route('tenant.recruitment.candidates.show', [$test->a, ($candidate ?? $test->candidate)->id, ...$query]));
}

function profileFile(Candidate $candidate, array $overrides = []): CandidateFile
{
    $file = CandidateFile::factory()->create(['tenant_id' => $candidate->tenant_id, 'candidate_id' => $candidate->id, 'original_name' => 'CV-Oscar-Medina.pdf', ...$overrides]);
    Storage::disk(config()->string('filesystems.recruitment_files'))->put($file->path, '%PDF-1.4 contenido');

    return $file;
}

it('viewing writes recruitment.candidate_viewed audit', function (): void {
    profilePage($this)->assertOk()->assertInertia(fn (Assert $page) => $page->component('recruitment/candidate')
        ->where('candidate.name', 'Óscar Medina Ruiz')->where('candidate.email', 'oscar@example.com')->where('candidate.mobile', '+528123456789')
        ->where('focus.id', $this->application->id)->where('focus.vacancyTitle', 'Técnico de mantenimiento eléctrico')
        ->where('focus.stage', 'Postulados')->where('focus.source', 'Página de empleos')->where('focus.appliedOn', '2026-11-18'));

    $entry = AuditEntry::query()->where('event', 'recruitment.candidate_viewed')->sole();
    expect($entry->subject_id)->toBe($this->candidate->id)
        ->and($entry->actor_id)->toBe($this->owner->id)
        ->and($entry->metadata)->toBe(['application_id' => $this->application->id]);
});

it('a blocked candidate (retention) is 404', function (): void {
    $file = profileFile($this->candidate);
    $this->candidate->update(['blocked_at' => now()]);

    profilePage($this)->assertNotFound();
    $this->get(route('tenant.recruitment.candidates.files.show', [$this->a, $this->candidate->id, $file->id]))->assertNotFound();
    expect(AuditEntry::query()->where('event', 'like', 'recruitment.%')->count())->toBe(0);
});

it('B cannot see A\'s candidate (404)', function (): void {
    $file = profileFile($this->candidate);
    $b = Tenant::factory()->create(['slug' => 'bravo']);
    $this->actingAs(memberOf($b, TenantRole::Owner));
    workIn($b);

    $this->get(route('tenant.recruitment.candidates.show', [$b, $this->candidate->id]))->assertNotFound();
    $this->get(route('tenant.recruitment.candidates.files.show', [$b, $this->candidate->id, $file->id]))->assertNotFound();
    $this->post(route('tenant.recruitment.candidates.internal', [$b, $this->candidate->id]), ['employee_id' => Employee::factory()->create(['tenant_id' => $b->id])->id])->assertNotFound();
});

it('only whoever reviews candidates opens the page: a viewer of recruitment is refused', function (): void {
    $file = profileFile($this->candidate);
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    profilePage($this)->assertForbidden();
    $this->get(route('tenant.recruitment.candidates.files.show', [$this->a, $this->candidate->id, $file->id]))->assertForbidden();
    $this->getJson(route('tenant.recruitment.candidates.employees', [$this->a, 'q' => 'a']))->assertForbidden();

    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));
    profilePage($this)->assertOk();
});

it('downloads the current CV and lists the older versions, each download in the audit trail', function (): void {
    $old = profileFile($this->candidate, ['original_name' => 'cv-viejo.pdf', 'bytes' => 90_000, 'created_at' => now()->subMonths(6)]);
    $current = profileFile($this->candidate, ['original_name' => '../CV-Oscar-Medina.pdf', 'bytes' => 212_000, 'text_status' => 'ok', 'application_id' => $this->application->id]);

    profilePage($this)->assertInertia(fn (Assert $page) => $page->has('cvs', 2)
        ->where('cvs.0.id', $current->id)->where('cvs.0.name', '../CV-Oscar-Medina.pdf')->where('cvs.0.bytes', 212_000)->where('cvs.0.readable', true)
        ->where('cvs.1.id', $old->id)->where('cvs.1.readable', false));

    $response = $this->get(route('tenant.recruitment.candidates.files.show', [$this->a, $this->candidate->id, $current->id]))->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('attachment')->toContain('CV-Oscar-Medina.pdf')->not->toContain('..');

    $entry = AuditEntry::query()->where('event', 'recruitment.cv_downloaded')->sole();
    expect($entry->subject_id)->toBe($current->id)->and($entry->metadata)->toBe(['kind' => 'cv']);
});

it('downloads an attachment of a file question the same way, and never a file of another candidate', function (): void {
    $question = VacancyQuestion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Adjunte su constancia DC-3', 'type' => QuestionType::File]);
    $attachment = profileFile($this->candidate, ['kind' => 'attachment', 'original_name' => 'dc3.pdf', 'application_id' => $this->application->id]);
    $this->application->update(['answers' => [$question->id => $attachment->id]]);
    $other = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    $theirs = profileFile($other);

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('answers', [['question' => 'Adjunte su constancia DC-3', 'answer' => 'dc3.pdf', 'fileId' => $attachment->id]]));

    $this->get(route('tenant.recruitment.candidates.files.show', [$this->a, $this->candidate->id, $attachment->id]))->assertOk();
    expect(AuditEntry::query()->where('event', 'recruitment.attachment_downloaded')->sole()->metadata)->toBe(['kind' => 'attachment']);

    $this->get(route('tenant.recruitment.candidates.files.show', [$this->a, $this->candidate->id, $theirs->id]))->assertNotFound();
    $letter = profileFile($this->candidate, ['kind' => 'offer_letter']);
    $this->get(route('tenant.recruitment.candidates.files.show', [$this->a, $this->candidate->id, $letter->id]))->assertNotFound();
});

it('shows the answers of the application in focus, in the order of the questions', function (): void {
    $night = VacancyQuestion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => '¿Puede rolar turnos?', 'type' => QuestionType::YesNo, 'position' => 1]);
    $years = VacancyQuestion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => '¿Cuántos años de experiencia tiene?', 'type' => QuestionType::Choice, 'options' => ['1 a 2', '3 a 5'], 'position' => 0]);
    $dc3 = VacancyQuestion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => '¿Tiene la DC-3?', 'type' => QuestionType::YesNo, 'position' => 2]);
    VacancyQuestion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Sin contestar', 'position' => 3]);
    $this->application->update(['answers' => [$night->id => 'yes', $years->id => '3 a 5', $dc3->id => 'no']]);

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('answers', [
        ['question' => '¿Cuántos años de experiencia tiene?', 'answer' => '3 a 5', 'fileId' => null],
        ['question' => '¿Puede rolar turnos?', 'answer' => 'Sí', 'fileId' => null],
        ['question' => '¿Tiene la DC-3?', 'answer' => 'No', 'fileId' => null],
    ]));
});

it('lists every application of the person and focuses the one asked for, else the latest', function (): void {
    $other = profileVacancy($this->a, 'Operador de montacargas');
    $older = profileApplication($other, $this->candidate, StageType::Screening, ['applied_at' => now()->subMonths(6), 'disposition' => Disposition::Withdrawn, 'disposed_at' => now()->subMonths(5)]);
    $elsewhere = profileApplication(profileVacancy($this->a, 'Otra'), Candidate::factory()->create(['tenant_id' => $this->a->id]));

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('focus.id', $this->application->id)->has('applications', 2)
        ->where('applications.0.id', $this->application->id)->where('applications.0.current', true)->where('applications.0.disposition', 'active')
        ->where('applications.1.id', $older->id)->where('applications.1.vacancyTitle', 'Operador de montacargas')->where('applications.1.stage', 'Filtro')
        ->where('applications.1.disposition', 'withdrawn')->where('applications.1.current', false));
    profilePage($this, query: ['application' => $older->id])->assertInertia(fn (Assert $page) => $page->where('focus.id', $older->id)->where('focus.stage', 'Filtro'));
    profilePage($this, query: ['application' => $elsewhere->id])->assertInertia(fn (Assert $page) => $page->where('focus.id', $this->application->id));
});

it('tells the history of the application in focus: who moved it and when, the newest first', function (): void {
    $mover = User::factory()->create(['name' => 'Laura Garza']);
    $boss = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Jesús Treviño']);
    $screening = profileStage($this->vacancy, StageType::Screening);
    $interview = profileStage($this->vacancy, StageType::Interview);
    $add = fn (TransitionEvent $event, PipelineStage $from, PipelineStage $to, string $actor, string $at) => StageTransition::factory()->create([
        'tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'application_id' => $this->application->id, 'event' => $event,
        'from_type' => $from->type, 'to_type' => $to->type, 'from_stage_id' => $from->id, 'to_stage_id' => $to->id,
        'source_id' => $this->application->source_id, 'actor_key' => $actor, 'occurred_at' => CarbonImmutable::parse($at),
    ]);
    $add(TransitionEvent::Moved, profileStage($this->vacancy, StageType::Applied), $screening, "user:{$mover->id}", '2026-11-20 15:14:00');
    $add(TransitionEvent::Moved, $screening, $interview, "employee:{$boss->id}", '2026-11-21 16:00:00');
    $add(TransitionEvent::Rejected, $interview, $interview, "user:{$mover->id}", '2026-11-22 16:00:00');
    $add(TransitionEvent::Restored, $interview, $interview, "user:{$mover->id}", '2026-11-23 16:00:00');
    $add(TransitionEvent::Withdrawn, $interview, $interview, 'candidate', '2026-11-24 16:00:00');
    AiAssessment::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'requested_by_user_id' => $mover->id, 'met_count' => 2, 'criteria_count' => 5, 'created_at' => CarbonImmutable::parse('2026-11-19 14:02:00')]);

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('history', [
        ['when' => '24 nov, 10:00', 'what' => 'Se retiró del proceso', 'who' => 'La persona candidata'],
        ['when' => '23 nov, 10:00', 'what' => 'Volvió al proceso en Entrevista', 'who' => 'Laura Garza'],
        ['when' => '22 nov, 10:00', 'what' => 'Rechazada en Entrevista', 'who' => 'Laura Garza'],
        ['when' => '21 nov, 10:00', 'what' => 'Pasó a Entrevista', 'who' => 'Jesús Treviño'],
        ['when' => '20 nov, 9:14', 'what' => 'Pasó a Filtro', 'who' => 'Laura Garza'],
        ['when' => '19 nov, 8:02', 'what' => 'Evaluación de la IA: cumple 2 de 5', 'who' => 'La pidió Laura Garza'],
        ['when' => '18 nov, 12:00', 'what' => 'Se postuló', 'who' => 'Página de empleos'],
    ]));
});

it('names each step by what happened and the real stage, even between two interview stages', function (): void {
    $first = profileStage($this->vacancy, StageType::Interview);
    $first->update(['name' => 'Entrevista con RH']);
    $second = PipelineStage::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_template_id' => null, 'name' => 'Entrevista técnica', 'type' => StageType::Interview, 'position' => 20]);
    $reason = RejectionReason::query()->whereNull('archived_at')->firstOrFail();
    $move = resolve(MoveApplication::class);

    $this->travelTo('2026-11-28 16:00:00');
    $move->handle($this->application->refresh(), $first, $this->owner->id);
    $this->travelTo('2026-11-28 17:00:00');
    $move->handle($this->application->refresh(), $second, $this->owner->id);
    $this->travelTo('2026-11-28 18:00:00');
    resolve(RejectApplications::class)->handle($this->vacancy, [$this->application->id], $reason->id, $this->owner->id);
    $this->travelTo('2026-11-28 19:00:00');
    $move->handle($this->application->refresh(), $second, $this->owner->id);
    $this->travelTo('2026-11-28 20:00:00');
    resolve(WithdrawApplication::class)->handle($this->application->refresh());

    expect(StageTransition::query()->where('application_id', $this->application->id)->orderBy('occurred_at')->get()->map(fn (StageTransition $step): array => [$step->event, $step->to_stage_id])->all())->toBe([
        [TransitionEvent::Applied, null],
        [TransitionEvent::Moved, $first->id],
        [TransitionEvent::Moved, $second->id],
        [TransitionEvent::Rejected, $second->id],
        [TransitionEvent::Restored, $second->id],
        [TransitionEvent::Withdrawn, $second->id],
    ]);
    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('history', [
        ['when' => '28 nov, 14:00', 'what' => 'Se retiró del proceso', 'who' => 'La persona candidata'],
        ['when' => '28 nov, 13:00', 'what' => 'Volvió al proceso en Entrevista técnica', 'who' => $this->owner->name],
        ['when' => '28 nov, 12:00', 'what' => 'Rechazada en Entrevista técnica', 'who' => $this->owner->name],
        ['when' => '28 nov, 11:00', 'what' => 'Pasó a Entrevista técnica', 'who' => $this->owner->name],
        ['when' => '28 nov, 10:00', 'what' => 'Pasó a Entrevista con RH', 'who' => $this->owner->name],
        ['when' => '18 nov, 12:00', 'what' => 'Se postuló', 'who' => 'Página de empleos'],
    ]));
});

it('the history says the candidate accepted or declined the offer, and who recorded it when RH did', function (TransitionEvent $event, string $what, string $actor, string $who): void {
    StageTransition::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'application_id' => $this->application->id, 'event' => $event, 'from_type' => StageType::Offer, 'to_type' => StageType::Offer, 'source_id' => $this->application->source_id, 'actor_key' => $actor === 'owner' ? "user:{$this->owner->id}" : 'candidate', 'occurred_at' => now()->addHour()]);

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('history.0', ['when' => '27 nov, 13:00', 'what' => $what, 'who' => $who === 'owner' ? $this->owner->name : $who]));
})->with([
    'accepted from their link' => [TransitionEvent::Accepted, 'Aceptó la oferta', 'candidate', 'La persona candidata'],
    'accepted, recorded by RH' => [TransitionEvent::Accepted, 'Aceptó la oferta', 'owner', 'owner'],
    'declined from their link' => [TransitionEvent::Declined, 'Declinó la oferta', 'candidate', 'La persona candidata'],
    'hired by RH' => [TransitionEvent::Hired, 'Lo contrataron', 'owner', 'owner'],
]);

it('a person RH added by hand shows who added them', function (): void {
    $brenda = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    $application = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $brenda->id, 'vacancy_id' => $this->vacancy->id, 'source_id' => $this->application->source_id]);
    StageTransition::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'application_id' => $application->id, 'from_type' => null, 'to_type' => StageType::Applied, 'source_id' => $application->source_id, 'actor_key' => "user:{$this->owner->id}", 'occurred_at' => now()]);

    profilePage($this, $brenda)->assertInertia(fn (Assert $page) => $page->where('history', [['when' => '27 nov, 12:00', 'what' => 'Lo agregaron al proceso', 'who' => $this->owner->name]]));
});

it('shows what the AI read, criterion by criterion, only once there is an assessment', function (): void {
    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('ai', null)->where('scorecards', [])->where('offer', null));

    $dc3 = JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Constancia DC-3 vigente', 'kind' => CriterionKind::Required, 'position' => 0]);
    $plc = JobCriterion::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'text' => 'Manejo de PLC', 'kind' => CriterionKind::Preferred, 'position' => 1]);
    $reader = User::factory()->create(['name' => 'Laura Garza']);
    AiAssessment::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'created_at' => now()->subDays(3)]);
    AiAssessment::factory()->create([
        'tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'model' => 'claude-2026-10', 'requested_by_user_id' => $reader->id, 'met_count' => 1, 'criteria_count' => 2,
        'verdicts' => [
            ['criterion_id' => $plc->id, 'verdict' => 'no_data', 'quote' => null],
            ['criterion_id' => $dc3->id, 'verdict' => 'meets', 'quote' => 'Constancia DC-3, vigente a marzo de 2027.'],
            ['criterion_id' => 'gone', 'verdict' => 'meets', 'quote' => 'x'],
            ['criterion_id' => $dc3->id, 'verdict' => 'invented', 'quote' => 'x'],
        ],
    ]);

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('ai', [
        'when' => '27 nov', 'model' => 'claude-2026-10', 'requestedBy' => 'Laura Garza', 'met' => 1, 'of' => 2, 'partial' => 0, 'notMet' => 0, 'noData' => 1,
        'criteria' => [
            ['text' => 'Constancia DC-3 vigente', 'kind' => 'required', 'verdict' => 'meets', 'quote' => 'Constancia DC-3, vigente a marzo de 2027.'],
            ['text' => 'Manejo de PLC', 'kind' => 'preferred', 'verdict' => 'no_data', 'quote' => null],
        ],
    ]));
});

it('shows the scorecards sent and the latest offer, once they exist', function (): void {
    $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'pipeline_stage_id' => profileStage($this->vacancy, StageType::Interview)->id]);
    $boss = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Jesús Treviño']);
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'interviewer_key' => "employee:{$boss->id}", 'scores' => ['a' => 3, 'b' => 4, 'c' => 3, 'd' => 3], 'recommendation' => Recommendation::Yes, 'notes' => 'Notas privadas']);
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'scores' => ['a' => 1], 'submitted_at' => null]);
    Offer::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'version' => 1, 'status' => OfferStatus::Superseded]);
    Offer::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'version' => 2, 'status' => OfferStatus::Sent, 'salary_cents' => 1_850_000, 'salary_unit' => 'MONTH', 'start_on' => '2026-12-07']);

    profilePage($this)->assertInertia(fn (Assert $page) => $page
        // Ruling R21: RH not on the interview reads the notes for RH.
        ->where('scorecards', [['who' => 'Jesús Treviño', 'stage' => 'Entrevista', 'recommendation' => 'yes', 'average' => 3.25, 'notes' => 'Notas privadas']])
        ->where('offer', ['version' => 2, 'status' => 'sent', 'salaryCents' => 1_850_000, 'salaryUnit' => 'MONTH', 'startOn' => '2026-12-07']));
});

it('names each interviewer with where their scorecard stands for whoever looks', function (): void {
    $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->application->id, 'pipeline_stage_id' => profileStage($this->vacancy, StageType::Interview)->id]);
    $boss = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Jesús Treviño']);
    $mine = "user:{$this->owner->id}";
    foreach ([$mine, "employee:{$boss->id}", 'employee:0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5b'] as $key) {
        App\Modules\Recruitment\Models\InterviewInterviewer::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'interviewer_key' => $key]);
    }
    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'interviewer_key' => "employee:{$boss->id}"]);
    $team = fn (): array => collect(profilePage($this)->assertOk()->inertiaProps('interviews.0.interviewers'))->pluck('status', 'name')->all();

    expect($team())->toEqual(['' => 'pending', 'Jesús Treviño' => 'hidden', $this->owner->name => 'pending']);

    Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $interview->id, 'interviewer_key' => $mine]);

    expect($team())->toEqual(['' => 'pending', 'Jesús Treviño' => 'shown', $this->owner->name => 'shown']);
});

it('says what the person consented to, whether the AI may read their CV, and their open ARCO requests', function (): void {
    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::Process, 'notice_version' => 3, 'given_at' => '2026-11-18 18:00:00']);
    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('privacy.ai', 'pending'));

    CandidateConsent::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'notice_version' => 3, 'given_at' => '2026-11-18 18:00:00']);
    $request = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'type' => DataRequestType::Rectification, 'due_on' => '2026-12-15']);
    // Fulfilled: its answer reached the person (R28). One answered whose answer has not reached them is still owed.
    DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'status' => 'answered', 'answered_at' => now(), 'answered_by_user_id' => $this->owner->id, 'delivered_at' => now()]);
    $owed = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'type' => DataRequestType::Opposition, 'status' => 'answered', 'answered_at' => now(), 'due_on' => '2026-12-20']);

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('privacy', [
        'ai' => 'allowed',
        'consents' => [
            ['purpose' => 'process', 'version' => 3, 'givenOn' => '2026-11-18', 'revoked' => false],
            ['purpose' => 'ai_assessment_notice', 'version' => 3, 'givenOn' => '2026-11-18', 'revoked' => false],
        ],
        'requests' => [['id' => $request->id, 'type' => 'rectification', 'dueOn' => '2026-12-15'], ['id' => $owed->id, 'type' => 'opposition', 'dueOn' => '2026-12-20']],
    ]));

    CandidateConsent::query()->where('purpose', ConsentPurpose::AiAssessmentNotice)->update(['revoked_at' => now()]);
    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('privacy.ai', 'opposed')->where('privacy.consents.1.revoked', true));
});

it('props carry no CV text, no file path and no personal data of the employee', function (): void {
    profileFile($this->candidate, ['extracted_text' => 'Texto del CV muy privado', 'text_status' => 'ok']);
    $center = WorkCenter::factory()->create(['tenant_id' => $this->a->id]);
    $employee = staffOf($this->a, $center, 1)->first();
    resolve(MarkCandidateInternal::class)->handle($this->candidate, $employee->id, $this->owner->id);

    $props = json_encode(profilePage($this)->assertInertia(fn (Assert $page) => $page->where('candidate.internal', true))->inertiaProps());

    expect($props)->not->toContain('Texto del CV muy privado')
        ->not->toContain('recruitment/')
        ->not->toContain('gender')
        ->not->toContain('female')
        ->and(array_keys(profilePage($this)->inertiaProps('cvs.0')))->toBe(['id', 'name', 'bytes', 'uploadedOn', 'readable']);
});

it('marking internal needs an active employee of this company', function (): void {
    $center = WorkCenter::factory()->create(['tenant_id' => $this->a->id]);
    $employee = staffOf($this->a, $center, 1)->first();
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'area_id' => $employee->area_id]);
    $b = Tenant::factory()->create();
    $foreign = Employee::factory()->create(['tenant_id' => $b->id]);
    $second = profileApplication(profileVacancy($this->a, 'Operador de montacargas'), $this->candidate);
    $mark = fn (string $employeeId) => $this->post(route('tenant.recruitment.candidates.internal', [$this->a, $this->candidate->id]), ['employee_id' => $employeeId]);

    $mark($gone->id)->assertSessionHasErrors(['employee_id' => 'Esa persona no trabaja en la empresa.']);
    $mark($foreign->id)->assertSessionHasErrors(['employee_id' => 'Esa persona no trabaja en la empresa.']);
    $mark('not-a-uuid')->assertSessionHasErrors('employee_id');
    expect($this->candidate->refresh()->employee_id)->toBeNull();

    $mark($employee->id)->assertSessionHasNoErrors()->assertRedirect();

    expect($this->candidate->refresh()->employee_id)->toBe($employee->id)
        ->and(Application::query()->whereIn('id', [$this->application->id, $second->id])->pluck('employee_id')->unique()->all())->toBe([$employee->id]);
    Notification::assertNothingSent();
});

it('finds the active people of the company by name for the internal mark, nobody else', function (): void {
    $center = WorkCenter::factory()->create(['tenant_id' => $this->a->id]);
    $employee = staffOf($this->a, $center, 1)->first();
    $employee->update(['name' => 'Iván Guerra']);
    Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'area_id' => $employee->area_id, 'name' => 'Iván Baja']);
    Employee::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'name' => 'Iván Ajeno']);

    $this->getJson(route('tenant.recruitment.candidates.employees', [$this->a, 'q' => 'iván']))->assertOk()
        ->assertExactJson([['value' => $employee->id, 'label' => 'Iván Guerra']]);
});

it('offers to move the application in focus to its next stage, never to the offer nor the hire, and nothing once it left', function (): void {
    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('focus.nextStage', ['id' => profileStage($this->vacancy, StageType::Screening)->id, 'name' => 'Filtro']));

    $this->application->update(['pipeline_stage_id' => profileStage($this->vacancy, StageType::Assessment)->id]);
    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('focus.stageType', 'assessment')->where('focus.nextStage', null));

    $this->application->update(['pipeline_stage_id' => profileStage($this->vacancy, StageType::Applied)->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('focus.disposition', 'rejected')->where('focus.nextStage', null));
});

it('finds an active person past a page of deactivated ones with the same name', function (): void {
    $center = WorkCenter::factory()->create(['tenant_id' => $this->a->id]);
    $employee = staffOf($this->a, $center, 1)->first();
    $employee->update(['name' => 'Iván Zúñiga']);
    Employee::factory()->deactivated()->count(CandidateController::EMPLOYEES + 1)->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'area_id' => $employee->area_id, 'name' => 'Iván Arce']);

    $this->getJson(route('tenant.recruitment.candidates.employees', [$this->a, 'q' => 'iván']))->assertOk()
        ->assertExactJson([['value' => $employee->id, 'label' => 'Iván Zúñiga']]);
});

it('rejects the application in focus with a reason of the catalog, as from the board', function (): void {
    $archived = RejectionReason::query()->whereNull('archived_at')->orderBy('position')->firstOrFail();
    $archived->update(['archived_at' => now()]);
    $active = RejectionReason::query()->whereNull('archived_at')->orderBy('position')->get();

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('reasons', $active->map(fn (RejectionReason $reason): array => ['value' => $reason->id, 'label' => $reason->name])->values()->all()));

    $this->post(route('tenant.recruitment.applications.reject', [$this->a, $this->vacancy->id]), ['application_ids' => [$this->application->id], 'reason_id' => $active->first()?->id])
        ->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', '1 postulación rechazada.');

    profilePage($this)->assertInertia(fn (Assert $page) => $page->where('focus.disposition', 'rejected')->where('focus.nextStage', null)
        ->where('history.0.what', 'Rechazada en Postulados')->where('history.0.who', $this->owner->name));
});

it('takes a hired candidate to their onboarding file, and one still in the process nowhere', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->a->id]);
    $this->application->update(['disposition' => Disposition::Hired, 'employee_id' => $employee->id, 'disposed_at' => now()]);
    $file = Database\Factories\Onboarding\OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $employee->id]);
    $page = fn () => $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertOk();

    $page()->assertInertia(fn (Assert $page) => $page->where('onboardingUrl', route('tenant.onboarding.files.show', [$this->a, $file->id])));

    // A file cancelled when the person left is no way to follow: none.
    $file->update(['status' => App\Modules\Onboarding\Enums\FileStatus::Cancelled]);
    $page()->assertInertia(fn (Assert $page) => $page->where('onboardingUrl', null));

    $this->application->update(['disposition' => Disposition::Active, 'employee_id' => null, 'disposed_at' => null]);
    $page()->assertInertia(fn (Assert $page) => $page->where('onboardingUrl', null));
});

it('says the day of the week and the month of an interview in the company\'s clock', function (string $at, string $says): void {
    expect(resolve(CandidateProfile::class)->when(CarbonImmutable::parse($at, 'UTC')))->toBe($says);
})->with([
    ['2027-01-03 18:00:00', 'dom 3 ene, 12:00'], ['2027-02-01 18:00:00', 'lun 1 feb, 12:00'], ['2027-03-02 18:00:00', 'mar 2 mar, 12:00'],
    ['2027-04-07 18:00:00', 'mié 7 abr, 12:00'], ['2027-05-06 18:00:00', 'jue 6 may, 12:00'], ['2027-06-04 18:00:00', 'vie 4 jun, 12:00'],
    ['2027-07-03 18:00:00', 'sáb 3 jul, 12:00'], ['2027-08-02 18:00:00', 'lun 2 ago, 12:00'], ['2027-09-01 18:00:00', 'mié 1 sep, 12:00'],
    ['2027-10-01 18:00:00', 'vie 1 oct, 12:00'], ['2027-11-01 18:00:00', 'lun 1 nov, 12:00'], ['2027-12-01 18:00:00', 'mié 1 dic, 12:00'],
]);
