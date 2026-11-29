<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Actions\DecideRequisition;
use App\Modules\Recruitment\Actions\RemindPendingRequisitions;
use App\Modules\Recruitment\Actions\RequestRequisition;
use App\Modules\Recruitment\Actions\RequestRequisitionChange;
use App\Modules\Recruitment\Actions\WithdrawRequisition;
use App\Modules\Recruitment\Data\RequisitionData;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Jobs\RemindRequisition;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\RequisitionApproval;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Models\VacancyOpening;
use App\Modules\Recruitment\Notifications\RequisitionDecided;
use App\Modules\Recruitment\Notifications\RequisitionRequested;
use App\Modules\Recruitment\Notifications\RequisitionWaiting;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\JobCriterionFactory;
use Database\Factories\Recruitment\RequisitionFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(RequestRequisition::class, RequestRequisitionChange::class, DecideRequisition::class, WithdrawRequisition::class, RemindPendingRequisitions::class, RemindRequisition::class, App\Modules\Recruitment\Jobs\RequisitionDecided::class, App\Modules\Recruitment\Jobs\RequisitionRequested::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-20 16:00:00');
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    $this->center = WorkCenter::factory()->create(['tenant_id' => $this->a->id, 'name' => 'CEDIS Escobedo']);
    $this->martha = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Martha Ríos Cantú', 'email' => 'martha@aceros.test', 'work_center_id' => $this->center->id]);
    // Only a person RH marked as hiring manager asks for requisitions (Task 18).
    HiringManager::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->martha->id]);
});

/** Collects what is logged from now on, as [message, context]. */
function requisitionLogs(): ArrayObject
{
    $lines = new ArrayObject;
    Log::listen(function (MessageLogged $logged) use ($lines): void {
        $lines[] = [$logged->message, $logged->context];
    });

    return $lines;
}

/** A requisition of Martha, asked through the action the portal uses. */
function askRequisition(object $test, array $overrides = []): Requisition
{
    workIn($test->a);

    return resolve(RequestRequisition::class)->handle(new RequisitionData(...[
        'jobTitle' => 'Auxiliar de almacén',
        'jobCategory' => 'Operativo',
        'jobLevel' => 'B',
        'workCenterId' => $test->center->id,
        'area' => 'Almacén',
        'openingsCount' => 2,
        'reason' => 'new',
        'replacesEmployeeId' => null,
        'salaryMinCents' => 1_050_000,
        'salaryMaxCents' => 1_200_000,
        'salaryUnit' => 'MONTH',
        'justification' => 'Temporada alta de diciembre.',
        ...$overrides,
    ]), $test->martha->id);
}

it('a manager asks for a requisition: it waits for RH', function (): void {
    $logs = requisitionLogs();

    $requisition = askRequisition($this);

    expect($requisition->only(['tenant_id', 'requested_by_employee_id', 'job_title', 'openings_count', 'reason', 'salary_min_cents', 'salary_max_cents', 'salary_unit', 'status', 'decided_at']))->toBe([
        'tenant_id' => $this->a->id, 'requested_by_employee_id' => $this->martha->id, 'job_title' => 'Auxiliar de almacén', 'openings_count' => 2, 'reason' => 'new',
        'salary_min_cents' => 1_050_000, 'salary_max_cents' => 1_200_000, 'salary_unit' => 'MONTH', 'status' => RequisitionStatus::Pending, 'decided_at' => null,
    ])->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.requisition_requested')))
        ->toBe([['recruitment.requisition_requested', ['requisition_id' => $requisition->id]]]);
});

it('only a person RH marked as hiring manager asks for a requisition', function (): void {
    $arturo = Employee::factory()->create(['tenant_id' => $this->a->id]);
    $data = new RequisitionData('Analista de calidad', null, null, $this->center->id, null, 1, 'new', null, null, null, null, 'Crece la planta.');

    expect(fn () => resolve(RequestRequisition::class)->handle($data, $arturo->id))->toThrow(ValidationException::class)
        ->and(Requisition::query()->count())->toBe(0);
});

