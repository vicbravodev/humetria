<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Disclosure\Models\Acknowledgment;
use App\Modules\Disclosure\Models\DisseminationRecord;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial', 'legal_name' => 'Acme Industrial S.A. de C.V.']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    workIn($this->tenant);
});

function dossierPrintUrl(object $test, string $query = ''): string
{
    return route('tenant.disclosure.dossier.print', [$test->tenant, $test->plant->id]).$query;
}

it('prints every physical means of the center, past the hundred the screen shows', function (): void {
    DisseminationRecord::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'done_on' => '2026-01-01', 'note' => 'El primer cartel', 'recorded_by' => $this->hr->id]);
    DisseminationRecord::factory()->count(100)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'done_on' => '2026-10-01', 'recorded_by' => $this->hr->id]);

    $this->actingAs($this->hr)->get(dossierPrintUrl($this))->assertOk()
        ->assertViewIs('disclosure.dossier-print')
        ->assertSeeInOrder(['Expediente de difusión', 'Planta Norte', 'Medios físicos de difusión', 'El primer cartel', 'Representante de la empresa'])
        ->assertSee('no certifica el cumplimiento')
        ->assertSee('Hecho con Humetría')
        ->assertDontSee('style="', false);
});

it('names no person: neither who printed it, nor who recorded a means, nor who confirmed the policy', function (): void {
    $this->hr->update(['name' => 'Quien Imprime']);
    DisseminationRecord::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'recorded_by' => User::factory()->create(['name' => 'Quien Registra'])->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Quien Confirma']);
    Acknowledgment::factory()->portal()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $employee->id]);

    $this->actingAs($this->hr)->get(dossierPrintUrl($this))->assertOk()->assertDontSee('Quien Imprime')->assertDontSee('Quien Registra')->assertDontSee('Quien Confirma');
});

it('records the printing, with a folio taken from that record', function (): void {
    Log::spy();

    $response = $this->actingAs($this->hr)->get(dossierPrintUrl($this))->assertOk();

    $entry = AuditEntry::query()->where('event', 'disclosure.dossier_printed')->sole();
    expect($entry->metadata)->toBe(['work_center_id' => $this->plant->id]);
    $response->assertSee('DIF-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('disclosure.dossier_printed', ['work_center_id' => $this->plant->id])->once();
});

it('keeps only what the center meets when asked, as the screen does', function (): void {
    $this->actingAs($this->hr)->get(dossierPrintUrl($this))->assertSee('Falta');
    $this->actingAs($this->hr)->get(dossierPrintUrl($this, '?ready=1'))->assertDontSee('Falta');
});

it('is not found for a center of another company and forbidden without the permission', function (): void {
    $foreign = WorkCenter::factory()->for(Tenant::factory()->create(['slug' => 'otra']))->create();

    $this->actingAs($this->hr)->get(route('tenant.disclosure.dossier.print', [$this->tenant, $foreign->id]))->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(dossierPrintUrl($this))->assertForbidden();
    expect(AuditEntry::query()->where('event', 'disclosure.dossier_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document, with the same filter', function (): void {
    $screen = route('tenant.disclosure.dossier', [$this->tenant, $this->plant->id]);

    $this->actingAs($this->hr)->get($screen)->assertInertia(fn (Assert $page) => $page->where('printUrl', dossierPrintUrl($this)));
    $this->actingAs($this->hr)->get($screen.'?ready=1')->assertInertia(fn (Assert $page) => $page->where('printUrl', dossierPrintUrl($this, '?ready=1')));
});
