<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Actions\ApproveSignupRequests;
use App\Modules\Organization\Actions\RejectSignupRequests;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Http\Requests\SignupRequestIdsRequest;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\SignupApprover;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Jobs\SendWorkerInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

mutates(ApproveSignupRequests::class, RejectSignupRequests::class, SignupRequestIdsRequest::class, SignupApprover::class);

// RH approves or rejects several requests at once from Por revisar. Only those that need nothing from RH go in a batch:
// the link brings the area and the person wrote the job, and they repeat nobody. Their invitations are queued.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    Queue::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'aceros']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $area = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Producción']);
    $this->link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'area_id' => $area->id]);
    $this->ready = fn (array $attributes = []): SignupRequest => SignupRequest::factory()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->link->id, ...$attributes]);
});

/** @param  list<string>  $ids */
function approveMany(array $ids): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->hr)->from(route('tenant.employees.signup-requests.index', test()->tenant))->post(route('tenant.employees.signup-requests.approve-many', test()->tenant), ['request_ids' => $ids]);
}

/** @param  list<string>  $ids */
function rejectMany(array $ids): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->hr)->from(route('tenant.employees.signup-requests.index', test()->tenant))->post(route('tenant.employees.signup-requests.reject-many', test()->tenant), ['request_ids' => $ids]);
}

it('adds each chosen person with the area of the link and the job and sex they wrote, and queues their invitations', function (): void {
    Log::spy();
    $ana = ($this->ready)(['name' => 'Ana López', 'job_title' => 'Soldadora', 'gender' => Gender::Female]);
    $beto = ($this->ready)(['name' => 'Beto Ruiz', 'job_title' => 'Montacarguista', 'gender' => Gender::Male]);
    $carla = ($this->ready)(['name' => 'Carla Soto', 'email' => null]);

    approveMany([$ana->id, $beto->id, $carla->id])
        ->assertRedirect(route('tenant.employees.signup-requests.index', $this->tenant))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Aprobaste 3 solicitudes. Estamos enviando 2 invitaciones. A 1 persona no le llega: crea su enlace en Accesos y entrégaselo.']);

    $anaEmployee = Employee::query()->where('name', 'Ana López')->sole();
    expect($anaEmployee)
        ->work_center_id->toBe($this->plant->id)
        ->job_title->toBe('Soldadora')
        ->gender->toBe(Gender::Female)
        ->manager_id->toBeNull()
        ->and($anaEmployee->area?->name)->toBe('Producción')
        ->and(Employee::query()->where('name', 'Beto Ruiz')->sole()->gender)->toBe(Gender::Male)
        ->and($ana->fresh())->status->toBe(SignupRequestStatus::Approved)->employee_id->toBe($anaEmployee->id)->decided_by_user_id->toBe($this->hr->id)
        ->and(AuditEntry::query()->where('event', 'signup_request.approved')->count())->toBe(3);
    Queue::assertPushed(SendWorkerInvitation::class, 2);
    Log::shouldHaveReceived('info')->with('signup_request.approved_many', ['approved' => 3, 'queued' => 2, 'unreachable' => 1, 'skipped' => 0])->once();
});

it('says in one or several how many it approved and how many invitations go out', function (): void {
    $ana = ($this->ready)();

    approveMany([$ana->id])->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Aprobaste 1 solicitud. Estamos enviando 1 invitación.']);
});

it('leaves out, and says so, whatever changed since the list was opened or needs RH one by one', function (): void {
    $ana = ($this->ready)();
    $repeated = ($this->ready)(['duplicate_match' => SignupMatch::Repeated]);
    $possible = ($this->ready)(['duplicate_match' => SignupMatch::Possible]);
    $noJob = ($this->ready)(['job_title' => null]);
    $decided = ($this->ready)()->forceFill(['status' => SignupRequestStatus::Rejected, 'decided_at' => now()]);
    $decided->save();
    $noArea = SignupRequest::factory()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id])->id]);
    $other = SignupRequest::factory()->create();

    approveMany([$ana->id, $repeated->id, $possible->id, $noJob->id, $decided->id, $noArea->id, $other->id])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Aprobaste 1 solicitud. Estamos enviando 1 invitación. 6 cambiaron desde que abriste la lista: revísalas una por una.']);

    expect(Employee::query()->count())->toBe(1)
        ->and($repeated->fresh()->status)->toBe(SignupRequestStatus::Pending)
        ->and($noArea->fresh()->status)->toBe(SignupRequestStatus::Pending)
        ->and($other->fresh()->status)->toBe(SignupRequestStatus::Pending);
});