it('asking for a requisition tells by email everyone who may approve requisitions', function (): void {
    $recruiter = memberOf($this->a, TenantRole::Recruiter);
    memberOf($this->a, TenantRole::Viewer);
    Notification::fake();

    askRequisition($this);

    $to = [];
    Notification::assertSentOnDemand(RequisitionRequested::class, function (RequisitionRequested $notification, array $channels, AnonymousNotifiable $notifiable) use (&$to): bool {
        $to[] = $notifiable->routes['mail'];
        $mail = $notification->toMail($notifiable);
        expect($channels)->toBe(['mail'])
            ->and($mail->subject)->toBe('Un jefe pide una plaza')
            ->and($mail->introLines)->toBe(['Martha Ríos Cantú pide 2 plazas de Auxiliar de almacén. Espera tu respuesta.'])
            ->and($mail->actionUrl)->toBe(route('tenant.recruitment.requisitions.index', 'acme'));

        return true;
    });
    $expected = [$this->owner->email, $recruiter->email];
    sort($to);
    sort($expected);
    expect($to)->toBe($expected);
});

it('approving creates a draft vacancy with the requisition locks', function (): void {
    $requisition = askRequisition($this);

    $response = $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve'])->assertSessionHasNoErrors();
    workIn($this->a);

    $vacancy = Vacancy::query()->where('requisition_id', $requisition->id)->sole();
    $response->assertRedirect(route('tenant.recruitment.vacancies.edit', [$this->a, $vacancy->id]));
    expect($vacancy->only(['title', 'job_category', 'job_level', 'work_center_id', 'area', 'salary_min_cents', 'salary_max_cents', 'salary_unit', 'status', 'origin']))->toBe([
        'title' => 'Auxiliar de almacén', 'job_category' => 'Operativo', 'job_level' => 'B', 'work_center_id' => $this->center->id, 'area' => 'Almacén',
        'salary_min_cents' => 1_050_000, 'salary_max_cents' => 1_200_000, 'salary_unit' => 'MONTH', 'status' => VacancyStatus::Draft, 'origin' => VacancyOrigin::Requisition,
    ])->and(VacancyOpening::query()->where('vacancy_id', $vacancy->id)->count())->toBe(2)
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::Approved)
        ->and($requisition->decided_at?->toDateTimeString())->toBe('2026-11-20 16:00:00')
        ->and(RequisitionApproval::query()->where('requisition_id', $requisition->id)->sole()->only(['approver_user_id', 'step', 'decision', 'note']))
        ->toBe(['approver_user_id' => $this->owner->id, 'step' => 1, 'decision' => 'approved', 'note' => null]);
    $this->get(route('tenant.recruitment.vacancies.edit', [$this->a, $vacancy->id]))->assertInertia(fn (Assert $page) => $page->where('vacancy.locked', true));
});

it('a requisition without a range is approved only with the range RH gives it, and its vacancy can be published', function (): void {
    $requisition = askRequisition($this, ['salaryMinCents' => null, 'salaryMaxCents' => null, 'salaryUnit' => null]);

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve'])->assertSessionHasErrors(['salary_min', 'salary_unit']);
    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve', 'salary_min' => '12000', 'salary_max' => '10500', 'salary_unit' => 'MONTH'])->assertSessionHasErrors('salary_max');
    workIn($this->a);
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Pending)->and(Vacancy::query()->count())->toBe(0);
    expect(fn () => resolve(DecideRequisition::class)->handle($requisition, true, null, $this->owner->id))->toThrow(ValidationException::class);

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve', 'salary_min' => '10500', 'salary_max' => '12000', 'salary_unit' => 'MONTH'])->assertSessionHasNoErrors();
    workIn($this->a);
    $vacancy = Vacancy::query()->where('requisition_id', $requisition->id)->sole();

    expect($requisition->refresh()->only(['status', 'salary_min_cents', 'salary_max_cents', 'salary_unit']))->toBe(['status' => RequisitionStatus::Approved, 'salary_min_cents' => 1_050_000, 'salary_max_cents' => 1_200_000, 'salary_unit' => 'MONTH'])
        ->and($vacancy->only(['salary_min_cents', 'salary_max_cents', 'salary_unit']))->toBe(['salary_min_cents' => 1_050_000, 'salary_max_cents' => 1_200_000, 'salary_unit' => 'MONTH']);

    JobCriterionFactory::new()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'text' => 'Manejo de montacargas', 'kind' => CriterionKind::Required]);
    $this->post(route('tenant.recruitment.vacancies.open', [$this->a, $vacancy->id]))->assertSessionHasNoErrors();
    workIn($this->a);
    expect($vacancy->refresh()->status)->toBe(VacancyStatus::Open);

    $this->put(route('tenant.recruitment.vacancies.update', [$this->a, $vacancy->id]), [
        'title' => 'Auxiliar de almacén', 'work_center_id' => $this->center->id, 'work_mode' => 'onsite', 'employment_type' => 'FULL_TIME',
        'openings_count' => 2, 'audience' => 'external', 'ai_enabled' => false, 'salary_min' => '20000', 'salary_max' => '30000', 'salary_unit' => 'DAY',
        'criteria' => [['text' => 'Manejo de montacargas', 'kind' => 'required']],
    ])->assertSessionHasNoErrors();
    workIn($this->a);
    expect($vacancy->refresh()->only(['salary_min_cents', 'salary_max_cents', 'salary_unit']))->toBe(['salary_min_cents' => 1_050_000, 'salary_max_cents' => 1_200_000, 'salary_unit' => 'MONTH']);
});

