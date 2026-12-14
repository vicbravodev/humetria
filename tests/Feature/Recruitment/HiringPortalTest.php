<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\DisableHiringManager;
use App\Modules\Recruitment\Actions\EnableHiringManager;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\ResubmitRequisition;
use App\Modules\Recruitment\Enums\Recommendation;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\AiAssessment;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\InterviewInterviewer;
use App\Modules\Recruitment\Models\InterviewKit;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\KitQuestion;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Scorecard;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Recruitment\Notifications\RequisitionDecided;
use App\Modules\Recruitment\Notifications\RequisitionRequested;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Enums\EntryVia;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(EnableHiringManager::class, DisableHiringManager::class, ResubmitRequisition::class, App\Modules\Recruitment\Support\HiringScope::class, App\Modules\Recruitment\Support\HiringWorkerSection::class, App\Modules\Recruitment\Support\VacancyTeam::class);

// «Jefes que contratan» (design §6.4): RH marks, person by person, who answers for hiring from their portal. With the mark
// the person sees «Contratación» in /me: their requisitions, the candidates of their vacancies and their scorecards; never a
// button to move, reject or offer.

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-27 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    // Fixed, not Faker's: every page shares the signed-in user, and a random `@example.com` would match the privacy
    // assertions that look for the candidates' contact data.
    $this->owner->update(['email' => 'duena@acme.mx']);
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->center = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'CEDIS Escobedo']);
    $this->area = Area::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Mantenimiento']);
    $this->boss = Employee::factory()->create([
        'tenant_id' => $this->a->id, 'name' => 'Jesús Treviño Garza', 'email' => 'jesus@acme.mx', 'job_title' => 'Jefe de mantenimiento',
        'work_center_id' => $this->center->id, 'area_id' => $this->area->id,
    ]);
});

/** Collects what is logged from now on, as [message, context]. */
function hiringLogs(): ArrayObject
{
    $lines = new ArrayObject;
    Log::listen(function (MessageLogged $logged) use ($lines): void {
        $lines[] = [$logged->message, $logged->context];
    });

    return $lines;
}

/** RH marks the person as a hiring manager, as the settings tab does. */
function markHiringManager(object $test, Employee $person): void
{
    $test->post(route('tenant.recruitment.settings.hiring-managers.store', $test->a), ['employee_id' => $person->id])->assertSessionHasNoErrors();
    workIn($test->a);
}

