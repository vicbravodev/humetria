<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\HireApplicant;
use App\Modules\Recruitment\Contracts\HiredFiles;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Events\CandidateHired;
use App\Modules\Recruitment\Jobs\NotifyJobIndex;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Support\Metrics;
use App\Modules\Recruitment\Support\MetricsFilter;
use App\Modules\Recruitment\Support\PipelineBoard;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\WorkerInvitations;
use App\Modules\WorkerAccess\Data\InvitationOutcome;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(HireApplicant::class, App\Modules\Recruitment\Support\HireResult::class);

// Hiring (design §6.2, §6.9): with an accepted offer, «Contratar» brings the candidate into the company without capturing
// their data again (Organization's Hires), or moves them if they already work here (Moves). The application ends hired, an
// opening is filled, and the last one closes the vacancy.

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    Storage::fake(config()->string('filesystems.recruitment_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->center = WorkCenter::factory()->for($this->a)->create(['name' => 'CEDIS Escobedo']);
    $this->boss = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id]);
    $this->vacancy = applicantHireVacancy($this->a, ['work_center_id' => $this->center->id, 'hiring_manager_employee_id' => $this->boss->id]);
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Gerardo Treviño Flores', 'email' => 'gerardo@example.com', 'mobile' => '+528112345678']);
    $this->application = applicantHireApplication($this->vacancy, $this->candidate);
    $this->invitations = [];
    $invitations = &$this->invitations;
    app()->instance(WorkerInvitations::class, new class($invitations) implements WorkerInvitations
    {
        /** @param  list<array{string, int}>  $sent */
        public function __construct(private array &$sent) {}

        public function send(string $employeeId, int $issuedBy): InvitationOutcome
        {
            $this->sent[] = [$employeeId, $issuedBy];

            return new InvitationOutcome(InvitationOutcome::SENT);
        }

        /** Hiring invites one person at a time: a batch never comes here. */
        public function queue(array $employeeIds, int $issuedBy): array
        {
            throw new LogicException('Hiring never queues invitations in a batch.');
        }
    });
});

/** An open vacancy with the six stages of the «Estándar» pipeline and `$openings` openings. */
function applicantHireVacancy(Tenant $tenant, array $attributes = [], int $openings = 2): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create([
        'tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico', 'slug' => 'tecnico', 'area' => 'Mantenimiento',
        'job_category' => 'Operativo', 'job_level' => 'B', 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH', ...$attributes,
    ]);

    foreach ([StageType::Applied, StageType::Screening, StageType::Interview, StageType::Assessment, StageType::Offer, StageType::Hired] as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => "Etapa {$type->value}", 'type' => $type, 'position' => $position]);
    }

    VacancyOpening::factory()->count($openings)->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'status' => 'open']);

    return $vacancy;
}

function applicantHireStage(Vacancy $vacancy, StageType $type): string
{
    return PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('type', $type)->valueOrFail('id');
}

/** An application in the offer stage whose offer (start on 1 December) the candidate accepted. */
function applicantHireApplication(Vacancy $vacancy, Candidate $candidate, array $offer = [], array $attributes = []): Application
{
    $application = Application::factory()->create([
        'tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'candidate_id' => $candidate->id,
        'pipeline_stage_id' => applicantHireStage($vacancy, StageType::Offer), ...$attributes,
    ]);

    if ($offer !== ['none' => true]) {
        Offer::factory()->accepted()->create([
            'tenant_id' => $vacancy->tenant_id, 'application_id' => $application->id, 'salary_cents' => 2_000_000, 'salary_unit' => 'MONTH',
            'start_on' => '2026-12-01', 'contract_type' => 'indefinite', 'probation_days' => 30, 'conditions' => 'Vales de despensa', ...$offer,
        ]);
    }

    return $application;
}

/** «Contratar», with what the dialog sends: the sex RH records (C1) and the area, prefilled from the vacancy. */
function applicantHire(object $test, ?Application $application = null, array $data = ['gender' => 'male']): TestResponse
{
    return $test->post(route('tenant.recruitment.hires.store', [$test->a, ($application ?? $test->application)->id]), $data);
}