it('a requisition with its range is approved as it is, whatever range comes with the answer', function (): void {
    $requisition = askRequisition($this);

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve', 'salary_min' => '1', 'salary_max' => '2', 'salary_unit' => 'DAY'])->assertSessionHasNoErrors();
    workIn($this->a);

    expect(Vacancy::query()->sole()->only(['salary_min_cents', 'salary_max_cents', 'salary_unit']))->toBe(['salary_min_cents' => 1_050_000, 'salary_max_cents' => 1_200_000, 'salary_unit' => 'MONTH'])
        ->and($requisition->refresh()->salary_min_cents)->toBe(1_050_000);
});

it('whoever asked for the requisition is the hiring manager of its vacancy', function (): void {
    $requisition = askRequisition($this);

    $vacancy = resolve(DecideRequisition::class)->handle($requisition, true, null, $this->owner->id);

    expect($vacancy?->refresh()->hiring_manager_employee_id)->toBe($this->martha->id);
});

it('rejecting needs a note', function (): void {
    $requisition = askRequisition($this);

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'reject', 'note' => ''])->assertSessionHasErrors('note');
    workIn($this->a);
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Pending);

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'reject', 'note' => 'Se cubre con la agencia este año.'])->assertSessionHasNoErrors();
    workIn($this->a);

    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Rejected)
        ->and(Vacancy::query()->count())->toBe(0)
        ->and(RequisitionApproval::query()->where('requisition_id', $requisition->id)->sole()->only(['decision', 'note']))
        ->toBe(['decision' => 'rejected', 'note' => 'Se cubre con la agencia este año.']);
    expect(fn () => resolve(DecideRequisition::class)->handle(askRequisition($this), false, '  ', $this->owner->id))->toThrow(ValidationException::class);
});

it('the reason of a rejection is 5 to 500 characters', function (): void {
    $requisition = askRequisition($this);
    $reject = fn (string $note) => $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'reject', 'note' => $note]);

    $reject('Nope')->assertSessionHasErrors('note');
    $reject(str_repeat('a', 501))->assertSessionHasErrors('note');
    $reject(str_repeat('a', 500))->assertSessionHasNoErrors();
    $another = askRequisition($this);
    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $another->id]), ['decision' => 'reject', 'note' => 'Nunca'])->assertSessionHasNoErrors();
});

it('deciding twice is refused', function (): void {
    $requisition = askRequisition($this);
    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve'])->assertSessionHasNoErrors();

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'reject', 'note' => 'Mejor no.'])->assertSessionHasErrors('requisition');
    workIn($this->a);

    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved)
        ->and(RequisitionApproval::query()->where('requisition_id', $requisition->id)->count())->toBe(1)
        ->and(Vacancy::query()->count())->toBe(1);
});

it('only approve-requisitions may decide', function (): void {
    $requisition = askRequisition($this);
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'nonsense'])->assertForbidden();
    $this->get(route('tenant.recruitment.requisitions.index', $this->a))->assertInertia(fn (Assert $page) => $page->where('canDecide', false));

    $this->actingAs(memberOf($this->a, TenantRole::Recruiter));
    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve'])->assertSessionHasNoErrors();
    workIn($this->a);
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved);
});