it('leaves out a request whose email someone took meanwhile, and one whose center is no longer in use', function (): void {
    $ana = ($this->ready)(['email' => 'ana@aceros.test']);
    $beto = ($this->ready)();
    Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@aceros.test']);

    approveMany([$ana->id, $beto->id])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Aprobaste 1 solicitud. Estamos enviando 1 invitación. 1 cambió desde que abriste la lista: revísala una por una.']);

    $this->plant->update(['archived_at' => now()]);
    $carla = ($this->ready)();

    approveMany([$carla->id])
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => '1 cambió desde que abriste la lista: revísala una por una.']);

    expect($ana->fresh()->status)->toBe(SignupRequestStatus::Pending)
        ->and($carla->fresh()->status)->toBe(SignupRequestStatus::Pending);
});

it('approves all or none when the plan has fewer seats left than chosen', function (): void {
    resolve(CompanyLimits::class)->sync($this->tenant->id, ['seats' => 2]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    resolve(CompanyLimits::class)->reconcile();
    $ana = ($this->ready)();
    $beto = ($this->ready)();

    $response = approveMany([$ana->id, $beto->id]);

    expect(app('session.store')->get(Inertia\Support\SessionKey::FLASH_DATA)['toast']['type'] ?? null)->toBe('error');
    $response->assertRedirect();
    expect(Employee::query()->count())->toBe(1)
        ->and($ana->fresh()->status)->toBe(SignupRequestStatus::Pending);
    Queue::assertNothingPushed();
});

it('takes between 1 and 25 distinct requests', function (mixed $ids): void {
    approveMany($ids)->assertSessionHasErrors('request_ids');
})->with([
    'none' => [[]],
    'too many' => [array_map(fn (): string => (string) Str::uuid(), range(1, 26))],
]);

it('takes only ids of requests, each once', function (): void {
    $ana = ($this->ready)();

    approveMany(['nope'])->assertSessionHasErrors('request_ids.0');
    approveMany([$ana->id, $ana->id])->assertSessionHasErrors('request_ids.1');

    expect(Employee::query()->count())->toBe(0);
});

it('rejects the chosen requests without telling anyone, and leaves out what was already decided', function (): void {
    Log::spy();
    $ana = ($this->ready)();
    $repeated = ($this->ready)(['duplicate_match' => SignupMatch::Repeated]);
    $approved = ($this->ready)()->forceFill(['status' => SignupRequestStatus::Approved, 'decided_at' => now()]);
    $approved->save();

    rejectMany([$ana->id, $repeated->id, $approved->id])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Rechazaste 2 solicitudes. No les avisamos. 1 cambió desde que abriste la lista: revísala una por una.']);

    expect($ana->fresh())->status->toBe(SignupRequestStatus::Rejected)->decided_by_user_id->toBe($this->hr->id)
        ->and($repeated->fresh()->status)->toBe(SignupRequestStatus::Rejected)
        ->and($approved->fresh()->status)->toBe(SignupRequestStatus::Approved)
        ->and(AuditEntry::query()->where('event', 'signup_request.rejected')->count())->toBe(2)
        ->and(Employee::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->with('signup_request.rejected_many', ['rejected' => 2, 'skipped' => 1])->once();
});

it('says it in the singular when it rejects one', function (): void {
    rejectMany([($this->ready)()->id])->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Rechazaste 1 solicitud. No le avisamos.']);
});

it('lets only RH decide in a batch', function (): void {
    $ana = ($this->ready)();
    $viewer = memberOf($this->tenant, TenantRole::Viewer);

    $this->actingAs($viewer)->post(route('tenant.employees.signup-requests.approve-many', $this->tenant), ['request_ids' => [$ana->id]])->assertForbidden();
    $this->actingAs($viewer)->post(route('tenant.employees.signup-requests.reject-many', $this->tenant), ['request_ids' => [$ana->id]])->assertForbidden();

    expect($ana->fresh()->status)->toBe(SignupRequestStatus::Pending);
});
