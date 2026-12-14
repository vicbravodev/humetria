<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Actions\ApproveSignupRequest;
use App\Modules\Organization\Actions\RejectSignupRequest;
use App\Modules\Organization\Data\SignupApproval;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Http\Controllers\SignupRequestController;
use App\Modules\Organization\Http\Requests\ApproveSignupRequestRequest;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\SignupApproved;
use App\Modules\Organization\Support\SignupApprover;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Notifications\WorkerInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Support\SessionKey;

mutates(ApproveSignupRequest::class, RejectSignupRequest::class, SignupApprover::class, ApproveSignupRequestRequest::class, SignupApproval::class, SignupApproved::class, SignupRequestController::class);

// RH reviews one request: approving it adds the person to Empleados with what RH completes and sends the invitation, and RH
// sees how it went; rejecting it tells the person nothing. Never twice, never someone the company already has by email.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'aceros']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->signup = SignupRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'signup_link_id' => $this->link->id,
        'name' => 'Mariana López Treviño',
        'email' => 'mariana.lopez@example.com',
        'mobile' => '+528112345678',
        'gender' => Gender::Female,
        'job_title' => 'Operadora',
    ]);
});

/** @param  array<string, mixed>  $fields */
function approveSignup(SignupRequest $signup, array $fields = []): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->hr)->from(route('tenant.employees.signup-requests.index', test()->tenant))->post(route('tenant.employees.signup-requests.approve', [test()->tenant, $signup->id]), [
        'area' => 'Producción',
        'job_title' => 'Operadora de línea',
        'gender' => 'female',
        'employee_number' => null,
        'hired_on' => null,
        'manager_id' => null,
        ...$fields,
    ]);
}

function rejectSignup(SignupRequest $signup): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->hr)->from(route('tenant.employees.signup-requests.index', test()->tenant))->post(route('tenant.employees.signup-requests.reject', [test()->tenant, $signup->id]));
}

it('adds the person to Empleados with what they sent and what RH completed, and sends the invitation', function (): void {
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    Log::spy();

    approveSignup($this->signup, ['employee_number' => 'A-120', 'hired_on' => '2026-12-01', 'manager_id' => $boss->id])
        ->assertRedirect(route('tenant.employees.signup-requests.index', $this->tenant))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Mariana López Treviño ya está en Empleados. Le enviamos su invitación.']);

    $employee = Employee::query()->where('email', 'mariana.lopez@example.com')->sole();
    $signup = $this->signup->fresh();

    expect($employee->name)->toBe('Mariana López Treviño')
        ->and($employee->mobile)->toBe('+528112345678')
        ->and($employee->gender)->toBe(Gender::Female)
        ->and($employee->work_center_id)->toBe($this->plant->id)
        ->and(Area::query()->find($employee->area_id)?->name)->toBe('Producción')
        ->and($employee->job_title)->toBe('Operadora de línea')
        ->and($employee->employee_number)->toBe('A-120')
        ->and($employee->hired_on?->toDateString())->toBe('2026-12-01')
        ->and($employee->manager_id)->toBe($boss->id)
        ->and($signup->status)->toBe(SignupRequestStatus::Approved)
        ->and($signup->employee_id)->toBe($employee->id)
        ->and($signup->decided_by_user_id)->toBe($this->hr->id)
        ->and($signup->decided_at?->toDateTimeString())->toBe('2026-12-12 10:00:00')
        // What the person sent stays as they sent it: RH's corrections live in the employee.
        ->and($signup->job_title)->toBe('Operadora')
        ->and(AuditEntry::query()->where('event', 'signup_request.approved')->sole()->metadata)->toEqualCanonicalizing(['work_center_id' => $this->plant->id, 'employee_id' => $employee->id]);
    Notification::assertSentOnDemand(WorkerInvitation::class);
    Log::shouldHaveReceived('info')->with('signup_request.approved', ['signup_request_id' => $this->signup->id, 'employee_id' => $employee->id, 'invitation' => 'sent'])->once();
});

it('hands RH the access link once, with its QR, when nothing reaches the person', function (): void {
    $this->signup->update(['email' => null]);

    approveSignup($this->signup)->assertSessionHasNoErrors()
        ->assertInertiaFlash('accessLink.name', 'Mariana López Treviño')
        ->assertInertiaFlash('accessLink.hours', 48)
        ->assertInertiaFlashMissing('toast');
    $link = app('session.store')->get(SessionKey::FLASH_DATA)['accessLink'];

    expect($link['url'])->toContain('/')
        ->and($link['code'])->toBeString()
        ->and($link['qr'])->toStartWith('data:image/svg+xml;base64,');
    expect($this->signup->fresh()->status)->toBe(SignupRequestStatus::Approved);
    Notification::assertNothingSent();

    $this->actingAs($this->hr)->get(route('tenant.employees.signup-requests.index', $this->tenant))->assertInertiaFlashMissing('accessLink');
});

it('keeps the person and tells RH when the invitation could not go out, without failing the page', function (): void {
    app()->forgetInstance(Illuminate\Notifications\ChannelManager::class);
    Notification::clearResolvedInstance(Illuminate\Notifications\ChannelManager::class);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
    Log::spy();

    approveSignup($this->signup)->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Mariana López Treviño ya está en Empleados, pero no pudimos enviar su invitación. Envíala desde Accesos.']);

    $employee = Employee::query()->where('email', 'mariana.lopez@example.com')->sole();
    expect($this->signup->fresh()->status)->toBe(SignupRequestStatus::Approved);
    Log::shouldHaveReceived('warning')->with('signup_request.invitation_failed', ['signup_request_id' => $this->signup->id, 'employee_id' => $employee->id])->once();
    Log::shouldHaveReceived('info')->with('signup_request.approved', ['signup_request_id' => $this->signup->id, 'employee_id' => $employee->id, 'invitation' => 'failed'])->once();
});