section('the «Jefes que contratan» tab', function (): void {
    it('RH marks an active person, and the tab lists them with their vacancies and requisitions', function (): void {
        $logs = hiringLogs();

        markHiringManager($this, $this->boss);

        $manager = HiringManager::query()->sole();
        expect($manager->only(['employee_id', 'enabled_by_user_id']))->toBe(['employee_id' => $this->boss->id, 'enabled_by_user_id' => $this->owner->id])
            ->and(AuditEntry::query()->where('event', 'recruitment.hiring_manager_enabled')->sole()->only(['subject_id', 'metadata']))->toBe(['subject_id' => $manager->id, 'metadata' => ['employee_id' => $this->boss->id]])
            ->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.hiring_manager_enabled')))
            ->toBe([['recruitment.hiring_manager_enabled', ['employee_id' => $this->boss->id, 'by' => $this->owner->id]]]);

        Vacancy::factory()->create(['tenant_id' => $this->a->id, 'hiring_manager_employee_id' => $this->boss->id]);
        Requisition::factory()->count(2)->create(['tenant_id' => $this->a->id, 'requested_by_employee_id' => $this->boss->id]);

        $this->get(route('tenant.recruitment.settings.show', [$this->a, 'tab' => 'hiring']))->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'hiring')
            ->where('counts.hiringManagers', 1)
            ->has('hiringManagers.data', 1)
            ->where('hiringManagers.data.0', [
                'employeeId' => $this->boss->id, 'name' => 'Jesús Treviño Garza', 'where' => 'Mantenimiento · CEDIS Escobedo',
                'vacancies' => 1, 'requisitions' => 2, 'since' => '2026-11-27', 'active' => true,
            ]));
    });

    it('marks only an active person of the company, once', function (): void {
        $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id]);
        $other = Employee::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
        $store = fn (string $id) => $this->post(route('tenant.recruitment.settings.hiring-managers.store', $this->a), ['employee_id' => $id]);

        $store($gone->id)->assertSessionHasErrors('employee_id');
        $store($other->id)->assertSessionHasErrors('employee_id');
        $store('not-a-uuid')->assertSessionHasErrors('employee_id');
        $store($this->boss->id)->assertSessionHasNoErrors();
        $store($this->boss->id)->assertSessionHasErrors('employee_id');
        workIn($this->a);

        expect(HiringManager::query()->pluck('employee_id')->all())->toBe([$this->boss->id])
            ->and(fn () => resolve(EnableHiringManager::class)->handle($gone->id, $this->owner->id))->toThrow(ValidationException::class);
    });

    it('RH takes the mark away: it leaves the team of every vacancy not closed (R22), and it goes to the audit trail', function (): void {
        markHiringManager($this, $this->boss);
        $key = "employee:{$this->boss->id}";
        $laura = memberOf($this->a, TenantRole::Recruiter);
        $draft = Vacancy::factory()->create(['tenant_id' => $this->a->id, 'status' => 'draft', 'work_center_id' => $this->center->id, 'hiring_manager_employee_id' => $this->boss->id]);
        $open = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id]);
        $closed = Vacancy::factory()->create(['tenant_id' => $this->a->id, 'status' => 'closed', 'hiring_manager_employee_id' => $this->boss->id]);
        foreach ([$draft, $open, $closed] as $vacancy) {
            VacancyInterviewer::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'interviewer_key' => $key]);
        }
        VacancyInterviewer::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $draft->id, 'interviewer_key' => "user:{$laura->id}"]);
        $held = hiringInterview(hiringApplicant(hiringVacancy($this->a, 'Electricista'), 'Raúl Peña'), [$key]);
        $card = Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $held->id, 'interviewer_key' => $key]);
        $logs = hiringLogs();

        $this->delete(route('tenant.recruitment.settings.hiring-managers.destroy', [$this->a, $this->boss->id]))
            ->assertSessionHasNoErrors()->assertRedirect()->assertInertiaFlash('toast.message', 'Se quitó de 2 vacantes.');
        workIn($this->a);

        expect(HiringManager::query()->count())->toBe(0)
            ->and($draft->refresh()->hiring_manager_employee_id)->toBeNull()
            ->and(VacancyInterviewer::query()->where('interviewer_key', $key)->pluck('vacancy_id')->all())->toBe([$closed->id])
            ->and($closed->refresh()->hiring_manager_employee_id)->toBe($this->boss->id)
            ->and(VacancyInterviewer::query()->where('vacancy_id', $draft->id)->pluck('interviewer_key')->all())->toBe(["user:{$laura->id}"])
            ->and(InterviewInterviewer::query()->where('interview_id', $held->id)->where('interviewer_key', $key)->exists())->toBeTrue()
            ->and($card->refresh()->interviewer_key)->toBe($key)
            ->and(AuditEntry::query()->where('event', 'recruitment.hiring_manager_disabled')->sole()->metadata)->toEqual(['employee_id' => $this->boss->id, 'vacancies' => 2])
            ->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.hiring_manager_disabled')))
            ->toBe([['recruitment.hiring_manager_disabled', ['employee_id' => $this->boss->id, 'vacancies' => 2, 'by' => $this->owner->id]]]);
        $this->delete(route('tenant.recruitment.settings.hiring-managers.destroy', [$this->a, $this->boss->id]))->assertNotFound();

        // The editor opens without them and saves as it is.
        $page = $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $draft->id]))->assertInertia(fn (Assert $page) => $page->where('vacancy.hiringManagerEmployeeId', null));
        $interviewers = $page->inertiaProps('vacancy.interviewers');
        expect($interviewers)->toBe(["user:{$laura->id}"]);
        $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $draft->id]), [
            'title' => 'Técnico electricista', 'work_center_id' => $this->center->id, 'work_mode' => 'onsite', 'employment_type' => 'FULL_TIME',
            'openings_count' => 1, 'audience' => 'external', 'ai_enabled' => false, 'interviewers' => $interviewers,
        ])->assertSessionHasNoErrors();
        workIn($this->a);
        expect($draft->refresh()->title)->toBe('Técnico electricista');
    });

    it('searches the active people not marked yet, by name only', function (): void {
        Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Martha Ríos Cantú']);
        Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'name' => 'Martín Salas']);
        $marked = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Marta Leal']);
        markHiringManager($this, $marked);

        expect($this->getJson(route('tenant.recruitment.settings.hiring-managers.employees', [$this->a, 'q' => 'mar']))->assertOk()->json())
            ->toBe([['value' => Employee::query()->where('name', 'Martha Ríos Cantú')->value('id'), 'label' => 'Martha Ríos Cantú']]);
    });

    it('only whoever configures recruitment marks people; another company gets a 404', function (): void {
        $this->actingAs(memberOf($this->a, TenantRole::Viewer));
        $this->post(route('tenant.recruitment.settings.hiring-managers.store', $this->a), ['employee_id' => 'x'])->assertForbidden();
        $this->getJson(route('tenant.recruitment.settings.hiring-managers.employees', $this->a))->assertForbidden();
        $this->get(route('tenant.recruitment.settings.show', [$this->a, 'tab' => 'hiring']))->assertOk();

        $this->actingAs($this->owner);
        markHiringManager($this, $this->boss);
        $b = Tenant::factory()->create();
        $this->actingAs(memberOf($b, TenantRole::Owner));
        $this->delete(route('tenant.recruitment.settings.hiring-managers.destroy', [$b, $this->boss->id]))->assertNotFound();
        $this->get(route('tenant.recruitment.settings.show', [$b, 'tab' => 'hiring']))->assertInertia(fn (Assert $page) => $page->has('hiringManagers.data', 0));
        workIn($this->a);
        expect(HiringManager::query()->count())->toBe(1);
    });
});

