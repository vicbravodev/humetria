<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Instruments\Data\RiskLevel;
use App\Modules\Organization\Models\Employee;
use App\Modules\Seating\Models\InternalRegulation;
use App\Modules\Seating\Models\MedicalReferral;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\Seat;
use App\Modules\Seating\Models\SeatingDocument;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Seating\Support\Dossier::class, App\Modules\Seating\Http\Controllers\DossierController::class);

// The printed document of the Ley Silla dossier of a center: a sheet of its own with every requirement, the levels without names,
// the documents, what stays in the application as counts, and the note on the fine. Like the screen, it says who generated it.

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-02 17:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Acme Manufactura SA de CV']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->other = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Sur']);
    $this->where = ['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id];
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->cora = memberOf($this->tenant, TenantRole::Committee);
    $this->cora->update(['name' => 'Cora Comisión']);
    CommitteeAssignment::factory()->create($this->where + ['user_id' => $this->cora->id]);
    $this->url = route('tenant.seating.dossier.print', [$this->tenant, $this->center->id]);
});

it('prints every requirement with its lines and dates, the levels, the documents, the counts and the fine note in full', function (): void {
    InternalRegulation::factory()->distributed()->create($this->where);
    foreach (range(1, 30) as $index) {
        SeatingDocument::factory()->create($this->where + ['kind' => 'diagnosis_program', 'title' => "Documento {$index}", 'document_on' => '2026-09-15', 'incisos' => ['B']]);
    }

    $this->actingAs($this->cora)->get($this->url)->assertOk()
        ->assertViewIs('seating.dossier-print')
        ->assertSeeInOrder(['Expediente de Ley Silla para la inspección', 'Planta Norte', 'Acme Manufactura SA de CV', 'Firma de la comisión mixta', 'Niveles de riesgo de las personas evaluadas', 'Documento 1', 'Documento 30', 'Solo dentro de la aplicación', 'Evaluaciones por persona', 'no fija una multa propia'])
        ->assertSee('15 sep 2026')
        ->assertSee('Esto no se imprime porque el expediente puede salir del sistema: se consulta en Humetría.')
        ->assertSee('Este expediente cuenta lo registrado en Humetría: no afirma qué multa aplicaría la autoridad.')
        ->assertSee('Cora Comisión')
        ->assertSee('Representante de la empresa')
        ->assertDontSee('<a ', false)
        ->assertDontSee('style="', false);
});

it('carries no name of an assessed person, no photo and no clinical note', function (): void {
    $position = StandingPosition::factory()->nearby()->create($this->where);
    $person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Ana Evaluada']);
    PositionAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'position_id' => $position->id]);
    RiskAssessment::factory()->signed()->create($this->where + ['employee_id' => $person->id, 'position_id' => $position->id, 'level' => RiskLevel::High, 'total' => 10, 'other_aspects' => 'OTROS-ASPECTOS-PRIVADOS',
        'scores' => array_fill_keys(['standing_time', 'posture_change', 'surface', 'footwear', 'movement_space', 'discomfort', 'pauses'], 2)]);
    Seat::factory()->create($this->where + ['photo_path' => 'seats/FOTO-PRIVADA.jpg']);
    MedicalReferral::factory()->create($this->where + ['employee_id' => $person->id, 'note' => 'NOTA-CLINICA']);

    $this->actingAs($this->hr)->get($this->url)->assertOk()
        ->assertSee('Alto 1')
        ->assertDontSee('Ana Evaluada')->assertDontSee('OTROS-ASPECTOS-PRIVADOS')->assertDontSee('FOTO-PRIVADA')->assertDontSee('NOTA-CLINICA');
});

it('keeps only what the center can show when asked, as the screen does', function (): void {
    $this->actingAs($this->hr)->get($this->url)->assertSee('Falta');
    $this->actingAs($this->hr)->get($this->url.'?ready=1')->assertOk()->assertDontSee('Falta');
});

it('records the printing, with a folio taken from that record', function (): void {
    Log::spy();

    $response = $this->actingAs($this->hr)->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'seating.dossier_printed')->sole();
    expect($entry->actor_id)->toBe($this->hr->id)->and($entry->metadata)->toEqual(['work_center_id' => $this->center->id]);
    $response->assertSee('SIL-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('seating.dossier_printed', ['work_center_id' => $this->center->id])->once();
});

it('is forbidden to the viewer and not found for a center the person may not see or of another company', function (): void {
    $foreign = WorkCenter::factory()->for(Tenant::factory()->create(['slug' => 'other']))->create();

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($this->url)->assertForbidden();
    $this->actingAs($this->cora)->get(route('tenant.seating.dossier.print', [$this->tenant, $this->other->id]))->assertNotFound();
    $this->actingAs($this->hr)->get(route('tenant.seating.dossier.print', [$this->tenant, $foreign->id]))->assertNotFound();
    expect(AuditEntry::query()->where('event', 'seating.dossier_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document, with the same filter', function (): void {
    $screen = route('tenant.seating.dossier', [$this->tenant, $this->center->id]);

    $this->actingAs($this->hr)->get($screen)->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
    $this->actingAs($this->hr)->get($screen.'?ready=1')->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url.'?ready=1'));
});
