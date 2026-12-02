<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveEntry;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveTermination;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Organization\EmployeeFactory;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * RH's panel on Wednesday 4 November 2026 at noon in Mexico City: Ana's request reached RH because her manager did not answer,
 * Caro's still waits for her manager.
 *
 * @return array{url: string, tenant: Tenant}
 */
function leaveRequestsPanel(): array
{
    test()->travelTo('2026-11-04 18:00:00');
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    LeaveSetting::factory()->create(['tenant_id' => $tenant->id, 'tracking_since' => '2025-01-01']);
    $boss = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'name' => 'Beto Ruiz']);
    $ana = EmployeeFactory::new()->reportingTo($boss)->create(['name' => 'Ana Solís']);
    $caro = EmployeeFactory::new()->reportingTo($boss)->create(['name' => 'Caro Luz']);
    LeaveRequest::factory()->escalated()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'approver_employee_id' => $boss->id]);
    LeaveRequest::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $caro->id, 'approver_employee_id' => $boss->id, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-08', 'working_days' => 2]);

    return ['url' => "{$url}/vacations/requests", 'tenant' => $tenant];
}

it('shows RH what reached them first and lets them see the rest by tab', function (bool $dark, bool $mobile): void {
    $queue = leaveRequestsPanel();

    visitPage('leave/requests', $queue['url'], $dark, $mobile)
        ->assertSee('Solicitudes')
        ->assertSee('Ana Solís')
        ->assertSee('Su jefe (Beto Ruiz) no respondió en 3 días hábiles')
        ->assertDontSee('Caro Luz')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]')
        ->click('nav[aria-label="Estado de las solicitudes"] a:has-text("En espera del jefe")')
        ->assertSee('Caro Luz')
        ->assertDontSee('Ana Solís')
        ->assertNoJavaScriptErrors();
})->with($looks);

it('writes the days of a request short, on one line, so the row of the queue stays low', function (): void {
    $queue = leaveRequestsPanel();

    resizeTo(visit($queue['url'])->assertSee('Ana Solís'), 1440, 900)
        ->assertScript('() => { const cell = document.querySelector("tbody tr td:nth-child(2)"); const range = document.createRange(); range.selectNodeContents(cell); return range.getClientRects().length === 1 && !/ de /.test(cell.textContent); }', true);
});

it('says so when a tab has nothing', function (): void {
    $url = signInToPanel();
    workIn(Tenant::query()->where('slug', 'acme')->firstOrFail());

    visitPage('leave/requests', "{$url}/vacations/requests")
        ->assertSee('No hay solicitudes por atender.')
        ->assertNoJavaScriptErrors();
});

it('searches the queue by name', function (): void {
    $queue = leaveRequestsPanel();

    visitPage('leave/requests', "{$queue['url']}?tab=waiting")
        ->type('input[type=search]', 'zzz')
        ->assertSee('Ninguna solicitud coincide')
        ->assertSee('Quitar filtros')
        ->assertDontSee('Caro Luz');
});

it('lets RH read a request and approve it', function (bool $dark, bool $mobile): void {
    $queue = leaveRequestsPanel();
    $ana = LeaveRequest::query()->whereNotNull('escalated_at')->firstOrFail();
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $queue['tenant']->id, 'employee_id' => $ana->employee_id, 'years_of_service' => 1, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14]);

    visitPage('leave/requests', $queue['url'], $dark, $mobile)
        ->click('tbody button[aria-pressed]:has-text("Ana Solís")')
        ->assertSee('Su jefe (Beto Ruiz) no respondió en 3 días hábiles')
        ->assertSee('Sí le alcanza · le quedarían 5 días')
        ->assertSee('Su equipo esos días')
        ->assertSee('Nadie más de su equipo está fuera')
        ->assertNoJavaScriptErrors()
        ->press('Aprobar')
        ->click('[role=dialog] button:has-text("Sí, aprobar")')
        ->assertSee('Solicitud aprobada.')
        ->assertSee('No hay solicitudes por atender.')
        ->assertNoJavaScriptErrors();
})->with($looks);

it('lets RH reject a request with the reason the person will read', function (): void {
    $queue = leaveRequestsPanel();

    visitPage('leave/requests', $queue['url'])
        ->press('Rechazar')
        ->type('textarea[name=reason]', 'Cierre de mes')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Solicitud rechazada.')
        ->assertSee('No hay solicitudes por atender.');

    expect(LeaveRequest::query()->where('rejection_reason', 'Cierre de mes')->count())->toBe(1);
});