/** A vacancy of the company with the six stages of the «Estándar» pipeline. */
function hiringVacancy(Tenant $tenant, string $title, array $attributes = []): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => $title, ...$attributes]);

    foreach ([['Postulados', StageType::Applied], ['Filtro', StageType::Screening], ['Entrevista', StageType::Interview], ['Evaluación', StageType::Assessment], ['Oferta', StageType::Offer], ['Contratados', StageType::Hired]] as $position => [$name, $type]) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => $name, 'type' => $type, 'position' => $position]);
    }

    return $vacancy;
}

function hiringStage(Vacancy $vacancy, StageType $type = StageType::Interview): PipelineStage
{
    return PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', $type)->firstOrFail();
}

/** Someone who applied to the vacancy, in its interview stage. */
function hiringApplicant(Vacancy $vacancy, string $name, array $candidate = []): Application
{
    $person = Candidate::factory()->create(['tenant_id' => $vacancy->tenant_id, 'name' => $name, 'email' => Illuminate\Support\Str::slug($name).'@example.com', 'mobile' => '+528100000000', ...$candidate]);

    return Application::factory()->create(['tenant_id' => $vacancy->tenant_id, 'candidate_id' => $person->id, 'vacancy_id' => $vacancy->id, 'pipeline_stage_id' => hiringStage($vacancy)->id]);
}

/** An interview of the application in its stage, on Thursday at 10:00 in the company's clock, with these interviewers. */
function hiringInterview(Application $application, array $keys): Interview
{
    $interview = Interview::factory()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'starts_at' => '2026-12-03 16:00:00', 'ends_at' => '2026-12-03 17:00:00', 'location' => 'Sala 2, CEDIS Escobedo']);

    foreach ($keys as $key) {
        InterviewInterviewer::factory()->create(['tenant_id' => $application->tenant_id, 'interview_id' => $interview->id, 'interviewer_key' => $key]);
    }

    return $interview;
}

/**
 * The team of the boss: their own vacancy (hiring manager) with Daniel in interview and his CV, a vacancy where they
 * interview, one where they are only on one interview, and one that is none of theirs.
 */
function hiringTeam(object $test): void
{
    markHiringManager($test, $test->boss);
    $test->laura = memberOf($test->a, TenantRole::Recruiter);
    $test->laura->update(['name' => 'Laura Garza', 'email' => 'laura@acme.mx']);
    $test->key = "employee:{$test->boss->id}";
    $test->mine = hiringVacancy($test->a, 'Técnico de mantenimiento eléctrico', ['hiring_manager_employee_id' => $test->boss->id]);
    $test->daniel = hiringApplicant($test->mine, 'Daniel Rocha Garza');
    $test->interview = hiringInterview($test->daniel, [$test->key, "user:{$test->laura->id}"]);
    $criterion = JobCriterion::factory()->create(['tenant_id' => $test->a->id, 'vacancy_id' => $test->mine->id, 'text' => 'Lectura de diagramas eléctricos', 'position' => 0]);
    $kit = InterviewKit::factory()->create(['tenant_id' => $test->a->id, 'pipeline_stage_id' => hiringStage($test->mine)->id]);
    $test->question = KitQuestion::factory()->create(['tenant_id' => $test->a->id, 'interview_kit_id' => $kit->id, 'job_criterion_id' => $criterion->id, 'text' => '¿Cómo localizaría una falla en el contactor?']);
    Storage::fake(config()->string('filesystems.recruitment_files'));
    $test->cv = CandidateFile::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $test->daniel->candidate_id, 'original_name' => 'CV-Daniel-Rocha.pdf', 'extracted_text' => 'TEXTO-DEL-CV-SECRETO', 'text_status' => 'ok']);
    Storage::disk(config()->string('filesystems.recruitment_files'))->put($test->cv->path, '%PDF-1.4 contenido');
    $test->interviewing = hiringVacancy($test->a, 'Electricista de turno nocturno');
    VacancyInterviewer::factory()->create(['tenant_id' => $test->a->id, 'vacancy_id' => $test->interviewing->id, 'interviewer_key' => $test->key]);
    $test->sofia = hiringApplicant($test->interviewing, 'Sofía Cantú');
    $test->once = hiringVacancy($test->a, 'Supervisor de almacén');
    // A day after Daniel's: his is the next one.
    hiringInterview(hiringApplicant($test->once, 'Raúl Peña'), [$test->key])->update(['starts_at' => '2026-12-04 16:00:00', 'ends_at' => '2026-12-04 17:00:00']);
    $test->other = hiringVacancy($test->a, 'Contador general');
    $test->stranger = hiringApplicant($test->other, 'Ana Torres');
}

