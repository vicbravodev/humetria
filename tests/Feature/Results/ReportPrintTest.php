<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Models\Area;
use App\Modules\Responses\Models\AnonymousResponse;
use App\Modules\Results\Models\ReportDetails;
use App\Modules\Tenancy\Data\BrandPalette;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Results\Http\Controllers\ReportController::class);

// The printed 7.7 report: a sheet of its own with everything the screen has (summary, foci, domains, areas, the eight incises
// and the annexes), its charts drawn as SVG, with the company's brand and a folio from the audit entry of the printing. The
// minimum per group holds exactly as on screen: an area under it is never named, and with too few questionnaires only the
// incises and the annex are printed.

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme', 'legal_name' => 'Autopartes Acme, S.A. de C.V.', 'rfc' => 'AAC010101AB1']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->evaluation = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'instruments' => ['nom035.guide-iii']]);
    $this->url = route('tenant.campaigns.report.print', [$this->tenant, $this->evaluation->id]);
});

/** Ten questionnaires in two areas of five, and two in an area under the minimum (which hides a second one with it). */
function answeredInAreas(Campaign $evaluation, Tenant $tenant): void
{
    foreach (['Producción' => ['always', 5], 'Calidad' => ['never', 5], 'Pintura' => ['sometimes', 2]] as $name => [$answer, $count]) {
        $area = Area::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);
        AnonymousResponse::factory()->count($count)->create(['campaign_id' => $evaluation->id, 'area_id' => $area->id, 'instrument' => 'nom035.guide-iii', 'answers' => nom035Answers('nom035.guide-iii', $answer)]);
    }
}

it('prints every part of the report in its order, its charts as drawings, and the line for the signature', function (): void {
    answeredInAreas($this->evaluation, $this->tenant);
    ReportDetails::factory()->create(['campaign_id' => $this->evaluation->id, 'tenant_id' => $this->tenant->id, 'conclusions' => 'CONCLUSIONES-DE-RH', 'recommendations' => 'RECOMENDACIONES-DE-RH', 'responsible_name' => 'Dra. Laura Méndez', 'responsible_license' => '12345678']);

    $this->actingAs($this->hr)->get($this->url)->assertOk()
        ->assertViewIs('results.report-print')
        ->assertSeeInOrder([
            'Diagnóstico de factores de riesgo psicosocial', 'NOM-035-STPS-2018 · Guía de referencia III · Numeral 7.7', 'Autopartes Acme, S.A. de C.V. · Planta Norte',
            'Periodo de aplicación', 'Cuestionarios', 'Instrumento', 'Guía III · 72 reactivos', 'Elaboró', 'Dra. Laura Méndez',
            'Resumen ejecutivo', 'Participación', 'En riesgo alto o muy alto', 'Dominio más crítico', 'Calificación final del cuestionario', 'Cada cuadro es un cuestionario', 'Hallazgos clave',
            '1. Dónde actuar primero', 'Área más expuesta', 'Calidad',
            '2. Resultados por categoría y dominio', 'Nulo, bajo o medio', 'Alto o muy alto', 'Escala de 0 a', 'Cada categoría se califica con su propia escala',
            '3. Resultados por área', 'Calidad', '2 áreas protegidas', '7 cuestionarios de áreas con menos de 5 respuestas',
            '4. Informe conforme al numeral 7.7', '7.7 a', 'Datos del centro de trabajo', 'AAC010101AB1', '7.7 d', 'Método', '7.7 f', 'CONCLUSIONES-DE-RH', '7.7 g', 'RECOMENDACIONES-DE-RH', '7.7 h', 'Dra. Laura Méndez · Cédula profesional 12345678',
            'Fecha de emisión: 20 nov 2026', 'Firma',
            'Anexo A. Cuestionarios por nivel de riesgo', 'Calificación final', 'Anexo B. Necesidad de acción por nivel', 'El riesgo resulta despreciable',
            'Resultados agregados y confidenciales. Ningún dato permite identificar a una persona.',
        ])
        ->assertSee('<svg class="waffle"', false)
        ->assertSee('<svg class="bar', false)
        // Pintura is under the minimum and Producción could be told from the rest: neither is named, as on screen.
        ->assertDontSee('Pintura')
        ->assertDontSee('Producción')
        ->assertDontSee('Pasa el cursor')
        ->assertDontSee('Pendiente de capturar')
        ->assertDontSee('style="', false)
        ->assertDontSee('"answers"', false);
});

