<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Telework\Enums\DocumentKind;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Telework\Models\TeleworkDocument;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Telework\Http\Controllers\DocumentController::class);

// The printed document of a NOM-037 document written with questions (decisión A3): every section, whole, with its paragraphs.

beforeEach(function (): void {
    $this->travelTo('2026-10-12 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes Demo']);
    workIn($this->tenant);
    $this->north = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Querétaro']);
    $this->south = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas CDMX']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $sections = array_map(fn (int $index): array => ['heading' => "Apartado {$index}", 'text' => "Primer párrafo del apartado {$index}.\n\nSegundo párrafo del apartado {$index}."], range(1, 14));
    $this->document = TeleworkDocument::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->north->id, 'kind' => DocumentKind::Policy, 'path' => null, 'body' => $sections, 'template_version' => 1]);
    $this->url = route('tenant.telework.documents.print', [$this->tenant, $this->document->id]);
});

it('prints every section of the written version, whole', function (): void {
    $this->hr->update(['name' => 'Quien Imprime']);

    $this->actingAs($this->hr)->get($this->url)->assertOk()
        ->assertViewIs('telework.written-document-print')
        ->assertSeeInOrder(['Política de Teletrabajo', 'Planta Querétaro', 'Versión 1 · publicada el 12 oct 2026', 'Apartado 1', 'Primer párrafo del apartado 1.', 'Segundo párrafo del apartado 1.', 'Apartado 14', 'Segundo párrafo del apartado 14.'])
        ->assertDontSee('Quien Imprime')
        ->assertDontSee('style="', false);
});

it('records the printing, with a folio taken from that record', function (): void {
    Log::spy();

    $response = $this->actingAs($this->hr)->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'telework.document_printed')->sole();
    expect($entry->actor_id)->toBe($this->hr->id)->and($entry->metadata)->toEqual(['document_id' => $this->document->id]);
    $response->assertSee('N037-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('telework.document_printed', ['document_id' => $this->document->id])->once();
});

it('is not found for an uploaded PDF, another center\'s Comisión and another company, and forbidden without the permission', function (): void {
    $pdf = TeleworkDocument::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->north->id, 'kind' => DocumentKind::Reversibility]);
    $foreign = TeleworkDocument::factory()->create(['tenant_id' => ($other = Tenant::factory()->create())->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id, 'path' => null, 'body' => [['heading' => 'x', 'text' => 'y']], 'template_version' => 1]);
    $cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->south->id, 'user_id' => $cora->id]);

    $this->actingAs($this->hr)->get(route('tenant.telework.documents.print', [$this->tenant, $pdf->id]))->assertNotFound();
    $this->actingAs($this->hr)->get(route('tenant.telework.documents.print', [$this->tenant, $foreign->id]))->assertNotFound();
    $this->actingAs($cora)->get($this->url)->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting))->get($this->url)->assertForbidden();
    expect(AuditEntry::query()->where('event', 'telework.document_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document', function (): void {
    $this->actingAs($this->hr)->get(route('tenant.telework.documents.file', [$this->tenant, $this->document->id]))
        ->assertInertia(fn (Assert $page) => $page->component('telework/written-document')->where('printUrl', $this->url));
});