it('the requesting manager gets an email with the decision', function (): void {
    Notification::fake();
    $rejected = askRequisition($this);
    $approved = askRequisition($this, ['jobTitle' => 'Analista de calidad']);

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $rejected->id]), ['decision' => 'reject', 'note' => 'Se cubre con la agencia.'])->assertSessionHasNoErrors();
    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $approved->id]), ['decision' => 'approve'])->assertSessionHasNoErrors();

    $mails = [];
    Notification::assertSentOnDemand(RequisitionDecided::class, function (RequisitionDecided $notification, array $channels, AnonymousNotifiable $notifiable) use (&$mails): bool {
        expect($channels)->toBe(['mail'])->and($notifiable->routes['mail'])->toBe('martha@aceros.test');
        $mails[] = $notification->toMail($notifiable);

        return true;
    });
    expect($mails)->toHaveCount(2)
        ->and($mails[0]->subject)->toBe('Su requisición fue rechazada')
        ->and($mails[0]->introLines)->toBe(['Su requisición de Auxiliar de almacén fue rechazada.', 'Motivo: Se cubre con la agencia.'])
        ->and($mails[0]->viewData['company']->tradeName)->toBe('Aceros del Norte')
        ->and($mails[1]->subject)->toBe('Su requisición fue aprobada')
        ->and($mails[1]->introLines)->toBe(['Su requisición de Analista de calidad fue aprobada. RH ya prepara la vacante.'])
        ->and($mails[1]->actionText)->toBe('Ir a mi portal')
        ->and($mails[1]->actionUrl)->toBe(route('portal.hiring.show', 'acme'));
});

it('a manager without an email is told nothing, and it is logged', function (): void {
    $this->martha->update(['email' => null]);
    $requisition = askRequisition($this);
    // Asking already told RH (Task 18); what is checked here is the decision.
    Notification::fake();
    $logs = requisitionLogs();

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve'])->assertSessionHasNoErrors();

    Notification::assertNothingSent();
    expect(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.requisition_decision_not_emailed')))
        ->toBe([['recruitment.requisition_decision_not_emailed', ['requisition_id' => $requisition->id]]]);
});

it('audit entry on each decision', function (): void {
    $approved = askRequisition($this);
    $rejected = askRequisition($this);
    $logs = requisitionLogs();

    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $approved->id]), ['decision' => 'approve'])->assertSessionHasNoErrors();
    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $rejected->id]), ['decision' => 'reject', 'note' => 'Se cubre con la agencia.'])->assertSessionHasNoErrors();
    workIn($this->a);
    $vacancy = Vacancy::query()->sole();

    expect(AuditEntry::query()->where('event', 'recruitment.requisition_approved')->sole()->only(['tenant_id', 'subject_id', 'metadata']))->toBe(['tenant_id' => $this->a->id, 'subject_id' => $approved->id, 'metadata' => ['vacancy_id' => $vacancy->id]])
        ->and(AuditEntry::query()->where('event', 'recruitment.requisition_rejected')->sole()->only(['tenant_id', 'subject_id', 'metadata']))->toBe(['tenant_id' => $this->a->id, 'subject_id' => $rejected->id, 'metadata' => ['reason' => 'Se cubre con la agencia.']])
        ->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => str_starts_with($line[0], 'recruitment.requisition_'))))->toBe([
            ['recruitment.requisition_approved', ['requisition_id' => $approved->id, 'vacancy_id' => $vacancy->id, 'by' => $this->owner->id]],
            ['recruitment.requisition_rejected', ['requisition_id' => $rejected->id, 'by' => $this->owner->id]],
        ]);
});