/** Gives the company `$seats` seats, `$used` of them taken. */
function applicantHireSeats(Tenant $tenant, int $seats): void
{
    resolve(CompanyLimits::class)->sync($tenant->id, ['seats' => $seats]);
    resolve(CompanyLimits::class)->reconcile();
}

/** Nothing of the hire happened: the application waits, the openings are open, the history and the company as they were. */
function expectNothingHired(object $test, int $employees): void
{
    $application = $test->application->refresh();

    expect($application->disposition)->toBe(Disposition::Active)
        ->and($application->employee_id)->toBeNull()
        ->and($application->pipeline_stage_id)->toBe(applicantHireStage($test->vacancy, StageType::Offer))
        ->and(VacancyOpening::query()->where('vacancy_id', $test->vacancy->id)->where('status', 'open')->count())->toBe(2)
        ->and(StageTransition::query()->where('event', 'hired')->exists())->toBeFalse()
        ->and(Employee::query()->count())->toBe($employees)
        ->and(AuditEntry::query()->where('event', 'recruitment.candidate_hired')->exists())->toBeFalse()
        ->and($test->invitations)->toBe([]);
    Event::assertNotDispatched(CandidateHired::class);
}

it('hiring creates the employee, links the application, fills an opening and fires CandidateHired', function (): void {
    Event::fake([CandidateHired::class]);

    applicantHire($this)->assertRedirect()->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gerardo Treviño Flores ya es parte de la empresa; le enviamos su invitación al portal.');

    $employee = Employee::query()->where('email', 'gerardo@example.com')->sole();
    $application = $this->application->refresh();
    $transition = StageTransition::query()->where('application_id', $application->id)->where('event', 'hired')->sole();
    $filled = VacancyOpening::query()->where('vacancy_id', $this->vacancy->id)->where('status', 'filled')->sole();

    expect($employee->only(['name', 'mobile', 'work_center_id', 'job_title', 'manager_id']))->toBe([
        'name' => 'Gerardo Treviño Flores', 'mobile' => '+528112345678', 'work_center_id' => $this->center->id, 'job_title' => 'Técnico de mantenimiento eléctrico', 'manager_id' => $this->boss->id,
    ])
        ->and($employee->hired_on?->toDateString())->toBe('2026-12-01')
        ->and($application->disposition)->toBe(Disposition::Hired)
        ->and($application->employee_id)->toBe($employee->id)
        ->and($application->disposed_by_user_id)->toBe($this->owner->id)
        ->and($application->pipeline_stage_id)->toBe(applicantHireStage($this->vacancy, StageType::Hired))
        ->and($this->candidate->refresh()->employee_id)->toBe($employee->id)
        ->and($transition->event)->toBe(TransitionEvent::Hired)
        ->and($transition->from_stage_id)->toBe(applicantHireStage($this->vacancy, StageType::Offer))
        ->and($transition->to_stage_id)->toBe(applicantHireStage($this->vacancy, StageType::Hired))
        ->and($transition->to_type)->toBe(StageType::Hired)
        ->and($transition->actor_key)->toBe("user:{$this->owner->id}")
        ->and($filled->filled_by_application_id)->toBe($application->id)
        ->and($filled->closed_at)->not->toBeNull()
        ->and(VacancyOpening::query()->where('vacancy_id', $this->vacancy->id)->where('status', 'open')->count())->toBe(1)
        ->and($this->vacancy->refresh()->status)->toBe(VacancyStatus::Open)
        ->and($this->invitations)->toBe([[$employee->id, $this->owner->id]]);

    $audit = AuditEntry::query()->where('event', 'recruitment.candidate_hired')->sole();
    expect($audit->metadata)->toEqual(['status' => 'hired', 'employee_id' => $employee->id]);
    Event::assertDispatched(CandidateHired::class, fn (CandidateHired $event): bool => $event->tenantId === $this->a->id && $event->employeeId === $employee->id && $event->applicationId === $application->id);
});

// Hiring links the person to the application before it writes the step: whether they were someone of the company is read
// before, or every hire would count as internal in Métricas.
// C1: a hire must be complete for the Roster (Attendance, Disclosure, Telework, Seating place people through it). RH gives the
// person's sex and the area at «Contratar»; the CURP later confirms the sex.
it('«Contratar» asks RH for the sex of the person: without it nothing is hired', function (?string $gender): void {
    Event::fake([CandidateHired::class]);

    applicantHire($this, data: $gender === null ? [] : ['gender' => $gender])->assertSessionHasErrors('gender');

    expectNothingHired($this, 1);
})->with(['missing' => [null], 'unknown' => ['mujer']]);

