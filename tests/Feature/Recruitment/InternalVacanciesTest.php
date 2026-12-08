<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\ApplyInternally;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\SystemSource;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\ApplicationReceived;
use App\Modules\Recruitment\Jobs\SendCandidateLink;
use App\Modules\Recruitment\Jobs\SendInterviewInvitation;
use App\Modules\Recruitment\Jobs\SendPrivacyNotice;
use App\Modules\Recruitment\Jobs\SendRejection;
use App\Modules\Recruitment\Jobs\SendStageChanged;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Interview;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyInterviewer;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Enums\EntryVia;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Recruitment\Support\InternalVacancies::class, App\Modules\Recruitment\Support\InternalVacanciesWorkerSection::class, SendCandidateLink::class, SendInterviewInvitation::class);

// «Vacantes internas» (design §5.1, NMX req. 8): a person of the company sees, in their portal, the open vacancies for the
// company's own people and applies with one click; the system already knows who they are. Their current manager neither
// sees it nor hears of it, unless that manager hires or interviews for that same vacancy.

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-27 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->center = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'CEDIS Escobedo']);
    $this->manager = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Jesús Treviño Garza', 'email' => 'jesus@acme.mx']);
    $this->pedro = Employee::factory()->reportingTo($this->manager)->create([
        'name' => 'Pedro Salinas Ortiz', 'email' => 'pedro.salinas@acme.mx', 'mobile' => '+528111111111', 'work_center_id' => $this->center->id,
        'area_id' => Area::factory()->create(['tenant_id' => $this->a->id])->id,
    ]);
});

/** Collects what is logged from now on, as [message, context]. */
function internalLogs(): ArrayObject
{
    $lines = new ArrayObject;
    Log::listen(function (MessageLogged $logged) use ($lines): void {
        $lines[] = [$logged->message, $logged->context];
    });

    return $lines;
}

/** An open vacancy of the company with the six stages of the «Estándar» pipeline. */
function internalVacancy(Tenant $tenant, string $title, array $attributes = []): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => $title, 'audience' => 'internal', ...$attributes]);

    foreach ([['Postulados', StageType::Applied], ['Filtro', StageType::Screening], ['Entrevista', StageType::Interview], ['Evaluación', StageType::Assessment], ['Oferta', StageType::Offer], ['Contratados', StageType::Hired]] as $position => [$name, $type]) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => $name, 'type' => $type, 'position' => $position]);
    }

    return $vacancy;
}

section('a person of the company without an email', function (): void {
    it('can be a candidate, and no email step fails nor tries to reach them', function (): void {
        $worker = Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => null]);
        $vacancy = internalVacancy($this->a, 'Supervisor de turno');
        $candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => null, 'employee_id' => $worker->id]);
        $application = Application::factory()->create([
            'tenant_id' => $this->a->id, 'candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id, 'employee_id' => $worker->id,
            'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Applied)->value('id'),
        ]);
        $interview = Interview::factory()->create(['tenant_id' => $this->a->id, 'application_id' => $application->id]);

        ApplicationReceived::dispatchSync($this->a->id, $application->id);
        SendStageChanged::dispatchSync($this->a->id, $application->id);
        SendPrivacyNotice::dispatchSync($this->a->id, $application->id);
        SendCandidateLink::dispatchSync($this->a->id, $candidate->id);
        SendInterviewInvitation::dispatchSync($this->a->id, $interview->id, SendInterviewInvitation::CANDIDATE, $this->owner->id);
        $application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
        SendRejection::dispatchSync($this->a->id, $application->id, now()->toIso8601String());

        Notification::assertNothingSent();
    });

    it('is no candidate without an email unless they work in the company', function (): void {
        expect(fn () => Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => null]))->toThrow(QueryException::class);
    });
});