it('RH sends a waiting requisition back to the manager with what to change', function (): void {
    Notification::fake();
    $requisition = askRequisition($this);
    $logs = requisitionLogs();

    $this->post(route('tenant.recruitment.requisitions.changes', [$this->a, $requisition->id]), ['note' => 'Nope'])->assertSessionHasErrors('note');
    $this->post(route('tenant.recruitment.requisitions.changes', [$this->a, $requisition->id]), ['note' => str_repeat('a', 501)])->assertSessionHasErrors('note');
    $this->post(route('tenant.recruitment.requisitions.changes', [$this->a, $requisition->id]), ['note' => 'Dinos si es para el turno nocturno.'])
        ->assertSessionHasNoErrors()->assertRedirect();
    workIn($this->a);

    expect($requisition->refresh()->only(['status', 'change_note', 'decided_at']))->toBe(['status' => RequisitionStatus::ChangesRequested, 'change_note' => 'Dinos si es para el turno nocturno.', 'decided_at' => null])
        ->and(RequisitionApproval::query()->count())->toBe(0)
        ->and(AuditEntry::query()->where('event', 'recruitment.requisition_changes_requested')->sole()->only(['subject_id', 'metadata']))->toBe(['subject_id' => $requisition->id, 'metadata' => []])
        ->and(array_values(array_filter($logs->getArrayCopy(), fn (array $line): bool => $line[0] === 'recruitment.requisition_changes_requested')))
        ->toBe([['recruitment.requisition_changes_requested', ['requisition_id' => $requisition->id, 'by' => $this->owner->id]]]);
    Notification::assertSentOnDemand(RequisitionDecided::class, function (RequisitionDecided $notification, array $channels, AnonymousNotifiable $notifiable): bool {
        $mail = $notification->toMail($notifiable);
        expect($notifiable->routes['mail'])->toBe('martha@aceros.test')
            ->and($mail->subject)->toBe('Le piden un cambio en su requisición')
            ->and($mail->introLines)->toBe(['RH le pide un cambio en su requisición de Auxiliar de almacén antes de responderla.', 'Lo que pide: Dinos si es para el turno nocturno.']);

        return true;
    });
    $this->get(route('tenant.recruitment.requisitions.index', [$this->a, 'tab' => 'all']))->assertInertia(fn (Assert $page) => $page
        ->where('counts.all', 1)->where('requisitions.data.0.status', 'changes_requested')->where('requisitions.data.0.note', 'Dinos si es para el turno nocturno.'));
});

it('only a waiting requisition goes back to its manager, and only by whoever approves them', function (): void {
    $requisition = askRequisition($this);
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    $this->post(route('tenant.recruitment.requisitions.changes', [$this->a, $requisition->id]), ['note' => ''])->assertForbidden();

    $this->actingAs($this->owner);
    $this->post(route('tenant.recruitment.requisitions.changes', [$this->a, $requisition->id]), ['note' => 'Falta el turno.'])->assertSessionHasNoErrors();
    $this->post(route('tenant.recruitment.requisitions.changes', [$this->a, $requisition->id]), ['note' => 'Otra vez.'])->assertSessionHasErrors('requisition');
    $this->post(route('tenant.recruitment.requisitions.decide', [$this->a, $requisition->id]), ['decision' => 'approve'])->assertSessionHasErrors('requisition');
    workIn($this->a);
    expect($requisition->refresh()->change_note)->toBe('Falta el turno.')
        ->and(fn () => resolve(RequestRequisitionChange::class)->handle($requisition, '   ', $this->owner->id))->toThrow(ValidationException::class);

    $b = Tenant::factory()->create();
    $this->actingAs(memberOf($b, TenantRole::Owner));
    $this->post(route('tenant.recruitment.requisitions.changes', [$b, askRequisition($this)->id]), ['note' => 'Desde otra empresa.'])->assertNotFound();
});

it('B cannot decide A\'s (404)', function (): void {
    $requisition = askRequisition($this);
    $b = Tenant::factory()->create();
    $this->actingAs(memberOf($b, TenantRole::Owner));

    $this->post(route('tenant.recruitment.requisitions.decide', [$b, $requisition->id]), ['decision' => 'approve'])->assertNotFound();
    $this->get(route('tenant.recruitment.requisitions.index', $b))->assertInertia(fn (Assert $page) => $page->has('requisitions.data', 0));
    workIn($this->a);
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Pending);
});

it('a manager withdraws a requisition only while it waits', function (): void {
    $requisition = askRequisition($this);

    resolve(WithdrawRequisition::class)->handle($requisition);

    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Withdrawn)
        ->and(fn () => resolve(WithdrawRequisition::class)->handle($requisition))->toThrow(ValidationException::class)
        ->and(fn () => resolve(DecideRequisition::class)->handle($requisition, true, null, $this->owner->id))->toThrow(ValidationException::class);
});