section('«Contratación» in the portal', function (): void {
    it('without the flag the section is absent and every route is 404', function (): void {
        hiringTeam($this);
        resolve(DisableHiringManager::class)->handle(HiringManager::query()->sole(), $this->owner->id);
        $slug = asPerson($this->boss->id);

        $this->get(route('worker.pending', $slug))->assertInertia(fn (Assert $page) => $page->where('frame.sections', fn ($sections) => collect($sections)->where('key', 'hiring')->isEmpty()));
        $this->get(route('portal.hiring.show', $slug))->assertNotFound();
        $this->get(route('portal.hiring.vacancies.show', [$slug, $this->mine->id]))->assertNotFound();
        $this->get(route('portal.hiring.applications.show', [$slug, $this->daniel->id]))->assertNotFound();
        $this->get(route('portal.hiring.applications.cv', [$slug, $this->daniel->id]))->assertNotFound();
        $this->post(route('portal.hiring.scorecards.store', [$slug, $this->interview->id]), [])->assertNotFound();
        $this->post(route('portal.hiring.requisitions.store', $slug), [])->assertNotFound();

        // Without the mark and without a recent proof it is still a 404, never the proof step.
        enteredAs($this->boss->id, EntryVia::RequestedLink);
        $this->get(route('portal.hiring.applications.show', [$slug, $this->daniel->id]))->assertNotFound();
        $this->getJson(route('portal.hiring.applications.show', [$slug, $this->daniel->id]))->assertNotFound();
    });

    it('a company without Reclutamiento has no section and its routes are 404', function (): void {
        hiringTeam($this);
        resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));
        $slug = asPerson($this->boss->id);

        $this->get(route('worker.pending', $slug))->assertInertia(fn (Assert $page) => $page->where('frame.sections', fn ($sections) => collect($sections)->where('key', 'hiring')->isEmpty()));
        $this->get(route('portal.hiring.show', $slug))->assertNotFound();
    });

    it('with the flag the start offers «Contratación», with the scorecards that wait for the boss', function (): void {
        hiringTeam($this);

        $this->get(route('worker.pending', asPerson($this->boss->id)))->assertInertia(fn (Assert $page) => $page->where('frame.sections', fn ($sections) => collect($sections)->where('key', 'hiring')->values()->all() === [[
            'key' => 'hiring', 'label' => 'Contratación', 'description' => 'Sus plazas y sus candidatos', 'href' => route('portal.hiring.show', 'acme'), 'pending' => 2,
        ]]));
    });

    it('with the flag but no recent proof candidate pages get 403 proofRequired (JSON) or a redirect to the proof (GET)', function (): void {
        hiringTeam($this);
        enteredAs($this->boss->id, EntryVia::RequestedLink);

        $this->get(route('portal.hiring.show', 'acme'))->assertOk();
        foreach ([route('portal.hiring.vacancies.show', ['acme', $this->mine->id]), route('portal.hiring.applications.show', ['acme', $this->daniel->id]), route('portal.hiring.applications.cv', ['acme', $this->daniel->id])] as $url) {
            $this->get($url)->assertRedirect(route('worker.proof.show', 'acme'));
            $this->getJson($url)->assertForbidden()->assertJson(['proofRequired' => true]);
        }
        $this->postJson(route('portal.hiring.scorecards.store', ['acme', $this->interview->id]), [])->assertForbidden()->assertJson(['proofRequired' => true]);
        $this->postJson(route('portal.hiring.requisitions.store', 'acme'), [])->assertForbidden()->assertJson(['proofRequired' => true]);
        expect(AuditEntry::query()->where('event', 'recruitment.candidate_viewed')->count())->toBe(0);
    });

    it('sees only vacancies where they are manager or interviewer', function (): void {
        hiringTeam($this);
        $slug = asPerson($this->boss->id);

        $this->get(route('portal.hiring.show', $slug))->assertInertia(fn (Assert $page) => $page
            ->component('recruitment/portal/hiring')
            ->where('vacancies.total', 3)
            ->where('vacancies.data', fn ($rows) => collect($rows)->pluck('title')->sort()->values()->all() === ['Electricista de turno nocturno', 'Supervisor de almacén', 'Técnico de mantenimiento eléctrico'])
            ->where('nextInterview', ['applicationId' => $this->daniel->id, 'vacancyTitle' => 'Técnico de mantenimiento eléctrico', 'when' => 'jue 3 dic, 10:00', 'location' => 'Sala 2, CEDIS Escobedo']));
        $this->get(route('portal.hiring.vacancies.show', [$slug, $this->other->id]))->assertNotFound();
        $this->get(route('portal.hiring.applications.show', [$slug, $this->stranger->id]))->assertNotFound();
        $this->get(route('portal.hiring.applications.cv', [$slug, $this->stranger->id]))->assertNotFound();
        $this->get(route('portal.hiring.vacancies.show', [$slug, $this->interviewing->id]))->assertOk();
        $this->get(route('portal.hiring.vacancies.show', [$slug, $this->once->id]))->assertOk();
    });

    it('props of a vacancy include only its candidates, and no way to reach them', function (): void {
        hiringTeam($this);
        hiringApplicant($this->mine, 'Óscar Medina Ruiz');
        $slug = asPerson($this->boss->id);

        $response = $this->get(route('portal.hiring.vacancies.show', [$slug, $this->mine->id]))->assertInertia(fn (Assert $page) => $page
            ->component('recruitment/portal/vacancy')
            ->where('vacancy.title', 'Técnico de mantenimiento eléctrico')
            ->where('candidates.total', 2)
            ->where('candidates.data', fn ($rows) => collect($rows)->pluck('name')->sort()->values()->all() === ['Daniel Rocha Garza', 'Óscar Medina Ruiz']));
        $props = json_encode($response->inertiaProps(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        expect($props)->not->toContain('Sofía Cantú')->not->toContain('Ana Torres')->not->toContain('@example.com')->not->toContain('+5281');
    });

    it('the candidate page: the file, the answers, the kit and the AI reading, never the CV text nor a way to reach them', function (): void {
        hiringTeam($this);
        AiAssessment::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $this->daniel->id, 'met_count' => 1, 'criteria_count' => 1,
            'verdicts' => [['criterion_id' => JobCriterion::query()->sole()->id, 'verdict' => 'meets', 'quote' => 'CITA-DEL-CV']]]);
        $slug = asPerson($this->boss->id);

        $response = $this->get(route('portal.hiring.applications.show', [$slug, $this->daniel->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('recruitment/portal/candidate')
            ->where('candidate.name', 'Daniel Rocha Garza')
            ->where('candidate.vacancyTitle', 'Técnico de mantenimiento eléctrico')
            ->where('candidate.stage', 'Entrevista')
            ->where('candidate.cv', ['name' => 'CV-Daniel-Rocha.pdf'])
            ->where('candidate.ai', ['met' => 1, 'of' => 1, 'criteria' => [['text' => 'Lectura de diagramas eléctricos', 'verdict' => 'meets']]])
            ->where('candidate.evaluation.interviewId', $this->interview->id)
            ->where('candidate.evaluation.questions.0.text', '¿Cómo localizaría una falla en el contactor?'));
        $props = json_encode($response->inertiaProps(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        expect($props)->not->toContain('TEXTO-DEL-CV-SECRETO')->not->toContain('CITA-DEL-CV')->not->toContain('@example.com')->not->toContain('+5281')
            ->and(AuditEntry::query()->where('event', 'recruitment.candidate_viewed')->sole()->only(['subject_id', 'metadata']))
            ->toEqual(['subject_id' => $this->daniel->candidate_id, 'metadata' => ['application_id' => $this->daniel->id, 'viewer' => $this->key]]);
    });

    it('viewing a CV writes an audit entry', function (): void {
        hiringTeam($this);

        $response = $this->get(route('portal.hiring.applications.cv', [asPerson($this->boss->id), $this->daniel->id]))->assertOk();

        expect($response->streamedContent())->toBe('%PDF-1.4 contenido')
            ->and($response->headers->get('content-disposition'))->toContain('CV-Daniel-Rocha.pdf')
            ->and(AuditEntry::query()->where('event', 'recruitment.cv_downloaded')->sole()->only(['subject_id', 'metadata']))
            ->toEqual(['subject_id' => $this->cv->id, 'metadata' => ['kind' => 'cv', 'viewer' => $this->key]]);
    });

    it('cannot move stages, reject nor offer: no such route, and a made-up one is a 404', function (): void {
        hiringTeam($this);
        $slug = asPerson($this->boss->id);
        $names = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->getName())->filter(fn ($name) => is_string($name) && str_starts_with($name, 'portal.hiring.'))->sort()->values()->all();

        expect($names)->toBe([
            'portal.hiring.applications.cv', 'portal.hiring.applications.show', 'portal.hiring.requisitions.store', 'portal.hiring.requisitions.update',
            'portal.hiring.requisitions.withdraw', 'portal.hiring.scorecards.store', 'portal.hiring.show', 'portal.hiring.vacancies.show',
        ]);
        foreach (['move', 'reject', 'offer'] as $action) {
            $this->post("/me/{$slug}/hiring/applications/{$this->daniel->id}/{$action}")->assertNotFound();
        }
        expect($this->daniel->refresh()->pipeline_stage_id)->toBe(hiringStage($this->mine)->id);
    });

    it('a deactivated employee loses access', function (): void {
        hiringTeam($this);
        $slug = asPerson($this->boss->id);
        $this->get(route('portal.hiring.show', $slug))->assertOk();

        $this->boss->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);

        $this->get(route('portal.hiring.show', $slug))->assertRedirect(route('worker.home', $slug));
        $this->get(route('portal.hiring.applications.show', [$slug, $this->daniel->id]))->assertRedirect(route('worker.home', $slug));
        expect(resolve(App\Modules\Recruitment\Support\VacancyTeam::class)->hiringManagers())->toBe([]);
    });

    it('the current manager of an employee who applies does not see the internal application', function (): void {
        hiringTeam($this);
        $worker = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Pedro Salinas']);
        $internal = hiringApplicant($this->other, 'Pedro Salinas', ['employee_id' => $worker->id]);
        $slug = asPerson($this->boss->id);

        $this->get(route('portal.hiring.applications.show', [$slug, $internal->id]))->assertNotFound();
        $this->get(route('portal.hiring.show', $slug))->assertInertia(fn (Assert $page) => $page->where('vacancies.total', 3));
        Notification::assertNothingSent();

        // Unless they interview for that same vacancy.
        VacancyInterviewer::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->other->id, 'interviewer_key' => $this->key]);
        $this->get(route('portal.hiring.applications.show', [$slug, $internal->id]))->assertOk();
    });
});