it('a wrong value names the field «sexo», as the dialog does', function (): void {
    applicantHire($this, data: ['gender' => ['female']])->assertSessionHasErrors(['gender' => 'El campo sexo debe ser una cadena de texto.']);
});

it('the person hired has the sex RH gave and the area of the vacancy, and the Roster finds them from their first day', function (): void {
    applicantHire($this, data: ['gender' => 'female'])->assertSessionHasNoErrors();

    $employee = Employee::query()->where('email', 'gerardo@example.com')->sole();
    expect($employee->gender?->value)->toBe('female')
        ->and(resolve(Roster::class)->find($employee->id)?->areaName)->toBe('Mantenimiento');
});

it('RH may give another area than the vacancy\'s, and must give one when the vacancy has none', function (): void {
    Event::fake([CandidateHired::class]);
    $this->vacancy->update(['area' => null]);

    applicantHire($this, data: ['gender' => 'male'])->assertSessionHasErrors(['area' => 'Escribe el área donde trabajará la persona.']);
    expectNothingHired($this, 1);

    applicantHire($this, data: ['gender' => 'male', 'area' => '  Almacén '])->assertSessionHasNoErrors();
    expect(resolve(Roster::class)->find(Employee::query()->where('email', 'gerardo@example.com')->sole()->id)?->areaName)->toBe('Almacén');
});

it('a move asks no sex and leaves the person as complete as they were, in their own area when the vacancy has none', function (): void {
    $this->vacancy->update(['area' => null]);
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com', 'gender' => 'female']);
    $area = $person->area_id;
    $this->candidate->update(['employee_id' => $person->id]);

    applicantHire($this, data: [])->assertSessionHasNoErrors();

    $person->refresh();
    expect($person->gender?->value)->toBe('female')
        ->and($person->area_id)->toBe($area)
        ->and($person->job_title)->toBe('Técnico de mantenimiento eléctrico')
        ->and(resolve(Roster::class)->find($person->id)?->jobTitle)->toBe('Técnico de mantenimiento eléctrico');
});

it('the hire writes whether it was someone of the company before hiring, and the internal fill counts it', function (): void {
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'ines@example.com']);
    $colleague = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Inés Garza', 'email' => 'ines@example.com', 'employee_id' => $person->id]);
    $inside = applicantHireApplication($this->vacancy, $colleague);
    $former = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'email' => 'ruth@example.com']);
    $back = applicantHireApplication(applicantHireVacancy($this->a, ['slug' => 'otra', 'work_center_id' => $this->center->id]), Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'ruth@example.com']));

    applicantHire($this)->assertSessionHasNoErrors();
    applicantHire($this, $inside)->assertSessionHasNoErrors();
    applicantHire($this, $back)->assertSessionHasNoErrors();

    $hired = fn (Application $application): StageTransition => StageTransition::query()->where('application_id', $application->id)->where('event', 'hired')->sole();
    $zone = config()->string('app.display_timezone');
    $metrics = resolve(Metrics::class)->for(new MetricsFilter(null, null, now($zone)->startOfDay()->utc(), now($zone)->endOfDay()->utc()));

    expect($hired($this->application)->internal)->toBeFalse()
        ->and($hired($inside)->internal)->toBeTrue()
        // Someone who left and comes back is a new hire, not someone of the company.
        ->and($hired($back)->internal)->toBeFalse()
        ->and($back->refresh()->employee_id)->toBe($former->id)
        ->and($metrics->hires)->toBe(3)
        ->and($metrics->internalHires)->toBe(1)
        ->and($metrics->internalFillRate)->toBe(33.3);
});