section('the list in the portal', function (): void {
    it('lists internal and both, never external-only', function (): void {
        $internal = internalVacancy($this->a, 'Supervisor de turno nocturno', ['work_center_id' => $this->center->id, 'work_mode' => 'onsite', 'salary_min_cents' => 2400000, 'salary_max_cents' => 2800000, 'salary_unit' => 'MONTH', 'description' => 'Coordina al turno de noche.', 'published_at' => now()->subDay()]);
        $both = internalVacancy($this->a, 'Analista de nómina', ['audience' => 'both', 'published_at' => now()->subDays(2)]);
        internalVacancy($this->a, 'Contador externo', ['audience' => 'external']);
        internalVacancy($this->a, 'Borrador interno', ['status' => 'draft']);
        internalVacancy($this->a, 'Pausada interna', ['status' => 'paused']);
        internalVacancy(Tenant::factory()->create(), 'De otra empresa');

        $this->get(route('portal.internal-jobs.index', asPerson($this->pedro->id)))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('recruitment/portal/internal-vacancies')
            ->where('company', 'Aceros del Norte')
            ->where('vacancies.total', 2)
            ->where('vacancies.data.0', [
                'id' => $internal->id, 'title' => 'Supervisor de turno nocturno', 'kind' => 'Solo interna', 'open' => true,
                'where' => 'CEDIS Escobedo · Presencial', 'pay' => "\$24,000.00\u{A0}MXN a \$28,000.00\u{A0}MXN al mes", 'description' => 'Coordina al turno de noche.', 'ai' => false, 'applied' => null,
            ])
            ->where('vacancies.data.1.id', $both->id)
            ->where('vacancies.data.1.kind', 'Pública e interna')
            ->has('privacyNotice'));
    });

    it('tells the person how their application ended, whatever the way', function (Disposition $disposition, string $note): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');
        resolve(ApplyInternally::class)->handle($vacancy, $this->pedro->id)->update(['disposition' => $disposition, 'disposed_at' => now()]);

        $this->get(route('portal.internal-jobs.mine', asPerson($this->pedro->id)))->assertInertia(fn (Assert $page) => $page
            ->where('vacancies.data.0.applied', ['on' => '2026-11-27', 'note' => $note]));
    })->with([
        'withdrawn' => [Disposition::Withdrawn, 'Se retiró de este proceso.'],
        'hired' => [Disposition::Hired, 'Lo eligieron para este puesto.'],
        'closed' => [Disposition::Closed, 'La vacante se cerró y el proceso terminó.'],
    ]);

    it('shows the person their own applications and how each stands, also once the vacancy stopped taking them, behind a recent proof', function (): void {
        $open = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $closed = internalVacancy($this->a, 'Jefe de almacén', ['status' => 'closed', 'closed_at' => now()]);
        resolve(ApplyInternally::class)->handle($open, $this->pedro->id);
        $closed->update(['status' => 'open']);
        $rejected = resolve(ApplyInternally::class)->handle($closed, $this->pedro->id);
        $closed->update(['status' => 'closed']);
        $rejected->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
        // Someone else's application never shows.
        $ana = Employee::factory()->create(['tenant_id' => $this->a->id]);
        resolve(ApplyInternally::class)->handle(internalVacancy($this->a, 'Electricista'), $ana->id);

        $this->get(route('portal.internal-jobs.mine', asPerson($this->pedro->id)))->assertInertia(fn (Assert $page) => $page
            ->where('vacancies.total', 3)
            ->where('vacancies.data.0.title', 'Supervisor de turno nocturno')
            ->where('vacancies.data.0.applied', ['on' => '2026-11-27', 'note' => 'Recursos Humanos le avisará cuando avance.'])
            ->where('vacancies.data.1.title', 'Electricista')
            ->where('vacancies.data.1.applied', null)
            ->where('vacancies.data.2.title', 'Jefe de almacén')
            ->where('vacancies.data.2.open', false)
            ->where('vacancies.data.2.kind', 'Ya no recibe postulaciones')
            ->where('vacancies.data.2.applied', ['on' => '2026-11-27', 'note' => 'Esta vez el proceso no siguió con usted.']));
    });

    it('without a recent proof the list shows the open vacancies only, never how their applications stand', function (): void {
        $open = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $closed = internalVacancy($this->a, 'Jefe de almacén');
        resolve(ApplyInternally::class)->handle($open, $this->pedro->id);
        resolve(ApplyInternally::class)->handle($closed, $this->pedro->id)->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
        $closed->update(['status' => 'closed']);
        enteredAs($this->pedro->id, EntryVia::RequestedLink);

        $page = $this->get(route('portal.internal-jobs.index', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mine', false)
            ->where('vacancies.total', 1)
            ->where('vacancies.data.0.title', 'Supervisor de turno nocturno')
            ->where('vacancies.data.0.applied', null));
        expect($page->getContent())->not->toContain('Esta vez el proceso no siguió con usted')->not->toContain('Jefe de almacén');
        $this->get(route('portal.internal-jobs.mine', 'acme'))->assertRedirect(route('worker.proof.show', 'acme'));
    });

    it('the section shows in the start only while an internal vacancy is open, and never without Reclutamiento', function (): void {
        $slug = asPerson($this->pedro->id);
        $sections = fn () => collect($this->get(route('worker.pending', $slug))->assertOk()->inertiaProps('frame.sections'))->pluck('key')->all();

        internalVacancy($this->a, 'Contador externo', ['audience' => 'external']);
        expect($sections())->not->toContain('internal-jobs');

        internalVacancy($this->a, 'Supervisor de turno nocturno', ['audience' => 'both']);
        expect($sections())->toContain('internal-jobs');

        resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));
        $slug = asPerson($this->pedro->id);
        expect($sections())->not->toContain('internal-jobs');
        $this->get(route('portal.internal-jobs.index', $slug))->assertNotFound();
    });
});