section('the scorecard from the portal', function (): void {
    it('the boss sends their scorecard once, and only then reads the others, never their notes', function (): void {
        hiringTeam($this);
        Scorecard::factory()->create(['tenant_id' => $this->a->id, 'interview_id' => $this->interview->id, 'interviewer_key' => "user:{$this->laura->id}", 'scores' => [$this->question->id => 4], 'recommendation' => Recommendation::StrongYes, 'notes' => 'NOTA-DE-LAURA']);
        $slug = asPerson($this->boss->id);
        $page = route('portal.hiring.applications.show', [$slug, $this->daniel->id]);

        $before = $this->get($page)->assertInertia(fn (Assert $p) => $p->where('candidate.scorecards', []));
        expect(json_encode($before->inertiaProps(), JSON_THROW_ON_ERROR))->not->toContain('NOTA-DE-LAURA');

        $this->from($page)->post(route('portal.hiring.scorecards.store', [$slug, $this->interview->id]), ['scores' => [$this->question->id => 3]])->assertSessionHasErrors('recommendation');
        $this->from($page)->post(route('portal.hiring.scorecards.store', [$slug, $this->interview->id]), ['scores' => [], 'recommendation' => 'yes'])
            ->assertSessionHasErrors(["scores.{$this->question->id}" => 'Falta calificar esta pregunta.']);
        $this->from($page)->post(route('portal.hiring.scorecards.store', [$slug, $this->interview->id]), ['scores' => [$this->question->id => 3], 'recommendation' => 'yes', 'notes' => 'Explica con orden.'])
            ->assertSessionHasNoErrors()->assertRedirect($page);
        workIn($this->a);

        expect(Scorecard::query()->where('interviewer_key', $this->key)->sole()->only(['scores', 'notes']))->toBe(['scores' => [$this->question->id => 3], 'notes' => 'Explica con orden.']);
        $after = $this->get($page)->assertInertia(fn (Assert $p) => $p
            ->where('candidate.evaluation', null)
            ->has('candidate.scorecards', 2)
            ->where('candidate.scorecards', fn ($cards) => collect($cards)->pluck('notes')->sort()->values()->all() === [null, 'Explica con orden.']));
        expect(json_encode($after->inertiaProps(), JSON_THROW_ON_ERROR))->not->toContain('NOTA-DE-LAURA');
        $this->from($page)->post(route('portal.hiring.scorecards.store', [$slug, $this->interview->id]), ['scores' => [$this->question->id => 1], 'recommendation' => 'no'])->assertSessionHasErrors('recommendation');
    });

    it('a cancelled interview takes no scorecard from the portal: 404', function (): void {
        hiringTeam($this);
        $slug = asPerson($this->boss->id);
        $this->interview->update(['cancelled_at' => now()]);

        $this->post(route('portal.hiring.scorecards.store', [$slug, $this->interview->id]), ['scores' => [$this->question->id => 3], 'recommendation' => 'yes'])->assertNotFound();

        workIn($this->a);
        expect(Scorecard::query()->count())->toBe(0);
    });

    it('only someone on the interview scores it', function (): void {
        hiringTeam($this);
        $sofias = hiringInterview($this->sofia, ["user:{$this->laura->id}"]);

        $this->post(route('portal.hiring.scorecards.store', [asPerson($this->boss->id), $sofias->id]), ['recommendation' => 'yes'])->assertNotFound();
        expect(Scorecard::query()->count())->toBe(0);
    });

    it('a blocked candidate is scored no more', function (): void {
        hiringTeam($this);
        Candidate::query()->whereKey($this->daniel->candidate_id)->update(['blocked_at' => now()]);

        $this->post(route('portal.hiring.scorecards.store', [asPerson($this->boss->id), $this->interview->id]), ['scores' => [$this->question->id => 3], 'recommendation' => 'yes'])->assertNotFound();
        expect(Scorecard::query()->count())->toBe(0);
    });

    it('a boss of another company reaches nothing of this one, by its ids nor by its slug', function (): void {
        hiringTeam($this);
        $b = Tenant::factory()->create(['slug' => 'otra']);
        $theirs = Employee::factory()->create(['tenant_id' => $b->id]);
        workIn($b);
        HiringManager::factory()->create(['tenant_id' => $b->id, 'employee_id' => $theirs->id]);
        $slug = asPerson($theirs->id);

        $this->get(route('portal.hiring.show', $slug))->assertOk()->assertInertia(fn (Assert $page) => $page->where('vacancies.total', 0)->where('nextInterview', null));
        $this->get(route('portal.hiring.vacancies.show', [$slug, $this->mine->id]))->assertNotFound();
        $this->get(route('portal.hiring.applications.show', [$slug, $this->daniel->id]))->assertNotFound();
        $this->get(route('portal.hiring.applications.cv', [$slug, $this->daniel->id]))->assertNotFound();
        $this->post(route('portal.hiring.scorecards.store', [$slug, $this->interview->id]), [])->assertNotFound();
        $this->get(route('portal.hiring.show', 'acme'))->assertRedirect(route('worker.home', 'acme'));
    });
});