it('the last opening closes the vacancy (410 + URL_DELETED), and the person just hired gets no closing email', function (): void {
    Queue::fake();
    VacancyOpening::query()->where('vacancy_id', $this->vacancy->id)->limit(1)->get()->each->update(['status' => 'filled']);

    applicantHire($this)->assertSessionHasNoErrors();

    $vacancy = $this->vacancy->refresh();
    expect($vacancy->status)->toBe(VacancyStatus::Closed)
        ->and($vacancy->close_reason)->toBe('Plazas cubiertas')
        ->and(VacancyOpening::query()->where('vacancy_id', $vacancy->id)->where('status', 'filled')->count())->toBe(2);
    Queue::assertPushed(NotifyJobIndex::class, fn (NotifyJobIndex $job): bool => $job->url === url('/empleos/acme/tecnico') && $job->type === 'URL_DELETED');
    $this->get('/empleos/acme/tecnico')->assertStatus(410);
});

it('closing on the last opening ends the applications still in the process, with no email (I1)', function (): void {
    Queue::fake();
    VacancyOpening::query()->where('vacancy_id', $this->vacancy->id)->limit(1)->get()->each->update(['status' => 'filled']);
    $other = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'otra@example.com']);
    $waiting = applicantHireApplication($this->vacancy, $other, ['none' => true], ['pipeline_stage_id' => applicantHireStage($this->vacancy, StageType::Interview)]);

    applicantHire($this)->assertSessionHasNoErrors();

    expect($waiting->refresh()->disposition)->toBe(Disposition::Closed)
        ->and(StageTransition::query()->where('application_id', $waiting->id)->where('event', TransitionEvent::Closed)->sole()->to_type)->toBe(StageType::Interview)
        ->and($this->application->refresh()->disposition)->toBe(Disposition::Hired);
});

it('an internal applicant is moved, not duplicated', function (): void {
    Event::fake([CandidateHired::class]);
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com', 'job_title' => 'Ayudante', 'manager_id' => null]);
    $this->candidate->update(['employee_id' => $person->id]);
    $this->application->update(['employee_id' => $person->id]);

    applicantHire($this)->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gerardo Treviño Flores cambió de puesto a Técnico de mantenimiento eléctrico.');

    $person->refresh();
    expect(Employee::query()->count())->toBe(2)
        ->and($person->job_title)->toBe('Técnico de mantenimiento eléctrico')
        ->and($person->work_center_id)->toBe($this->center->id)
        // R24: they report to the vacancy's hiring manager from now on.
        ->and($person->manager_id)->toBe($this->boss->id)
        ->and($this->application->refresh()->disposition)->toBe(Disposition::Hired)
        ->and($this->application->employee_id)->toBe($person->id)
        ->and(AuditEntry::query()->where('event', 'recruitment.candidate_hired')->sole()->metadata)->toEqual(['status' => 'moved', 'employee_id' => $person->id])
        // They already have their portal: a new invitation would only revoke their links.
        ->and($this->invitations)->toBe([]);
    Event::assertDispatched(CandidateHired::class, fn (CandidateHired $event): bool => $event->employeeId === $person->id);
});

it('an internal applicant keeps their manager when the vacancy has no hiring manager', function (): void {
    $this->vacancy->update(['hiring_manager_employee_id' => null]);
    $lead = Employee::factory()->create(['tenant_id' => $this->a->id]);
    $person = Employee::factory()->reportingTo($lead)->create(['email' => 'gerardo@example.com']);
    $this->candidate->update(['employee_id' => $person->id]);

    applicantHire($this)->assertSessionHasNoErrors();

    expect($person->refresh()->manager_id)->toBe($lead->id)
        ->and($person->job_title)->toBe('Técnico de mantenimiento eléctrico');
});

it('a former employee is rehired, not blocked', function (): void {
    $former = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com', 'job_title' => 'Ayudante']);

    applicantHire($this)->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gerardo Treviño Flores volvió a la empresa; le enviamos su invitación al portal.');

    $former->refresh();
    expect($former->deactivated_at)->toBeNull()
        ->and($former->job_title)->toBe('Técnico de mantenimiento eléctrico')
        ->and($former->manager_id)->toBe($this->boss->id)
        ->and($this->application->refresh()->employee_id)->toBe($former->id)
        ->and($this->candidate->refresh()->blocked_at)->toBeNull()
        ->and(Candidate::subjectToRetention()->whereKey($this->candidate->id)->exists())->toBeFalse()
        ->and($this->invitations)->toBe([[$former->id, $this->owner->id]]);
});