it('lists the requisitions by tab, the waiting ones oldest first, searched by job or by who asked', function (): void {
    $arturo = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Arturo Leal Cantú']);
    HiringManager::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $arturo->id]);
    $old = askRequisition($this);
    CarbonImmutable::setTestNow('2026-11-24 10:00:00');
    $recent = resolve(RequestRequisition::class)->handle(new RequisitionData('Analista de calidad', null, null, $this->center->id, null, 1, 'replacement', $this->martha->id, 1_600_000, 1_900_000, 'MONTH', 'Baja del 15 nov.'), $arturo->id);
    RequisitionFactory::new()->approved()->createOne(['tenant_id' => $this->a->id]);

    $this->get(route('tenant.recruitment.requisitions.index', $this->a))->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/requisitions')
        ->where('tab', 'pending')
        ->where('counts', ['pending' => 2, 'approved' => 1, 'rejected' => 0, 'all' => 3])
        ->where('canDecide', true)
        ->where('remindAfterDays', 5)
        ->has('requisitions.data', 2)
        ->where('requisitions.data.0.id', $old->id)
        ->where('requisitions.data.0.title', 'Auxiliar de almacén')
        ->where('requisitions.data.0.where', 'CEDIS Escobedo · Almacén · 2 plazas')
        ->where('requisitions.data.0.requester', 'Martha Ríos Cantú')
        ->where('requisitions.data.0.daysWaiting', 3)
        ->where('requisitions.data.1.id', $recent->id)
        ->where('requisitions.data.1.replaces', 'Martha Ríos Cantú')
        ->where('requisitions.data.1.daysWaiting', 0));

    $this->get(route('tenant.recruitment.requisitions.index', [$this->a, 'q' => 'arturo']))->assertInertia(fn (Assert $page) => $page
        ->has('requisitions.data', 1)->where('requisitions.data.0.id', $recent->id));
    $this->get(route('tenant.recruitment.requisitions.index', [$this->a, 'q' => 'almacén']))->assertInertia(fn (Assert $page) => $page
        ->has('requisitions.data', 1)->where('requisitions.data.0.id', $old->id));
    $this->get(route('tenant.recruitment.requisitions.index', [$this->a, 'tab' => 'approved']))->assertInertia(fn (Assert $page) => $page
        ->has('requisitions.data', 1)->where('requisitions.data.0.status', 'approved'));
});

it('the list reads the people and the vacancies of a page in a fixed number of queries', function (): void {
    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('tenant.recruitment.requisitions.index', [$this->a, 'tab' => 'all']))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    askRequisition($this, ['jobTitle' => 'Puesto 1']);
    // The first visit writes the company's recruitment defaults and warms the permissions.
    $queries();
    $few = $queries();
    foreach (range(2, 6) as $n) {
        resolve(DecideRequisition::class)->handle(askRequisition($this, ['jobTitle' => "Puesto {$n}", 'reason' => 'replacement', 'replacesEmployeeId' => $this->martha->id]), $n % 2 === 0, $n % 2 === 0 ? null : 'No por ahora.', $this->owner->id);
    }

    expect($queries())->toBe($few);
});

it('reminds the approvers once when a requisition has waited five days', function (): void {
    $recruiter = memberOf($this->a, TenantRole::Recruiter);
    memberOf($this->a, TenantRole::Viewer);
    $requisition = askRequisition($this);
    $decided = askRequisition($this);
    resolve(DecideRequisition::class)->handle($decided, true, null, $this->owner->id);
    Notification::fake();

    CarbonImmutable::setTestNow('2026-11-25 15:59:00');
    $this->artisan('recruitment:remind-requisitions')->assertSuccessful();
    Notification::assertNothingSent();

    CarbonImmutable::setTestNow('2026-11-25 16:00:00');
    $this->artisan('recruitment:remind-requisitions')->assertSuccessful();
    $this->artisan('recruitment:remind-requisitions')->assertSuccessful();
    CarbonImmutable::setTestNow('2026-11-27 08:00:00');
    $this->artisan('recruitment:remind-requisitions')->assertSuccessful();

    $to = [];
    Notification::assertSentOnDemand(RequisitionWaiting::class, function (RequisitionWaiting $notification, array $channels, AnonymousNotifiable $notifiable) use (&$to): bool {
        $to[] = $notifiable->routes['mail'];
        $mail = $notification->toMail($notifiable);
        expect($mail->subject)->toBe('Una requisición espera tu respuesta')
            ->and($mail->introLines)->toBe(['La requisición de Auxiliar de almacén lleva 5 días sin respuesta.'])
            ->and($mail->actionUrl)->toBe(route('tenant.recruitment.requisitions.index', 'acme'));

        return true;
    });
    sort($to);
    $expected = [$this->owner->email, $recruiter->email];
    sort($expected);
    expect($to)->toBe($expected);
    workIn($this->a);
    expect($requisition->refresh()->reminded_at?->toDateTimeString())->toBe('2026-11-25 16:00:00');
});

