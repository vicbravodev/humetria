<?php

declare(strict_types=1);

use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Models\WorkerCredential;

/*
 * The annual statement of vacations is signed (spec «Firma por documento» §7): a person with a key reads and signs it; once
 * signed, the sheet says its acta instead of the line to sign by hand, and RH reads in the record of the person the level
 * and the folio of each acta, on a phone too.
 */
$looks = ['light' => [false, false], 'dark' => [true, false], 'phone' => [false, true]];

/** Ana's 2026 statement, signed with `$acta` (or not yet), in the company `$tenant`. */
function leaveSignedStatement(Tenant $tenant, bool $signed): array
{
    test()->travelTo('2026-03-16 18:00:00');
    workIn($tenant);
    LeaveSetting::factory()->create(['tenant_id' => $tenant->id, 'tracking_since' => '2025-01-01']);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Lucía Solís Castañeda', 'hired_on' => '2024-03-15']);
    $period = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'years_of_service' => 2, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14, 'premium_percent' => 25]);
    $statement = LeaveStatement::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'leave_entitlement_id' => $period->id, 'issued_at' => '2026-03-15 18:00:00']);
    $acta = null;

    if ($signed) {
        $acta = Signature::factory()->create(['tenant_id' => $tenant->id, 'kind' => 'leave.statement', 'reference' => $statement->id, 'signer_employee_id' => $ana->id, 'signer_name' => $ana->name]);
        $statement->update(['acknowledged_at' => now(), 'signature_id' => $acta->id]);
    }

    return ['ana' => $ana, 'statement' => $statement, 'acta' => $acta];
}

it('offers a person with a key to read and sign the statement, not to confirm it with a tap', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    ['ana' => $ana, 'statement' => $statement] = leaveSignedStatement($tenant, signed: false);
    WorkerCredential::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id]);

    visitPage('leave/portal-statement', "/me/acme/vacations/statements/{$statement->id}", $dark, $mobile, enteringTo($ana->id, 'Constancia de vacaciones'))
        ->assertSee('Leer y firmar')
        ->assertSee('Va a trazar su firma y confirmarla con su llave.')
        ->assertDontSee('Confirmo que recibí esta constancia');
})->with($looks);

it('shows the signed statement with its acta instead of the line to sign by hand', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    ['ana' => $ana, 'statement' => $statement, 'acta' => $acta] = leaveSignedStatement($tenant, signed: true);

    visitPage('leave/portal-statement', "/me/acme/vacations/statements/{$statement->id}", $dark, $mobile, enteringTo($ana->id, 'Constancia de vacaciones'))
        ->assertSee('Firmada por Ana Lucía Solís Castañeda el 16 de marzo de 2026 · Acta '.SignatureFolio::of($acta))
        ->assertSee('Ver mi acta')
        ->assertDontSee('Nombre y firma de quien recibe');
})->with($looks);

it('says in the record of the person, on a phone too, how each statement was signed, without clipping the folio', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    ['ana' => $ana, 'acta' => $acta] = leaveSignedStatement(Tenant::query()->where('slug', 'acme')->firstOrFail(), signed: true);

    $page = visitPage('leave/employee', "{$url}/vacations/employees/{$ana->id}", $dark, $mobile)
        ->click('[role=tab]:has-text("Constancias")')
        ->assertSee('Firmado con su llave · folio '.SignatureFolio::of($acta))
        ->assertSee('Ver el acta');

    // No badge is cut inside itself nor sticks out of its row.
    expect($page->script("() => [...document.querySelectorAll('[data-slot=badge]')].every((badge) => badge.scrollWidth <= badge.clientWidth)"))->toBeTrue()
        ->and($page->script("() => [...document.querySelectorAll('li [data-slot=badge]')].every((badge) => { const row = badge.closest('li').getBoundingClientRect(); const box = badge.getBoundingClientRect(); return box.left >= row.left && box.right <= row.right; })"))->toBeTrue()
        ->and($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
})->with($looks);