it('a future start_on still creates an active employee today', function (): void {
    Offer::query()->where('application_id', $this->application->id)->update(['start_on' => '2027-01-15']);

    applicantHire($this)->assertSessionHasNoErrors();

    $employee = Employee::query()->where('email', 'gerardo@example.com')->sole();
    expect($employee->deactivated_at)->toBeNull()
        ->and($employee->hired_on?->toDateString())->toBe('2027-01-15');
});

it('no seats shows «Tu plan no tiene lugares; amplíalo para contratar» and changes nothing', function (): void {
    Event::fake([CandidateHired::class]);
    applicantHireSeats($this->a, 1);

    applicantHire($this)->assertSessionHasErrors(['hire' => 'Tu plan no tiene lugares; amplíalo para contratar.']);

    expectNothingHired($this, 1);
});

it('email_taken shows «Esta persona ya es empleada; regístrala como movimiento interno» and changes nothing', function (): void {
    Event::fake([CandidateHired::class]);
    Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com']);

    applicantHire($this)->assertSessionHasErrors(['hire' => 'Esta persona ya es empleada; regístrala como movimiento interno.']);

    expectNothingHired($this, 2);
});

it('without an accepted offer it is refused', function (string $status): void {
    Event::fake([CandidateHired::class]);
    Offer::query()->where('application_id', $this->application->id)->update(['status' => $status]);

    applicantHire($this)->assertSessionHasErrors(['hire' => 'Solo se contrata a quien aceptó su oferta.']);

    expectNothingHired($this, 1);
})->with([OfferStatus::Sent->value, OfferStatus::Declined->value, OfferStatus::Withdrawn->value]);

it('hiring twice hires once', function (): void {
    applicantHire($this)->assertSessionHasNoErrors();

    applicantHire($this)->assertSessionHasErrors(['hire' => 'Esta postulación ya no está en el proceso.']);

    expect(Employee::query()->where('email', 'gerardo@example.com')->count())->toBe(1)
        ->and(VacancyOpening::query()->where('status', 'filled')->count())->toBe(1)
        ->and(StageTransition::query()->where('event', 'hired')->count())->toBe(1);
});

it('refuses an application that left the process', function (Disposition $disposition): void {
    $this->application->update(['disposition' => $disposition, 'disposed_at' => now()]);

    applicantHire($this)->assertSessionHasErrors(['hire' => 'Esta postulación ya no está en el proceso.']);

    expect(Employee::query()->count())->toBe(1);
})->with([Disposition::Rejected, Disposition::Withdrawn]);

it('refuses a vacancy with no opening left or closed', function (): void {
    VacancyOpening::query()->where('vacancy_id', $this->vacancy->id)->update(['status' => 'cancelled']);

    applicantHire($this)->assertSessionHasErrors(['hire' => 'Esta vacante ya no tiene plazas por cubrir.']);

    expect(Employee::query()->count())->toBe(1);
});

it('refuses a vacancy with no work center: the employee needs the one they work in', function (): void {
    $this->vacancy->update(['work_center_id' => null]);

    applicantHire($this)->assertSessionHasErrors(['hire' => 'La vacante no tiene centro de trabajo: elígelo en la vacante antes de contratar.']);

    expect(Employee::query()->count())->toBe(1);
});

it('hires without a manager when the vacancy has none', function (): void {
    $this->vacancy->update(['hiring_manager_employee_id' => null]);

    applicantHire($this)->assertSessionHasNoErrors();

    expect(Employee::query()->where('email', 'gerardo@example.com')->sole()->manager_id)->toBeNull();
});

it('logs the hire without names', function (): void {
    Log::spy();

    applicantHire($this);

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'recruitment.candidate_hired'
        && $context['application_id'] === $this->application->id && $context['status'] === 'hired' && ! str_contains((string) json_encode($context), 'Gerardo'))->once();
});

it('only whoever manages vacancies hires, and an application of another company is a 404', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    applicantHire($this)->assertForbidden();

    $b = Tenant::factory()->create(['slug' => 'beta']);
    $this->actingAs(memberOf($b, TenantRole::Owner));
    $this->post(route('tenant.recruitment.hires.store', [$b, $this->application->id]))->assertNotFound();
    expect(Employee::query()->withoutGlobalScopes()->where('email', 'gerardo@example.com')->exists())->toBeFalse();
});