it('asks RH for what an employee needs, and checks it as Empleados does', function (array $fields, string $field, string $message): void {
    approveSignup($this->signup, $fields)->assertSessionHasErrors([$field => $message]);

    expect(Employee::query()->count())->toBe(0)
        ->and($this->signup->fresh()->status)->toBe(SignupRequestStatus::Pending);
})->with([
    'no area' => [['area' => ''], 'area', 'El campo área es obligatorio.'],
    'no job title' => [['job_title' => ''], 'job_title', 'El campo puesto es obligatorio.'],
    'no gender' => [['gender' => ''], 'gender', 'Elige su sexo: mujer, hombre u otro.'],
    'a gender that is not one' => [['gender' => 'robot'], 'gender', 'Elige una opción de la lista.'],
    'a date to come' => [['hired_on' => '2026-12-13'], 'hired_on', 'La fecha de ingreso no puede ser futura.'],
    'an area on two lines' => [['area' => "Producción\nNorte"], 'area', 'El formato del campo área no es válido.'],
]);

it('refuses an employee number that someone has, and a manager who cannot be', function (): void {
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'employee_number' => 'A-120']);

    approveSignup($this->signup, ['employee_number' => 'a-120'])->assertSessionHasErrors(['employee_number' => 'Ya hay un empleado con este número.']);
    approveSignup($this->signup, ['manager_id' => Employee::factory()->create()->id])->assertSessionHasErrors('manager_id');

    expect($this->signup->fresh()->status)->toBe(SignupRequestStatus::Pending);
});

it('does not add someone the company already has by email, even one who left: RH rejects or reactivates from Empleados', function (bool $left): void {
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'mariana.lopez@example.com', 'deactivated_at' => $left ? now() : null]);

    approveSignup($this->signup)->assertSessionHasErrors(['email' => 'Ya hay alguien en Empleados con el correo de esta solicitud. Si es la misma persona, rechaza esta solicitud.']);

    expect(Employee::query()->count())->toBe(1)
        ->and($this->signup->fresh()->status)->toBe(SignupRequestStatus::Pending);
    Notification::assertNothingSent();
})->with(['active' => false, 'deactivated' => true]);

it('keeps the request waiting when the plan has no seat left', function (): void {
    resolve(CompanyLimits::class)->sync($this->tenant->id, ['seats' => 1]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    resolve(CompanyLimits::class)->reconcile();

    approveSignup($this->signup)->assertSessionHasErrors('seats');

    expect($this->signup->fresh()->status)->toBe(SignupRequestStatus::Pending);
});

it('does not approve into a work center that is no longer in use', function (): void {
    $this->plant->update(['archived_at' => now()]);

    approveSignup($this->signup)->assertSessionHasErrors(['request' => 'El centro de trabajo de esta solicitud ya no está en uso.']);

    expect(Employee::query()->count())->toBe(0);
});

it('approves from Repetidas too, and with its link closed: what counts is the center', function (): void {
    $this->signup->update(['duplicate_match' => SignupMatch::Repeated]);
    $this->link->update(['status' => SignupLinkStatus::Closed, 'closed_at' => now()]);

    approveSignup($this->signup)->assertSessionHasNoErrors();

    expect($this->signup->fresh()->status)->toBe(SignupRequestStatus::Approved);
});

it('decides a request once', function (): void {
    approveSignup($this->signup)->assertSessionHasNoErrors();

    approveSignup($this->signup)->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Esta solicitud ya se revisó.']);
    rejectSignup($this->signup)->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Esta solicitud ya se revisó.']);

    expect(Employee::query()->count())->toBe(1)
        ->and($this->signup->fresh()->status)->toBe(SignupRequestStatus::Approved);
    Notification::assertSentOnDemandTimes(WorkerInvitation::class, 1);
});

it('rejects without telling the person, and adds nobody', function (): void {
    Log::spy();

    rejectSignup($this->signup)
        ->assertRedirect(route('tenant.employees.signup-requests.index', $this->tenant))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Rechazaste la solicitud de Mariana López Treviño. No le avisamos.']);

    $signup = $this->signup->fresh();
    expect($signup->status)->toBe(SignupRequestStatus::Rejected)
        ->and($signup->decided_by_user_id)->toBe($this->hr->id)
        ->and($signup->decided_at?->toDateTimeString())->toBe('2026-12-12 10:00:00')
        ->and($signup->employee_id)->toBeNull()
        ->and(Employee::query()->count())->toBe(0)
        ->and(AuditEntry::query()->where('event', 'signup_request.rejected')->sole()->metadata)->toBe(['work_center_id' => $this->plant->id]);
    Notification::assertNothingSent();
    Log::shouldHaveReceived('info')->with('signup_request.rejected', ['signup_request_id' => $this->signup->id])->once();
});

it('lets only RH decide, and only on requests of its company', function (): void {
    $viewer = memberOf($this->tenant, TenantRole::Viewer);
    $this->actingAs($viewer)->post(route('tenant.employees.signup-requests.reject', [$this->tenant, $this->signup->id]))->assertForbidden();

    $other = SignupRequest::factory()->create();
    approveSignup($other)->assertNotFound();
    rejectSignup($other)->assertNotFound();

    expect($other->fresh()->status)->toBe(SignupRequestStatus::Pending)
        ->and($this->signup->fresh()->status)->toBe(SignupRequestStatus::Pending);
});