section('the requisitions of the boss', function (): void {
    it('requesting a requisition notifies HR members with approve-requisitions', function (): void {
        hiringTeam($this);
        $slug = asPerson($this->boss->id);

        $this->post(route('portal.hiring.requisitions.store', $slug), ['job_title' => '', 'openings_count' => 0, 'reason' => 'other', 'justification' => ''])
            ->assertSessionHasErrors(['job_title', 'openings_count', 'reason', 'justification']);
        $this->post(route('portal.hiring.requisitions.store', $slug), ['job_title' => 'Electricista de turno nocturno', 'openings_count' => 1, 'reason' => 'new', 'justification' => 'El turno nocturno no tiene electricista.'])
            ->assertSessionHasNoErrors()->assertRedirect(route('portal.hiring.show', $slug));
        workIn($this->a);

        expect(Requisition::query()->sole()->only(['requested_by_employee_id', 'job_title', 'work_center_id', 'area', 'openings_count', 'reason', 'status', 'salary_min_cents']))->toBe([
            'requested_by_employee_id' => $this->boss->id, 'job_title' => 'Electricista de turno nocturno', 'work_center_id' => $this->center->id, 'area' => 'Mantenimiento',
            'openings_count' => 1, 'reason' => 'new', 'status' => RequisitionStatus::Pending, 'salary_min_cents' => null,
        ]);
        Notification::assertSentOnDemand(RequisitionRequested::class, fn (RequisitionRequested $mail, array $channels, AnonymousNotifiable $to): bool => in_array($to->routes['mail'], [$this->owner->email, $this->laura->email], true));
        $this->get(route('portal.hiring.show', $slug))->assertInertia(fn (Assert $page) => $page
            ->where('requisitions.total', 1)->where('requisitions.data.0.title', 'Electricista de turno nocturno')->where('requisitions.data.0.status', 'pending'));
    });

    it('RH asks for a change, the boss edits and sends it again, and RH approves it (R16)', function (): void {
        hiringTeam($this);
        $slug = asPerson($this->boss->id);
        $this->post(route('portal.hiring.requisitions.store', $slug), ['job_title' => 'Electricista', 'openings_count' => 1, 'reason' => 'new', 'justification' => 'Falta en la noche.'])->assertSessionHasNoErrors();
        workIn($this->a);
        $requisition = Requisition::query()->sole();
        $this->actingAs($this->owner)->post(route('tenant.recruitment.requisitions.changes', [$this->a, $requisition->id]), ['note' => '¿Es para el turno nocturno?'])->assertSessionHasNoErrors();
        Notification::assertSentOnDemand(RequisitionDecided::class, fn (RequisitionDecided $mail, array $channels, AnonymousNotifiable $to): bool => $mail->toMail($to)->actionUrl === route('portal.hiring.show', 'acme'));

        $this->get(route('portal.hiring.show', $slug))->assertInertia(fn (Assert $page) => $page
            ->where('requisitions.data.0.status', 'changes_requested')->where('requisitions.data.0.note', '¿Es para el turno nocturno?')
            ->where('requisitions.data.0.form', ['jobTitle' => 'Electricista', 'openingsCount' => 1, 'reason' => 'new', 'justification' => 'Falta en la noche.']));
        $this->put(route('portal.hiring.requisitions.update', [$slug, $requisition->id]), ['job_title' => 'Electricista de turno nocturno', 'openings_count' => 2, 'reason' => 'new', 'justification' => 'Falta en el turno nocturno.'])
            ->assertSessionHasNoErrors()->assertRedirect(route('portal.hiring.show', $slug));
        workIn($this->a);

        expect($requisition->refresh()->only(['status', 'change_note', 'job_title', 'openings_count']))->toBe(['status' => RequisitionStatus::Pending, 'change_note' => null, 'job_title' => 'Electricista de turno nocturno', 'openings_count' => 2]);
        $this->put(route('portal.hiring.requisitions.update', [$slug, $requisition->id]), ['job_title' => 'Otra', 'openings_count' => 1, 'reason' => 'new', 'justification' => 'Otra vez.'])->assertSessionHasErrors('requisition');
        $this->actingAs($this->owner)->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve', 'salary_min' => '12000', 'salary_max' => '15000', 'salary_unit' => 'MONTH'])->assertSessionHasNoErrors();
        workIn($this->a);
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved)
            ->and(Vacancy::query()->where('requisition_id', $requisition->id)->sole()->hiring_manager_employee_id)->toBe($this->boss->id);
    });

    it('the boss takes back a requisition that waits, only their own', function (): void {
        hiringTeam($this);
        $mine = Requisition::factory()->create(['tenant_id' => $this->a->id, 'requested_by_employee_id' => $this->boss->id]);
        $theirs = Requisition::factory()->create(['tenant_id' => $this->a->id]);
        $slug = asPerson($this->boss->id);

        $this->post(route('portal.hiring.requisitions.withdraw', [$slug, $theirs->id]))->assertNotFound();
        $this->put(route('portal.hiring.requisitions.update', [$slug, $theirs->id]), [])->assertNotFound();
        $this->post(route('portal.hiring.requisitions.withdraw', [$slug, $mine->id]))->assertRedirect(route('portal.hiring.show', $slug));
        workIn($this->a);

        expect($mine->refresh()->status)->toBe(RequisitionStatus::Withdrawn)->and($theirs->refresh()->status)->toBe(RequisitionStatus::Pending);
    });
});