it('the profile offers «Contratar» with the accepted offer and says when the plan has no seats', function (): void {
    applicantHireSeats($this->a, 1);
    $page = fn () => $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id, 'application' => $this->application->id]));

    $page()->assertInertia(fn (Assert $page) => $page
        ->where('hire.startOn', '2026-12-01')
        ->where('hire.facts', [
            ['label' => 'Puesto', 'value' => 'Técnico de mantenimiento eléctrico'], ['label' => 'Centro', 'value' => 'CEDIS Escobedo'],
            ['label' => 'Ingresa', 'value' => '1 de diciembre de 2026'], ['label' => 'Salario', 'value' => "\$20,000.00\u{A0}MXN al mes"],
        ])
        ->where('hire.internal', false)
        ->where('hire.area', 'Mantenimiento')
        ->where('hire.genders', [['value' => 'female', 'label' => 'Mujer'], ['value' => 'male', 'label' => 'Hombre'], ['value' => 'other', 'label' => 'Otro']])
        ->where('hire.limit', ['used' => 1, 'amount' => 1, 'remaining' => 0, 'over' => false]));

    Offer::query()->where('application_id', $this->application->id)->update(['status' => OfferStatus::Declined->value]);
    $page()->assertInertia(fn (Assert $page) => $page->where('hire', null));
});

it('a full plan does not stop an internal hire: it takes no seat', function (): void {
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com']);
    $this->candidate->update(['employee_id' => $person->id]);
    applicantHireSeats($this->a, 2);

    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id, 'application' => $this->application->id]))
        ->assertInertia(fn (Assert $page) => $page->where('hire.internal', true)->where('hire.limit', null));
    applicantHire($this)->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gerardo Treviño Flores cambió de puesto a Técnico de mantenimiento eléctrico.');

    expect($this->application->refresh()->disposition)->toBe(Disposition::Hired)
        ->and(Employee::query()->count())->toBe(2);
});

it('the board shows «Ingresa el 1 de diciembre» on a hired card', function (): void {
    applicantHire($this)->assertSessionHasNoErrors();

    $board = resolve(PipelineBoard::class)->show($this->vacancy->refresh(), 'active', '', false, 'hired', 1, true);
    $card = collect($board['lanes'])->firstWhere('type', 'hired')['cards'][0];

    expect($card['next'])->toBe(['text' => 'Ingresa el 1 de diciembre', 'icon' => 'hired']);
});

it('hired data is exempt from candidate retention', function (): void {
    $rejected = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'rechazada@example.com']);
    applicantHireApplication($this->vacancy, $rejected, ['none' => true], ['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    $waiting = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'espera@example.com']);

    resolve(HireApplicant::class)->handle($this->application, $this->owner->id, 'male');

    expect(Candidate::subjectToRetention()->pluck('id')->sort()->values()->all())->toBe(collect([$rejected->id, $waiting->id])->sort()->values()->all());
});

