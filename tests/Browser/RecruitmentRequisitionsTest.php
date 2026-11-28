<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Recruitment\RequisitionFactory;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** The company has a requisition of Martha waiting six days; returns it. */
function waitingRequisitionForBrowser(): Requisition
{
    signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $center = WorkCenter::factory()->create(['tenant_id' => $tenant->id, 'name' => 'CEDIS Escobedo']);
    $martha = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Martha Ríos Cantú', 'work_center_id' => $center->id]);

    return RequisitionFactory::new()->createOne([
        'tenant_id' => $tenant->id, 'requested_by_employee_id' => $martha->id, 'work_center_id' => $center->id,
        'job_title' => 'Auxiliar de almacén', 'area' => 'Almacén', 'openings_count' => 2,
        'salary_min_cents' => 1_050_000, 'salary_max_cents' => 1_200_000, 'salary_unit' => 'MONTH',
        'created_at' => now()->subDays(6),
    ]);
}

it('lists the requisitions waiting for RH with their answer', function (bool $dark, bool $mobile): void {
    waitingRequisitionForBrowser();

    visitPage('recruitment/requisitions', '/admin/acme/recruitment/requisitions', $dark, $mobile)
        ->assertSee('Auxiliar de almacén')
        ->assertSee('CEDIS Escobedo · Almacén · 2 plazas')
        ->assertSee('Martha Ríos Cantú')
        ->assertSee('$10,500 a $12,000 al mes')
        ->assertSee('Hace 6 días')
        ->assertSee('Aprobar')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('says what to do when nothing waits', function (): void {
    signInToPanel();

    visitPage('recruitment/requisitions', '/admin/acme/recruitment/requisitions')
        ->assertSee('Nada por aprobar')
        ->assertNoJavaScriptErrors();
});

it('rejects a requisition with its reason', function (): void {
    $requisition = waitingRequisitionForBrowser();

    visitPage('recruitment/requisitions', '/admin/acme/recruitment/requisitions')
        ->click('Rechazar')
        ->assertSee('¿Rechazar la requisición de Auxiliar de almacén?')
        ->fill('note', 'Se cubre con la agencia este año.')
        ->click('Rechazar requisición')
        ->assertSee('Requisición rechazada.')
        ->assertNoJavaScriptErrors();

    workIn(Tenant::query()->where('slug', 'acme')->firstOrFail());
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Rejected);
});
