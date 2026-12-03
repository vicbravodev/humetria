<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Seating\Models\InternalRegulation;
use App\Modules\Seating\Support\RegulationNotice;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Seating\Http\Controllers\RegulationController::class);

// The printed internal regulation of a center: its notice, where it stands and its four parts, whole and with their line breaks.

beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->other = WorkCenter::factory()->for($this->tenant)->create();
    $this->cora = memberOf($this->tenant, TenantRole::Committee);
    $this->cora->update(['name' => 'Cora Comisión']);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $this->cora->id]);
    $this->url = route('tenant.seating.regulation.print', [$this->tenant, $this->center->id]);
});

it('prints the notice, the steps with their dates and folio, and the four parts whole', function (): void {
    $long = implode("\n", array_map(fn (int $index): string => "Renglón {$index} de los factores.", range(1, 60)));
    InternalRegulation::factory()->distributed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'deposit_folio' => 'DEP-778',
        'parts' => ['risk_factors' => $long, 'pauses' => 'Tres pausas de diez minutos.', 'seat_location' => 'Junto a cada caja.', 'usage_rule' => 'Se usa en cuanto la tarea lo permite.']]);

    $this->actingAs($this->cora)->get($this->url)->assertOk()
        ->assertViewIs('seating.regulation-print')
        ->assertSeeInOrder(['Reglamento interior', 'Planta Norte', RegulationNotice::TEXT, 'Firmado', 'Depositado', 'DEP-778', 'Repartido', 'Factores de riesgo', 'Renglón 1 de los factores.', 'Renglón 60 de los factores.', 'Pausas', 'Tres pausas de diez minutos.', 'Ubicación y disponibilidad de los asientos', 'Junto a cada caja.', 'Norma de uso del asiento', 'Se usa en cuanto la tarea lo permite.'])
        ->assertDontSee('Cora Comisión')
        ->assertDontSee('style="', false);
});

it('records the printing, with a folio taken from that record', function (): void {
    InternalRegulation::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    Log::spy();

    $response = $this->actingAs($this->cora)->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'seating.regulation_printed')->sole();
    expect($entry->actor_id)->toBe($this->cora->id)->and($entry->metadata)->toEqual(['work_center_id' => $this->center->id]);
    $response->assertSee('SIL-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('seating.regulation_printed', ['work_center_id' => $this->center->id])->once();
});

it('is not found without a regulation, for a center the person may not see or of another company, and forbidden to the viewer', function (): void {
    $this->actingAs($this->cora)->get($this->url)->assertNotFound();
    InternalRegulation::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->other->id]);
    $this->actingAs($this->cora)->get(route('tenant.seating.regulation.print', [$this->tenant, $this->other->id]))->assertNotFound();
    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.seating.regulation.print', [$this->tenant, WorkCenter::factory()->create()->id]))->assertNotFound();
    InternalRegulation::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($this->url)->assertForbidden();
    expect(AuditEntry::query()->where('event', 'seating.regulation_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document once there is a regulation', function (): void {
    $screen = route('tenant.seating.regulation.show', [$this->tenant, $this->center->id]);
    $this->actingAs($this->cora)->get($screen)->assertInertia(fn (Assert $page) => $page->where('printUrl', null));

    InternalRegulation::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $this->actingAs($this->cora)->get($screen)->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
});