it('tells Onboarding the accepted offer and the CV of whom it hired', function (): void {
    $disk = Storage::disk(config()->string('filesystems.recruitment_files'));
    $disk->put('cv/old.pdf', '%PDF-old');
    $disk->put('cv/new.pdf', '%PDF-new');
    CandidateFile::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'kind' => 'cv', 'path' => 'cv/old.pdf', 'mime' => 'application/pdf', 'original_name' => 'cv-viejo.pdf', 'created_at' => now()->subDay()]);
    CandidateFile::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->candidate->id, 'kind' => 'cv', 'path' => 'cv/new.pdf', 'mime' => 'application/pdf', 'original_name' => 'cv-gerardo.pdf']);

    $this->vacancy->update(['schedule' => 'Lunes a viernes de 8:00 a 17:00', 'description' => 'Mantener los tableros eléctricos del CEDIS.', 'work_mode' => 'hybrid']);
    Offer::query()->where('application_id', $this->application->id)->update(['management_or_specialist' => true]);

    $result = resolve(HireApplicant::class)->handle($this->application, $this->owner->id, 'male');
    $offer = resolve(HiredOffers::class)->forEmployee((string) $result->employeeId);
    $cv = resolve(HiredFiles::class)->cvFor((string) $result->employeeId);

    expect($offer?->jobTitle)->toBe('Técnico de mantenimiento eléctrico')
        ->and($offer?->workCenterId)->toBe($this->center->id)
        ->and($offer?->salaryCents)->toBe(2_000_000)
        ->and($offer?->salaryUnit)->toBe('MONTH')
        ->and($offer?->startOn->toDateString())->toBe('2026-12-01')
        ->and($offer?->contractType)->toBe('indefinite')
        ->and($offer?->probationDays)->toBe(30)
        ->and($offer?->conditions)->toBe('Vales de despensa')
        ->and($offer?->managementOrSpecialist)->toBeTrue()
        ->and($offer?->schedule)->toBe('Lunes a viernes de 8:00 a 17:00')
        ->and($offer?->description)->toBe('Mantener los tableros eléctricos del CEDIS.')
        ->and($offer?->workMode)->toBe('hybrid')
        ->and($cv?->filename)->toBe('cv-gerardo.pdf')
        ->and($cv?->mime)->toBe('application/pdf')
        ->and($cv?->contents)->toBe('%PDF-new')
        ->and(resolve(HiredOffers::class)->forEmployee($this->boss->id))->toBeNull()
        ->and(resolve(HiredFiles::class)->cvFor($this->boss->id))->toBeNull();
});

it('Humi counts the hires of the month, without names', function (): void {
    $last = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'antes@example.com']);
    applicantHireApplication($this->vacancy, $last, ['none' => true], ['disposition' => Disposition::Hired, 'disposed_at' => '2026-10-31 12:00:00']);
    applicantHire($this)->assertSessionHasNoErrors();

    expect(resolve(App\Modules\Recruitment\Contracts\RecruitmentStanding::class)->current()->hiresThisMonth)->toBe(1);

    $line = array_values(array_filter(toolCard(App\Modules\Assistant\Tools\GetComplianceOverview::class, assistantScopeIn($this->a))['rows'], fn (array $row): bool => $row['key'] === 'recruitment'))[0] ?? [];

    expect($line['summary'] ?? '')->toContain('1 contratación este mes.')
        ->and(json_encode($line))->not->toContain('Gerardo');
});

it('a candidate still tied to someone who left is rehired, not refused as a move', function (): void {
    $former = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com']);
    $this->candidate->update(['employee_id' => $former->id]);

    applicantHire($this)->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gerardo Treviño Flores volvió a la empresa; le enviamos su invitación al portal.');

    expect($former->refresh()->deactivated_at)->toBeNull()
        ->and($former->job_title)->toBe('Técnico de mantenimiento eléctrico')
        ->and($this->application->refresh()->employee_id)->toBe($former->id);
});

it('a candidate tied to someone who left with another email is rehired by the link, not duplicated', function (): void {
    $former = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'email' => 'g.trevino@aceros.mx']);
    $this->candidate->update(['employee_id' => $former->id]);

    applicantHire($this)->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gerardo Treviño Flores volvió a la empresa; le enviamos su invitación al portal.');

    expect(Employee::query()->count())->toBe(2)
        ->and($former->refresh()->deactivated_at)->toBeNull()
        ->and($this->application->refresh()->employee_id)->toBe($former->id);
});

it('a candidate tied to someone who left with only a mobile is rehired by the link, not duplicated (R25)', function (): void {
    $former = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'email' => null, 'mobile' => '+528199998888']);
    $this->candidate->update(['employee_id' => $former->id]);

    applicantHire($this)->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gerardo Treviño Flores volvió a la empresa; le enviamos su invitación al portal.');

    expect(Employee::query()->count())->toBe(2)
        ->and($former->refresh()->deactivated_at)->toBeNull()
        ->and($former->job_title)->toBe('Técnico de mantenimiento eléctrico')
        ->and($this->application->refresh()->employee_id)->toBe($former->id)
        ->and(AuditEntry::query()->where('event', 'recruitment.candidate_hired')->sole()->metadata)->toEqual(['status' => 'rehired', 'employee_id' => $former->id]);
});

