<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Disclosure\Models\DocumentCenter;
use App\Modules\Disclosure\Models\ResultPublication;
use App\Modules\Organization\Models\Employee;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Tenancy\Support\Nom035Dossier::class);

// The printed document of the NOM-035 dossier of a center: a sheet of its own, apart from the screen, with the six rows of the
// inspection table, their state, detail, datum and the name of the evidence that backs each one. It names no person.

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-04 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficina', 'street' => 'Av. Reforma', 'exterior_number' => '100']);
    staffOf($this->tenant, $this->center, 30);
    $this->closed = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'closed_at' => '2026-11-02 18:00:00']);
});

function nom035DossierPrintUrl(array $query = [], ?WorkCenter $center = null): string
{
    return route('tenant.nom035.dossier.print', [test()->tenant, ($center ?? test()->center)->id, ...$query]);
}

it('prints the six rows of the inspection table with their state, detail and evidence, and the note in full', function (): void {
    DocumentCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    $this->get(nom035DossierPrintUrl())->assertOk()
        ->assertViewIs('tenancy.nom035-dossier-print')
        ->assertSeeInOrder(['Expediente NOM-035', 'Oficina', 'Av. Reforma', '5.1', 'Política de prevención por escrito', '7.1 y 7.9', 'Cerrada el 2 nov 2026: contestaron 0 de 0', 'Resultados de la evaluación', '5.5 y 5.8 c', '7.8', '8.3 a 8.5', 'No aplica', '7.7'])
        ->assertSee('Expediente de difusión')
        ->assertSee('Incluye lo que el centro tiene y lo que falta, marcado como pendiente.')
        ->assertSee('Es un orden de lo registrado en Humetría, no una constancia de cumplimiento ante la autoridad.')
        ->assertSee('Representante de la empresa')
        ->assertSee('Hecho con Humetría')
        ->assertSee('Aún no se comparten los resultados de la última evaluación')
        ->assertSee('Los resultados no piden un programa')
        ->assertDontSee('Lo tienes')
        ->assertDontSee('Tus resultados')
        ->assertDontSee('compartes')
        ->assertDontSee('<a ', false)
        ->assertDontSee('style="', false);
});

it('words on paper, without addressing anyone, the detail the screen says to the person', function (): void {
    ResultPublication::factory()->create(['tenant_id' => $this->tenant->id, 'campaign_id' => $this->closed->id]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    $this->get(nom035DossierPrintUrl())->assertOk()
        ->assertSee('Los resultados ya están publicados, pero las personas aún no pueden verlos: falta activar su página o registrar un medio físico')
        ->assertDontSee('publicaste');
});

it('words on paper, without addressing anyone, that a center grew past its guides', function (): void {
    $grown = WorkCenter::factory()->for($this->tenant)->create();
    staffOf($this->tenant, $grown, 16);
    Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $grown->id, 'instruments' => ['nom035.guide-i'], 'closed_at' => '2026-11-02 18:00:00']);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    $this->get(nom035DossierPrintUrl(center: $grown))->assertOk()
        ->assertSee('El centro creció: hoy le toca la Guía')
        ->assertDontSee('Tu centro');
});

it('keeps only what the center can show when asked, as the screen does', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    $this->get(nom035DossierPrintUrl())->assertSee('Falta');
    $this->get(nom035DossierPrintUrl(['ready' => 1]))->assertOk()
        ->assertSee('Solo incluye lo que el centro puede mostrar; lo que falta no aparece.')
        ->assertDontSee('Política de prevención por escrito')
        ->assertDontSee('Falta');
});

it('names no person: neither who printed it nor who waits for a clinical assessment', function (): void {
    $hr = memberOf($this->tenant, TenantRole::Hr);
    $hr->update(['name' => 'Quien Imprime']);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Quien Espera']);
    TraumaScreening::factory()->create(['campaign_id' => $this->closed->id, 'requires_clinical_assessment' => true, 'employee_id' => $employee->id]);

    $this->actingAs($hr)->get(nom035DossierPrintUrl())->assertOk()
        ->assertSee('1 persona espera valoración clínica')
        ->assertDontSee('Quien Imprime')
        ->assertDontSee('Quien Espera');
});

it('records the printing, with a folio taken from that record', function (): void {
    Log::spy();
    $this->actingAs($hr = memberOf($this->tenant, TenantRole::Hr));

    $response = $this->get(nom035DossierPrintUrl(['ready' => 1]))->assertOk();

    $entry = AuditEntry::query()->where('event', 'nom035.dossier_printed')->sole();
    expect($entry->actor_id)->toBe($hr->id)->and($entry->metadata)->toEqual(['work_center_id' => $this->center->id, 'ready_only' => true]);
    $response->assertSee('N035-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('nom035.dossier_printed', ['work_center_id' => $this->center->id, 'ready_only' => true])->once();
});

it('is not found for a center of another company or archived, and forbidden without the permission of the route', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
    $this->get(nom035DossierPrintUrl(center: WorkCenter::factory()->create()))->assertNotFound();
    $this->get(nom035DossierPrintUrl(center: WorkCenter::factory()->for($this->tenant)->archived()->create()))->assertNotFound();

    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting))->get(nom035DossierPrintUrl())->assertForbidden();
    expect(AuditEntry::query()->where('event', 'nom035.dossier_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document, with the same filter', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    $this->get(route('tenant.nom035.dossier', [$this->tenant, $this->center->id]))->assertInertia(fn (Assert $page) => $page->where('printUrl', nom035DossierPrintUrl()));
    $this->get(route('tenant.nom035.dossier', [$this->tenant, $this->center->id, 'ready' => 1]))->assertInertia(fn (Assert $page) => $page->where('printUrl', nom035DossierPrintUrl(['ready' => 1])));
});