it('lets RH correct a request by cancelling it', function (): void {
    $queue = leaveRequestsPanel();
    visitPage('leave/requests', "{$queue['url']}?tab=waiting")
        ->press('Cancelar solicitud')
        ->click('[role=dialog] button:has-text("Sí, cancelar solicitud")')
        ->assertSee('La solicitud quedó cancelada.');

    expect(LeaveRequest::query()->where('status', 'cancelled')->count())->toBe(1);
});

it('lets RH record vacations for somebody and approve them in the same step', function (bool $dark, bool $mobile): void {
    $queue = leaveRequestsPanel();
    $ana = LeaveRequest::query()->whereNotNull('escalated_at')->firstOrFail();
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $queue['tenant']->id, 'employee_id' => $ana->employee_id, 'years_of_service' => 1, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14]);

    visitPage('leave/requests', "{$queue['url']}?tab=approved", $dark, $mobile)
        ->press('Registrar a nombre de alguien')
        ->click('#record-person')
        ->type('[role="combobox"][aria-controls="record-person-options"]', 'ana')
        ->click('[role="option"]:has-text("Ana Solís")')
        ->assertScript(calendarClosed(), true)
        ->click('#record-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#record-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-03"] button')
        ->type('#record-note', 'Lo pidió por teléfono')
        ->click('#record-approve')
        ->assertNoJavaScriptErrors()
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Solicitud registrada y aprobada a nombre de Ana Solís.')
        ->assertSee('2 días laborables')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    $recorded = LeaveRequest::query()->where('note', 'Lo pidió por teléfono')->sole();

    expect($recorded->status->value)->toBe('approved')
        ->and($recorded->recorded_by)->not->toBeNull()
        ->and($recorded->employee_id)->toBe($ana->employee_id);
})->with($looks);

it('does not offer a viewer to record, answer or correct', function (): void {
    $queue = leaveRequestsPanel();
    $viewer = memberOf($queue['tenant'], TenantRole::Viewer);
    test()->actingAs($viewer);

    visitPage('leave/requests', $queue['url'])
        ->assertSee('Ana Solís')
        ->assertDontSee('Registrar a nombre de alguien')
        ->assertDontSee('Cancelar solicitud')
        ->assertDontSee('Aprobar');
});

it('tells RH that nobody can have been away before they were hired (criterio C-04)', function (): void {
    $queue = leaveRequestsPanel();
    Employee::query()->where('name', 'Ana Solís')->update(['hired_on' => '2026-11-04']);

    visitPage('leave/requests', "{$queue['url']}?tab=approved")
        ->press('Registrar a nombre de alguien')
        ->click('#record-person')
        ->type('[role="combobox"][aria-controls="record-person-options"]', 'ana')
        ->click('[role="option"]:has-text("Ana Solís")')
        ->assertScript(calendarClosed(), true)
        ->click('#record-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-02"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#record-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-03"] button')
        ->press('Registrar solicitud')
        ->assertSee('anteriores al ingreso de la persona')
        // An error under one day does not push the other: both fields stay on the same line.
        ->assertScript('() => document.querySelector("#record-starts-on").getBoundingClientRect().top === document.querySelector("#record-ends-on").getBoundingClientRect().top', true)
        ->screenshot(filename: 'leave-before-hire-panel')
        ->assertNoJavaScriptErrors();
});

it('refuses to cancel days a settled finiquito already paid, saying so (criterio C-07)', function (): void {
    $queue = leaveRequestsPanel();
    $request = LeaveRequest::query()->whereNotNull('escalated_at')->firstOrFail();
    $request->update(['status' => 'approved', 'decided_at' => now(), 'escalated_at' => null, 'escalation_reason' => null]);
    $period = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $queue['tenant']->id, 'employee_id' => $request->employee_id, 'years_of_service' => 1, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14]);
    LeaveEntry::factory()->of($period)->taken(5)->create(['leave_request_id' => $request->id]);
    LeaveTermination::factory()->create(['tenant_id' => $queue['tenant']->id, 'employee_id' => $request->employee_id, 'terminated_on' => '2026-12-31', 'settled_at' => now(), 'settled_by' => User::query()->firstOrFail()->id]);

    visitPage('leave/requests', "{$queue['url']}?tab=approved")
        ->press('Cancelar solicitud')
        ->click('[role=dialog] button:has-text("Sí, cancelar solicitud")')
        ->assertSee('Esta solicitud ya no se puede cancelar.')
        ->screenshot(filename: 'leave-cancel-after-settlement')
        ->assertNoJavaScriptErrors();

    expect($request->fresh()?->status->value)->toBe('approved');
});