section('applying with one click', function (): void {
    it('one click creates one application linked to the employee', function (): void {
        Queue::fake();
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno', ['ai_enabled' => true]);
        RecruitmentSetting::query()->firstOrFail()->update(['ai_enabled' => true]);
        $slug = asPerson($this->pedro->id);
        $logs = internalLogs();

        $this->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertRedirect(route('portal.internal-jobs.mine', $slug));

        $candidate = Candidate::query()->sole();
        $application = Application::query()->sole();
        $internal = Source::system(SystemSource::InternalCandidate)->id;
        expect($candidate->only(['name', 'email', 'mobile', 'employee_id']))->toBe(['name' => 'Pedro Salinas Ortiz', 'email' => 'pedro.salinas@acme.mx', 'mobile' => '+528111111111', 'employee_id' => $this->pedro->id])
            ->and($application->only(['vacancy_id', 'employee_id', 'source_id', 'disposition']))->toBe(['vacancy_id' => $vacancy->id, 'employee_id' => $this->pedro->id, 'source_id' => $internal, 'disposition' => Disposition::Active])
            ->and($application->pipeline_stage_id)->toBe(PipelineStage::query()->where('vacancy_id', $vacancy->id)->where('type', StageType::Applied)->value('id'))
            ->and(StageTransition::query()->sole()->only(['application_id', 'event', 'to_type', 'to_stage_id', 'source_id', 'actor_key']))->toBe([
                'application_id' => $application->id, 'event' => TransitionEvent::Applied, 'to_type' => StageType::Applied, 'to_stage_id' => $application->pipeline_stage_id,
                'source_id' => $internal, 'actor_key' => "employee:{$this->pedro->id}",
            ])
            ->and(CandidateConsent::query()->orderBy('purpose')->get()->map(fn (CandidateConsent $consent): array => [$consent->purpose, $consent->notice_version, $consent->revoked_at])->all())
            ->toBe([[ConsentPurpose::AiAssessmentNotice, 1, null], [ConsentPurpose::Process, 1, null]])
            ->and($candidate->aiAllowed())->toBeTrue()
            ->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.internal_application_received')))
            ->toBe([['recruitment.internal_application_received', ['application_id' => $application->id, 'vacancy_id' => $vacancy->id, 'repeated' => false]]]);
        Queue::assertPushed(ApplicationReceived::class, fn (ApplicationReceived $job): bool => $job->applicationId === $application->id);

        $this->get(route('portal.internal-jobs.mine', $slug))->assertInertia(fn (Assert $page) => $page->where('vacancies.data.0.applied.on', '2026-11-27'));
    });

    it('the employee gets the confirmation in usted with their personal link, and nobody else hears of it', function (): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');

        $this->post(route('portal.internal-jobs.apply', [asPerson($this->pedro->id), $vacancy->id]))->assertRedirect();

        Notification::assertSentOnDemandTimes(App\Modules\Recruitment\Notifications\ApplicationReceived::class, 1);
        Notification::assertSentOnDemand(App\Modules\Recruitment\Notifications\ApplicationReceived::class, fn ($notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'pedro.salinas@acme.mx');
        Notification::assertCount(1);
    });

    it('applying twice is idempotent', function (): void {
        Queue::fake();
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $slug = asPerson($this->pedro->id);

        $this->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertRedirect();
        $this->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertRedirect();

        expect(Candidate::query()->count())->toBe(1)
            ->and(Application::query()->count())->toBe(1)
            ->and(StageTransition::query()->count())->toBe(1)
            ->and(CandidateConsent::query()->count())->toBe(1);
        Queue::assertPushed(ApplicationReceived::class, 1);
    });

    it('an employee without email can still apply', function (): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno', ['ai_enabled' => true]);
        RecruitmentSetting::query()->firstOrFail()->update(['ai_enabled' => true]);
        $this->pedro->update(['email' => null]);
        $slug = asPerson($this->pedro->id);

        $this->get(route('portal.internal-jobs.index', $slug))->assertInertia(fn (Assert $page) => $page->where('vacancies.data.0.ai', false));
        $this->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertRedirect();

        $candidate = Candidate::query()->sole();
        // Without an email there is no personal link to oppose the AI from, so no AI reads them.
        expect($candidate->email)->toBeNull()
            ->and($candidate->employee_id)->toBe($this->pedro->id)
            ->and(Application::query()->sole()->employee_id)->toBe($this->pedro->id)
            ->and(CandidateConsent::query()->pluck('purpose')->all())->toBe([ConsentPurpose::Process])
            ->and($candidate->aiAllowed())->toBeFalse();
        Notification::assertNothingSent();
    });

    it('gives the notice of the AI only to whom the page showed it: with an email in the roster', function (): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno', ['ai_enabled' => true]);
        RecruitmentSetting::query()->firstOrFail()->update(['ai_enabled' => true]);
        Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'viejo@acme.mx', 'employee_id' => $this->pedro->id]);
        $this->pedro->update(['email' => null]);

        resolve(ApplyInternally::class)->handle($vacancy, $this->pedro->id);

        expect(CandidateConsent::query()->pluck('purpose')->all())->toBe([ConsentPurpose::Process]);
    });

    it('never promises an email the person would not get: their candidate has none though the roster does', function (): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno', ['ai_enabled' => true]);
        RecruitmentSetting::query()->firstOrFail()->update(['ai_enabled' => true]);
        Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => null, 'employee_id' => $this->pedro->id]);
        $slug = asPerson($this->pedro->id);

        $this->get(route('portal.internal-jobs.index', $slug))->assertInertia(fn (Assert $page) => $page->where('vacancies.data.0.ai', false));
        $this->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertRedirect();

        expect(CandidateConsent::query()->pluck('purpose')->all())->toBe([ConsentPurpose::Process]);
        Notification::assertNothingSent();
    });

    it('never lists a vacancy only for people from outside, even one the person applied to', function (): void {
        $external = internalVacancy($this->a, 'Contador externo', ['audience' => 'external']);
        $candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->pedro->id]);
        Application::factory()->create([
            'tenant_id' => $this->a->id, 'candidate_id' => $candidate->id, 'vacancy_id' => $external->id, 'employee_id' => $this->pedro->id,
            'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $external->id)->where('type', StageType::Applied)->value('id'),
        ]);

        $this->get(route('portal.internal-jobs.mine', asPerson($this->pedro->id)))->assertInertia(fn (Assert $page) => $page->where('vacancies.total', 0));
    });

    it('reuses the candidate of the employee, and links one with their email without changing their name or phone', function (): void {
        $first = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $known = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Pedro S.', 'email' => 'pedro.salinas@acme.mx', 'mobile' => '+528199999999']);

        resolve(ApplyInternally::class)->handle($first, $this->pedro->id);
        resolve(ApplyInternally::class)->handle(internalVacancy($this->a, 'Electricista'), $this->pedro->id);

        expect(Candidate::query()->sole()->only(['id', 'name', 'mobile', 'employee_id']))->toBe(['id' => $known->id, 'name' => 'Pedro S.', 'mobile' => '+528199999999', 'employee_id' => $this->pedro->id])
            ->and(Application::query()->where('candidate_id', $known->id)->count())->toBe(2);
    });

    it('a candidate already linked to the employee is reused even after their email changed', function (): void {
        $known = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'viejo@acme.mx', 'employee_id' => $this->pedro->id]);

        resolve(ApplyInternally::class)->handle(internalVacancy($this->a, 'Supervisor de turno nocturno'), $this->pedro->id);

        expect(Candidate::query()->sole()->only(['id', 'email']))->toBe(['id' => $known->id, 'email' => 'viejo@acme.mx']);
    });

    it('never joins the application to the candidate of another employee who has the same email', function (): void {
        $ana = Employee::factory()->create(['tenant_id' => $this->a->id]);
        Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'pedro.salinas@acme.mx', 'employee_id' => $ana->id]);

        expect(fn () => resolve(ApplyInternally::class)->handle(internalVacancy($this->a, 'Supervisor de turno nocturno'), $this->pedro->id))->toThrow(ValidationException::class)
            ->and(Application::query()->count())->toBe(0);
    });

    it('takes only an open vacancy for the company\'s people, and only a recent proof', function (): void {
        $slug = asPerson($this->pedro->id);
        foreach ([internalVacancy($this->a, 'Externa', ['audience' => 'external']), internalVacancy(Tenant::factory()->create(), 'De otra empresa')] as $vacancy) {
            $this->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertNotFound();
        }
        workIn($this->a);

        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');
        enteredAs($this->pedro->id, EntryVia::RequestedLink);
        $this->postJson(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertForbidden()->assertJson(['proofRequired' => true]);
        $this->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertRedirect()->assertInertiaFlash('proofRequired');
        // The list itself shows no one else: it opens without the proof.
        $this->get(route('portal.internal-jobs.index', $slug))->assertOk();
        workIn($this->a);
        expect(Application::query()->count())->toBe(0);
        $this->post(route('portal.internal-jobs.apply', ['otra', $vacancy->id]))->assertNotFound();
    });

    it('says why, in usted, when the vacancy stopped taking applications a moment ago', function (): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $slug = asPerson($this->pedro->id);
        $vacancy->update(['status' => 'paused']);

        $this->from(route('portal.internal-jobs.index', $slug))->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))
            ->assertRedirect(route('portal.internal-jobs.index', $slug))
            ->assertSessionHasErrors(['vacancy' => 'Esta vacante ya no recibe postulaciones.']);
        workIn($this->a);
        expect(Application::query()->count())->toBe(0);
    });

    it('says why, in usted, when their email is with the candidate of someone else', function (): void {
        $ana = Employee::factory()->create(['tenant_id' => $this->a->id]);
        Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'pedro.salinas@acme.mx', 'employee_id' => $ana->id]);
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $slug = asPerson($this->pedro->id);

        $this->from(route('portal.internal-jobs.index', $slug))->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))
            ->assertRedirect(route('portal.internal-jobs.index', $slug))
            ->assertSessionHasErrors(['vacancy' => 'No pudimos registrar su postulación. Pida ayuda a Recursos Humanos.']);
    });

    it('a person who left the company cannot apply: their session ends, and the action says why', function (): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $slug = asPerson($this->pedro->id);
        $this->pedro->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);

        $this->post(route('portal.internal-jobs.apply', [$slug, $vacancy->id]))->assertRedirect(route('worker.home', $slug));
        workIn($this->a);
        expect(fn () => resolve(ApplyInternally::class)->handle($vacancy, $this->pedro->id))
            ->toThrow(fn (ValidationException $e) => expect($e->errors())->toBe(['vacancy' => ['Solo la gente de la empresa se postula aquí.']]))
            ->and(Application::query()->count())->toBe(0);
    });
});

