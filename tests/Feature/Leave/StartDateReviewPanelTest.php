<?php

declare(strict_types=1);

use App\Data\PendingItem;
use App\Models\AuditEntry;
use App\Modules\Leave\Actions\GrantEntitlements;
use App\Modules\Leave\Contracts\PendingRequests;
use App\Modules\Leave\Http\Controllers\EmployeeRecordController;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveStartDateReview;
use App\Modules\Leave\Support\CompanyPendingRequests;
use App\Modules\Leave\Support\RecordPages;
use App\Modules\Leave\Support\VacationsPendingWork;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Inertia\Support\SessionKey;

mutates(EmployeeRecordController::class, RecordPages::class, VacationsPendingWork::class, CompanyPendingRequests::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme']));
    LeaveSetting::factory()->create(['tenant_id' => $this->tenant->id, 'tracking_since' => '2025-01-01']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $center = WorkCenter::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Planta Apodaca']);
    // Ana got her fifth year (20 days) on 1 June 2025; then RH moved her hire date a year back.
    $this->travelTo('2025-06-01 18:00:00');
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'name' => 'Ana Solís', 'hired_on' => '2020-06-01']);
    resolve(GrantEntitlements::class)->handle();
    $this->ana->update(['hired_on' => '2019-06-01']);
    $this->travelTo('2026-06-01 18:00:00');
    resolve(GrantEntitlements::class)->handle();
    workIn($this->tenant);
    $this->review = LeaveStartDateReview::query()->sole();
});

function anaRecordProps(): array
{
    return test()->actingAs(test()->hr)->get(route('tenant.vacations.employees.show', [test()->tenant, test()->ana]))->assertOk()->inertiaProps();
}

it('shows RH, on the record of the person, the date to confirm and what it does to each period', function (): void {
    expect(anaRecordProps()['startDateReview'])->toBe([
        'id' => $this->review->id,
        'startOn' => '2019-06-01',
        'previousOn' => '2020-06-01',
        'periods' => [
            ['anniversaryOn' => '2025-06-01', 'fromYears' => 5, 'toYears' => 6, 'fromDays' => 20, 'toDays' => 22],
            ['anniversaryOn' => '2026-06-01', 'fromYears' => 7, 'toYears' => 7, 'fromDays' => 22, 'toDays' => 22],
        ],
        'unplaced' => [],
        'canConfirm' => true,
    ]);
});

it('shows nothing once it was confirmed, and lets a viewer see it without confirming it', function (): void {
    $viewer = memberOf($this->tenant, TenantRole::Viewer);

    expect($this->actingAs($viewer)->get(route('tenant.vacations.employees.show', [$this->tenant, $this->ana]))->assertOk()->inertiaProps()['startDateReview']['canConfirm'])->toBeFalse();

    $this->review->update(['confirmed_at' => now(), 'confirmed_by' => $this->hr->id]);

    expect(anaRecordProps()['startDateReview'])->toBeNull();
});

it('confirms the date: the periods take their year, with a toast, and audited', function (): void {
    $this->actingAs($this->hr)->post(route('tenant.vacations.start-date-reviews.confirm', [$this->tenant, $this->review]))
        ->assertRedirect()->assertSessionHas(SessionKey::FLASH_DATA, ['toast' => ['type' => 'success', 'message' => 'Fecha confirmada: reacomodamos 1 periodo.']]);

    expect(LeaveEntitlement::query()->orderBy('anniversary_on')->pluck('years_of_service')->all())->toBe([6, 7])
        ->and(AuditEntry::query()->where('event', 'leave.start_date_confirmed')->sole()->actor_id)->toBe($this->hr->id);
});

it('does not let a viewer confirm, nor anyone confirm the review of another company', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->post(route('tenant.vacations.start-date-reviews.confirm', [$this->tenant, $this->review]))->assertForbidden();

    $other = Tenant::factory()->create();
    $this->actingAs(memberOf($other, TenantRole::Owner))->post(route('tenant.vacations.start-date-reviews.confirm', [$other, $this->review]))->assertNotFound();

    expect($this->review->refresh()->confirmed_at)->toBeNull();
});

it('leaves the review in Pendientes until it is confirmed', function (): void {
    $source = resolve(VacationsPendingWork::class);

    expect($source->count($this->hr))->toBe(1)
        ->and($source->items($this->hr, 10))->toEqual([new PendingItem(
            'vacations',
            'Fecha de ingreso corregida: confirma sus periodos',
            'Ana Solís',
            'Planta Apodaca',
            '2026-06-01',
            null,
            "/admin/acme/vacations/employees/{$this->ana->id}",
            'Revisar',
        )]);

    $this->review->update(['confirmed_at' => now(), 'confirmed_by' => $this->hr->id]);

    expect($source->count($this->hr))->toBe(0)->and($source->items($this->hr, 10))->toBe([]);
});

it('counts for Humi and the panel the corrected dates to confirm: a number, never who', function (): void {
    $requests = resolve(PendingRequests::class);

    expect($requests->startDatesToConfirm())->toBe(1);

    $this->review->update(['confirmed_at' => now(), 'confirmed_by' => $this->hr->id]);
    workIn(Tenant::factory()->create());
    LeaveStartDateReview::factory()->create();

    workIn($this->tenant);
    expect($requests->startDatesToConfirm())->toBe(0);
});