it('marks what HR has not filled in, as the screen does', function (): void {
    answeredInAreas($this->evaluation, $this->tenant);

    $this->actingAs($this->hr)->get($this->url)->assertOk()
        ->assertSee('Pendiente de capturar')
        ->assertSee('Redacta las conclusiones a partir de los focos de la sección 1.')
        ->assertSee('Responsable de la evaluación');
});

it('prints only the incises and what each level needs when fewer answered than the minimum', function (): void {
    AnonymousResponse::factory()->count(4)->create(['campaign_id' => $this->evaluation->id, 'instrument' => 'nom035.guide-iii', 'answers' => nom035Answers('nom035.guide-iii', 'always')]);

    $this->actingAs($this->hr)->get($this->url)->assertOk()
        ->assertSeeInOrder(['Diagnóstico de factores de riesgo psicosocial', '4. Informe conforme al numeral 7.7', 'Se recibieron 4 cuestionarios: menos de 5, así que no se muestran resultados para no revelar respuestas.', 'Anexo. Necesidad de acción por nivel'])
        ->assertDontSee('Resumen ejecutivo')
        ->assertDontSee('1. Dónde actuar primero')
        ->assertDontSee('Anexo A.')
        ->assertDontSee('<svg class="waffle"', false);
});

it('wears the logo and accent of the company and records the printing, with a folio taken from that record', function (): void {
    Log::spy();
    $this->tenant->update(['logo_path' => 'logos/x/a.png', 'logo_width' => 100, 'logo_height' => 40, 'brand_color' => '#6a1b9a']);

    $response = $this->actingAs($this->hr)->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'results.report_printed')->sole();
    expect($entry->actor_id)->toBe($this->hr->id)->and($entry->metadata)->toEqual(['campaign_id' => $this->evaluation->id])
        ->and((string) $response->getContent())->toMatch('/<img class="logo" src="[^"]*logos\/x\/a\.png"/')->toContain(':root{--primary:'.BrandPalette::from('#6a1b9a')->light.';');
    $response->assertSee('N035-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('results.report_printed', ['campaign_id' => $this->evaluation->id])->once();
});

it('has no printed report for an evaluation still open, a Guía I campaign or another company\'s evaluation', function (Closure $campaign): void {
    $this->actingAs($this->hr)->get(route('tenant.campaigns.report.print', [$this->tenant, $campaign($this->tenant)->id]))->assertNotFound();
    expect(AuditEntry::query()->where('event', 'results.report_printed')->count())->toBe(0);
})->with([
    'open' => fn (Tenant $tenant) => Campaign::factory()->active()->create(['tenant_id' => $tenant->id]),
    'Guía I' => fn (Tenant $tenant) => Campaign::factory()->trauma()->create(['tenant_id' => $tenant->id, 'status' => 'closed', 'closed_at' => now()]),
    'another company' => fn (Tenant $tenant) => Campaign::factory()->closed()->create(),
]);

it('is printed by whoever reads the report and by nobody else', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($this->url)->assertOk();
    $this->actingAs(memberOf($this->tenant, TenantRole::Complaints))->get($this->url)->assertForbidden();
});

it('gives the screen the address of its printed report', function (): void {
    $this->actingAs($this->hr)->get(route('tenant.campaigns.report', [$this->tenant, $this->evaluation->id]))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
});