section('who sees the internal application', function (): void {
    it('HR sees the application flagged internal', function (): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $application = resolve(ApplyInternally::class)->handle($vacancy, $this->pedro->id);

        $this->get(route('tenant.recruitment.vacancies.show', [$this->a, $vacancy->id]))->assertInertia(fn (Assert $page) => $page
            ->where('lanes.0.cards.0.name', 'Pedro Salinas Ortiz')
            ->where('lanes.0.cards.0.source', 'Candidato interno'));
        $this->get(route('tenant.recruitment.candidates.show', [$this->a, $application->candidate_id]))->assertInertia(fn (Assert $page) => $page
            ->where('candidate.internal', true)
            ->where('focus.source', 'Candidato interno'));
    });

    it('the employee\'s current manager does not see the internal application', function (): void {
        // The manager hires for another vacancy of the company: «Contratación» is theirs, this application is not.
        HiringManager::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->manager->id]);
        internalVacancy($this->a, 'Electricista', ['hiring_manager_employee_id' => $this->manager->id]);
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno');
        $application = resolve(ApplyInternally::class)->handle($vacancy, $this->pedro->id);
        $slug = asPerson($this->manager->id);

        $team = $this->get(route('portal.team.show', $slug))->assertOk();
        expect($team->getContent())->not->toContain('Supervisor de turno nocturno')->not->toContain($application->id);
        $home = $this->get(route('portal.hiring.show', $slug))->assertOk()->assertInertia(fn (Assert $page) => $page->where('vacancies.total', 1)->where('vacancies.data.0.title', 'Electricista'));
        expect($home->getContent())->not->toContain('Supervisor de turno nocturno');
        $this->get(route('portal.hiring.vacancies.show', [$slug, $vacancy->id]))->assertNotFound();
        $this->get(route('portal.hiring.applications.show', [$slug, $application->id]))->assertNotFound();
        $this->get(route('portal.hiring.applications.cv', [$slug, $application->id]))->assertNotFound();
    });

    it('no notification reaches the current manager', function (): void {
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno', ['hiring_manager_employee_id' => Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'otra@acme.mx'])->id]);

        $this->post(route('portal.internal-jobs.apply', [asPerson($this->pedro->id), $vacancy->id]))->assertRedirect();

        // One email in all, and it is Pedro's.
        Notification::assertCount(1);
        Notification::assertSentOnDemand(App\Modules\Recruitment\Notifications\ApplicationReceived::class, fn ($notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'pedro.salinas@acme.mx');
        Notification::assertNotSentTo($this->manager, App\Modules\Recruitment\Notifications\ApplicationReceived::class);
    });

    it('as hiring manager or interviewer of that same vacancy the current manager does see it', function (): void {
        HiringManager::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->manager->id]);
        $vacancy = internalVacancy($this->a, 'Supervisor de turno nocturno', ['hiring_manager_employee_id' => $this->manager->id]);
        $application = resolve(ApplyInternally::class)->handle($vacancy, $this->pedro->id);
        $slug = asPerson($this->manager->id);

        $this->get(route('portal.hiring.applications.show', [$slug, $application->id]))->assertOk();

        $other = internalVacancy($this->a, 'Electricista');
        $second = resolve(ApplyInternally::class)->handle($other, $this->pedro->id);
        $this->get(route('portal.hiring.applications.show', [$slug, $second->id]))->assertNotFound();
        VacancyInterviewer::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $other->id, 'interviewer_key' => "employee:{$this->manager->id}"]);
        $this->get(route('portal.hiring.applications.show', [$slug, $second->id]))->assertOk();
    });
});

