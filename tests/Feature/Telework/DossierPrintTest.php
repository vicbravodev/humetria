<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Telework\Enums\DocumentKind;
use App\Modules\Telework\Enums\EquipmentStatus;
use App\Modules\Telework\Enums\NoticeKind;
use App\Modules\Telework\Models\ChecklistAnswer;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Telework\Models\SafetyCommittee;
use App\Modules\Telework\Models\Teleworker;
use App\Modules\Telework\Models\TrainingAttendee;
use App\Modules\Telework\Models\Workplace;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\ChecklistApplicationFactory;
use Database\Factories\Telework\ChecklistFactory;
use Database\Factories\Telework\EquipmentItemFactory;
use Database\Factories\Telework\TeleworkDocumentFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Database\Factories\Telework\TrainingFactory;
use Database\Factories\Telework\WorkerNoticeFactory;
use Database\Factories\Telework\WorkplaceFactory;
use Database\Factories\Telework\WorkplaceReviewFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Telework\Support\Dossier::class, App\Modules\Telework\Http\Controllers\DossierController::class);

// The printed document of the NOM-037 dossier of a center (criterio C-30): every row of table 10.3 with its evidence, the whole
// roster and every workplace, never a page of them. Like the screen it names who generated it, and keeps marital status, phone
// and address for whoever manages NOM-037.

beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    Storage::fake(config()->string('filesystems.telework_files'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Acme Manufactura SA de CV']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->other = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Sur']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->hr->update(['name' => 'Alma Recursos']);
    $this->cora = memberOf($this->tenant, TenantRole::Committee);
    $this->cora->update(['name' => 'Zoe Comisión']);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $this->cora->id]);
    $this->url = route('tenant.telework.dossier.print', [$this->tenant, $this->center->id]);
});

function printedTeleworker(string $name): Teleworker
{
    $employee = EmployeeFactory::new()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->center->id, 'name' => $name, 'job_title' => 'Analista', 'gender' => 'female']);
    $person = TeleworkerFactory::new()->active()->create(['tenant_id' => test()->tenant->id, 'employee_id' => $employee->id]);
    $place = WorkplaceFactory::new()->create(['tenant_id' => test()->tenant->id, 'teleworker_id' => $person->id]);
    WorkplaceReviewFactory::new()->create(['tenant_id' => test()->tenant->id, 'workplace_id' => $place->id, 'notes' => 'Nota de la Comisión.', 'action_plan' => 'PLAN-PRIVADO']);

    return $person;
}

it('prints every row of table 10.3 with its evidence, and every person and workplace', function (): void {
    ChecklistFactory::new()->published()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'version' => 2]);
    SafetyCommittee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'constituted_on' => '2026-01-10']);
    $people = collect(range(1, 40))->map(fn (int $index): Teleworker => printedTeleworker(sprintf('Persona %02d', $index)));
    $ana = $people->first();
    TeleworkDocumentFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'kind' => DocumentKind::Policy, 'covered_items' => ['a', 'b']]);
    EquipmentItemFactory::new()->create(['tenant_id' => $this->tenant->id, 'teleworker_id' => $ana->id, 'status' => EquipmentStatus::Received, 'responded_at' => now(), 'delivered_on' => '2026-02-01']);
    $people->last()->update(['no_equipment_reason' => 'Usa su propio equipo.']);
    $training = TrainingFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'held_on' => '2026-02-20']);
    TrainingAttendee::query()->create(['tenant_id' => $this->tenant->id, 'training_id' => $training->id, 'employee_id' => $ana->employee_id]);
    WorkerNoticeFactory::new()->create(['tenant_id' => $this->tenant->id, 'teleworker_id' => $ana->id, 'kind' => NoticeKind::WorkRisk, 'description' => 'DESCRIPCION-AVISO']);

    $this->actingAs($this->hr)->get($this->url)->assertOk()
        ->assertViewIs('telework.dossier-print')
        ->assertSeeInOrder(['Expediente de NOM-037 para la inspección', 'Planta Norte', 'Acme Manufactura SA de CV', '5.1', 'Listado de personas teletrabajadoras', 'Persona 01', 'Persona 40', 'Nota de la Comisión.', 'Política de Teletrabajo', 'Incisos cubiertos', 'Versión 2', 'Persona 40', 'Usa su propio equipo.', '20 feb 2026', '1 avisos', 'Zoe Comisión'])
        ->assertSee('Las respuestas y las fotos no se imprimen: se consultan en la aplicación.')
        ->assertSee('Alma Recursos')
        ->assertSee('size: letter landscape', false)
        ->assertSee('Estado civil')
        ->assertSee('Representante de la empresa')
        ->assertDontSee('DESCRIPCION-AVISO')
        ->assertDontSee('PLAN-PRIVADO')
        ->assertDontSee('<a ', false)
        ->assertDontSee('style="', false);
});