it('a linked person who changed in Personas meanwhile is told to RH, and nothing is hired', function (string $status): void {
    Event::fake([CandidateHired::class]);
    $this->mock(App\Modules\Organization\Contracts\Hires::class)->shouldReceive('hire')->once()->andReturn(new App\Modules\Organization\Data\HireOutcome($status, null));

    applicantHire($this)->assertSessionHasErrors(['hire' => 'La persona ligada a esta candidatura cambió en Personas; vuelve a abrir su ficha e inténtalo de nuevo.']);

    expectNothingHired($this, 1);
})->with(['already_employed', 'unknown_employee']);

it('an internal hire whose hiring manager cannot be theirs (the applicant, reports to them, left) tells RH why and changes nothing', function (string $who, string $why): void {
    Event::fake([CandidateHired::class]);
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com', 'job_title' => 'Ayudante']);
    $this->candidate->update(['employee_id' => $person->id]);
    $manager = match ($who) {
        'self' => $person,
        'reports' => Employee::factory()->reportingTo($person)->create(),
        'left' => Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id]),
    };
    $this->vacancy->update(['hiring_manager_employee_id' => $manager->id]);

    applicantHire($this)->assertSessionHasErrors(['hire' => "El jefe de la vacante no puede ser jefe de esta persona. {$why} Cámbialo en la vacante antes de contratar."]);

    expect($person->refresh()->job_title)->toBe('Ayudante')
        ->and($this->application->refresh()->disposition)->toBe(Disposition::Active)
        ->and(VacancyOpening::query()->where('vacancy_id', $this->vacancy->id)->where('status', 'open')->count())->toBe(2);
    Event::assertNotDispatched(CandidateHired::class);
})->with([
    'the applicant' => ['self', 'Una persona no puede ser su propio jefe.'],
    'reports to them' => ['reports', 'Esa persona le reporta, directa o indirectamente. Elige a alguien más.'],
    'left' => ['left', 'Esa persona está dada de baja.'],
]);

it('a blocked hire logs recruitment.hire_blocked, never recruitment.candidate_hired', function (): void {
    Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com']);
    Log::spy();

    applicantHire($this);

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'recruitment.hire_blocked' && $context['status'] === 'email_taken')->once();
    Log::shouldNotHaveReceived('info', ['recruitment.candidate_hired', Mockery::any()]);
});

// The vacancy first (residual of the final review): a hire that fills the last opening closes it and locks its other
// applications, so it takes the vacancy row before any application, as closing by hand does, and the two never cross.
it('locks the vacancy, then the offer, then the application, then the openings', function (): void {
    $locks = [];
    Illuminate\Support\Facades\DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use (&$locks): void {
        if (str_ends_with($query->sql, 'for update')) {
            preg_match('/from "([a-z_]+)"/', $query->sql, $table);
            $locks[] = $table[1] ?? 'other';
        }
    });

    resolve(HireApplicant::class)->handle($this->application, $this->owner->id, 'male');

    expect(array_slice($locks, 0, 4))->toBe(['vacancies', 'offers', 'applications', 'vacancy_openings']);
});

it('after email_taken, marking the person as internal lets the hire go through as a move', function (): void {
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'email' => 'gerardo@example.com']);
    applicantHire($this)->assertSessionHasErrors(['hire' => 'Esta persona ya es empleada; regístrala como movimiento interno.']);

    $this->post(route('tenant.recruitment.candidates.internal', [$this->a, $this->candidate->id]), ['employee_id' => $person->id])->assertSessionHasNoErrors();
    applicantHire($this)->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gerardo Treviño Flores cambió de puesto a Técnico de mantenimiento eléctrico.');

    expect(Employee::query()->where('email', 'gerardo@example.com')->count())->toBe(1)
        ->and($this->application->refresh()->employee_id)->toBe($person->id);
});

it('asks for an email before hiring a person of the company who left without one', function (): void {
    Event::fake([CandidateHired::class]);
    $former = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'email' => null, 'mobile' => '+528199998888']);
    $this->candidate->update(['employee_id' => $former->id, 'email' => null]);

    applicantHire($this)->assertSessionHasErrors(['hire' => 'Esta persona no tiene correo: agrégalo antes de contratarla.']);

    expect($former->refresh()->deactivated_at)->not->toBeNull();
    expectNothingHired($this, 2);
});