section('one candidate per person of the company', function (): void {
    it('the database keeps one candidate per employee', function (): void {
        Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => null, 'employee_id' => $this->pedro->id]);

        expect(fn () => Candidate::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->pedro->id]))->toThrow(QueryException::class);
    });

    it('linking a candidate by email links their earlier applications to the employee, as marking them internal does', function (): void {
        $known = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'pedro.salinas@acme.mx']);
        $earlier = internalVacancy($this->a, 'Analista de nómina', ['audience' => 'both']);
        $public = Application::factory()->create([
            'tenant_id' => $this->a->id, 'candidate_id' => $known->id, 'vacancy_id' => $earlier->id,
            'pipeline_stage_id' => PipelineStage::query()->where('vacancy_id', $earlier->id)->where('type', StageType::Applied)->value('id'),
        ]);

        resolve(ApplyInternally::class)->handle(internalVacancy($this->a, 'Supervisor de turno nocturno'), $this->pedro->id);

        expect($public->refresh()->employee_id)->toBe($this->pedro->id)
            ->and(Application::query()->where('candidate_id', $known->id)->pluck('employee_id')->unique()->all())->toBe([$this->pedro->id]);
    });

    it('RH adding by hand an employee who already applied from the portal reuses their candidate', function (): void {
        $this->pedro->update(['email' => null]);
        resolve(ApplyInternally::class)->handle(internalVacancy($this->a, 'Supervisor de turno nocturno'), $this->pedro->id);
        $other = internalVacancy($this->a, 'Electricista');

        resolve(App\Modules\Recruitment\Actions\AddCandidateManually::class)->handle($other, new App\Modules\Recruitment\Data\ManualApplicantData('Pedro Salinas', 'pedro.personal@example.com', null, null, $this->pedro->id, null), $this->owner->id);

        expect(Candidate::query()->count())->toBe(1)
            ->and(Application::query()->where('vacancy_id', $other->id)->sole()->candidate_id)->toBe(Candidate::query()->sole()->id);
    });

    it('RH cannot mark a candidate as an employee who already is another candidate: it names that one, to see or join them (R23)', function (): void {
        $theirs = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Pedro Salinas Ortiz', 'email' => null, 'employee_id' => $this->pedro->id]);
        $stranger = Candidate::factory()->create(['tenant_id' => $this->a->id]);

        $this->post(route('tenant.recruitment.candidates.internal', [$this->a, $stranger->id]), ['employee_id' => $this->pedro->id])->assertSessionHasErrors([
            'employee_id' => 'Esa persona ya tiene su candidatura.',
            'existing_candidate' => $theirs->id,
            'existing_candidate_name' => 'Pedro Salinas Ortiz',
        ]);
        workIn($this->a);
        expect($stranger->refresh()->employee_id)->toBeNull();
    });
});