it('leaves out marital status, phone and address for the Comisión, as the screen does', function (): void {
    printedTeleworker('Ana Ruiz');

    $this->actingAs($this->cora)->get($this->url)->assertOk()
        ->assertSee('Ana Ruiz')
        ->assertDontSee('Estado civil')
        ->assertDontSee('Calle Reforma');
});

it('counts the answers and photos and never prints them', function (): void {
    $checklist = ChecklistFactory::new()->published()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $ana = printedTeleworker('Ana Ruiz');
    $place = Workplace::query()->where('teleworker_id', $ana->id)->firstOrFail();
    $application = ChecklistApplicationFactory::new()->submitted()->create(['tenant_id' => $this->tenant->id, 'workplace_id' => $place->id, 'checklist_id' => $checklist->id, 'special_needs' => 'NECESIDAD-ESPECIAL']);
    ChecklistAnswer::query()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'question_id' => addQuestion($checklist, 1, 'yes')->id, 'answer' => 'no', 'risk_note' => 'RIESGO-PRIVADO']);

    $this->actingAs($this->hr)->get($this->url)->assertOk()
        ->assertSee('1 listas contestadas y 0 fotos.')
        ->assertDontSee('NECESIDAD-ESPECIAL')
        ->assertDontSee('RIESGO-PRIVADO');
});

it('keeps only the rows the center can show when asked, as the screen does', function (): void {
    printedTeleworker('Ana Ruiz');

    $this->actingAs($this->hr)->get($this->url)->assertSee('Falta');
    $this->actingAs($this->hr)->get($this->url.'?ready=1')->assertOk()->assertSee('Listado de personas teletrabajadoras')->assertDontSee('Cuestionario de autoevaluación');
});

it('records the printing, with a folio taken from that record', function (): void {
    Log::spy();

    $response = $this->actingAs($this->cora)->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'telework.dossier_printed')->sole();
    expect($entry->actor_id)->toBe($this->cora->id)->and($entry->metadata)->toEqual(['work_center_id' => $this->center->id]);
    $response->assertSee('N037-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('telework.dossier_printed', ['work_center_id' => $this->center->id])->once();
});

it('is not found for the viewer, another center\'s Comisión and another company, and forbidden without the permission', function (): void {
    $foreign = WorkCenter::factory()->for(Tenant::factory()->create())->create();

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($this->url)->assertNotFound();
    $this->actingAs($this->cora)->get(route('tenant.telework.dossier.print', [$this->tenant, $this->other->id]))->assertNotFound();
    $this->actingAs($this->hr)->get(route('tenant.telework.dossier.print', [$this->tenant, $foreign->id]))->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting))->get($this->url)->assertForbidden();
    expect(AuditEntry::query()->where('event', 'telework.dossier_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document, with the same filter', function (): void {
    $screen = route('tenant.telework.dossier', [$this->tenant, $this->center->id]);

    $this->actingAs($this->hr)->get($screen)->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
    $this->actingAs($this->hr)->get($screen.'?ready=1')->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url.'?ready=1'));
});

it('words on paper, without addressing anyone, what the screen says to the person', function (): void {
    printedTeleworker('Ana Ruiz');

    $this->actingAs($this->hr)->get($this->url)->assertOk()
        ->assertSee('Aún no se sube la Política de Teletrabajo.')
        ->assertSee('Aún no se sube la información sobre los riesgos del Teletrabajo.')
        ->assertSee('Aún no se sube este documento.')
        ->assertSee('Falta registrar la Comisión de seguridad e higiene del centro.')
        ->assertSee('Los exámenes médicos del 5.11 no los cubre Humetría: se llevan por separado.')
        ->assertDontSee('llévalos')
        ->assertDontSee('subes')
        ->assertDontSee('Registra la Comisión');
});