it('reminds each company apart, never a demo one nor one without Reclutamiento', function (): void {
    $waitingIn = function (Tenant $tenant, string $title, ?User $owner = null): User {
        $owner ??= memberOf($tenant, TenantRole::Owner);
        workIn($tenant);
        RequisitionFactory::new()->createOne(['tenant_id' => $tenant->id, 'job_title' => $title, 'created_at' => now()->subDays(6)]);

        return $owner;
    };
    $ownerD = $waitingIn(Tenant::factory()->create(), 'Puesto de D');
    $ownerDemo = $waitingIn(Tenant::factory()->demo()->create(), 'Puesto del demo');
    $off = Tenant::factory()->create();
    $ownerOff = $waitingIn($off, 'Puesto sin reclutamiento');
    resolve(CompanyModules::class)->syncPlan($off->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));
    $ownerA = $waitingIn($this->a, 'Puesto de A', $this->owner);
    Notification::fake();

    $this->artisan('recruitment:remind-requisitions')->assertSuccessful();

    $sent = [];
    Notification::assertSentOnDemand(RequisitionWaiting::class, function (RequisitionWaiting $notification, array $channels, AnonymousNotifiable $notifiable) use (&$sent): bool {
        $sent[$notifiable->routes['mail']] = $notification->toMail($notifiable)->introLines[0];

        return true;
    });
    ksort($sent);
    $expected = [
        $ownerA->email => 'La requisición de Puesto de A lleva 6 días sin respuesta.',
        $ownerD->email => 'La requisición de Puesto de D lleva 6 días sin respuesta.',
    ];
    ksort($expected);
    expect($sent)->toBe($expected)
        ->and($sent)->not->toHaveKeys([$ownerDemo->email, $ownerOff->email])
        // Left as it was: when the company has Reclutamiento again, its requisition is reminded then.
        ->and(Requisition::query()->withoutGlobalScopes()->where('tenant_id', $off->id)->sole()->reminded_at)->toBeNull();
});

it('a reminder queued for a requisition answered since tells nobody', function (): void {
    $requisition = askRequisition($this);
    resolve(DecideRequisition::class)->handle($requisition, false, 'No por ahora.', $this->owner->id);
    Notification::fake();

    resolve(RemindRequisition::class, ['tenantId' => $this->a->id, 'requisitionId' => $requisition->id, 'days' => 5])
        ->handle(resolve(Companies::class), resolve(Members::class));

    Notification::assertNothingSent();
});

it('reports the failure of one company and still reminds the others', function (): void {
    Illuminate\Support\Facades\Exceptions::fake();
    $other = Tenant::factory()->create();
    foreach ([$this->a, $other] as $tenant) {
        workIn($tenant);
        RequisitionFactory::new()->createOne(['tenant_id' => $tenant->id, 'job_title' => 'Puesto', 'created_at' => now()->subDays(6)]);
    }
    $failing = min($this->a->id, $other->id);
    Requisition::updating(fn (Requisition $requisition) => $requisition->tenant_id === $failing ? throw new RuntimeException('The reminder could not be saved.') : null);

    $this->artisan('recruitment:remind-requisitions')->assertSuccessful();

    Illuminate\Support\Facades\Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'The reminder could not be saved.');
    expect(Requisition::query()->withoutGlobalScopes()->where('tenant_id', max($this->a->id, $other->id))->sole()->reminded_at)->not->toBeNull()
        ->and(Requisition::query()->withoutGlobalScopes()->where('tenant_id', $failing)->sole()->reminded_at)->toBeNull();
});

it('tells nobody of a decision on a requisition still pending, or one that is gone', function (): void {
    $requisition = askRequisition($this);
    Notification::fake();

    App\Modules\Recruitment\Jobs\RequisitionDecided::dispatchSync($this->a->id, $requisition->id);
    App\Modules\Recruitment\Jobs\RequisitionDecided::dispatchSync($this->a->id, '0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5b');

    Notification::assertNothingSent();
});
