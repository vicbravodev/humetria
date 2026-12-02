<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Compensation\Models\GradeSalary;
use App\Modules\Compensation\Models\Scenario;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Tenancy\Data\BrandPalette;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Compensation\Http\Controllers\ReportController::class);

// The printed report of a scenario: a sheet of its own with everything the screen has, in its order and open (the detail that
// folds on screen is printed whole), its charts drawn as SVG, with the company's brand and a folio from the audit entry.

beforeEach(function (): void {
    $this->travelTo('2026-11-04 10:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    $this->owner = memberOf($this->tenant, TenantRole::Owner);
    workIn($this->tenant);
    $area = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Producción']);
    $grade = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Operador', 'level' => 'A']);
    $senior = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Supervisor', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 50_000, 'effective_from' => '2026-01-01']);
    GradeSalary::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => $senior->id, 'daily_salary_cents' => 90_000, 'effective_from' => '2026-01-01']);
    foreach (range(1, 9) as $number) {
        Employee::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => $number > 6 ? $senior->id : $grade->id, 'area_id' => $area->id, 'hired_on' => '2006-01-01', 'staff_group' => 'unionized', 'state' => 'JAL', 'employee_number' => "E-00{$number}", 'name' => 'Persona Secreta']);
    }
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => null, 'hired_on' => null, 'employee_number' => 'E-900']);
    $this->scenario = Scenario::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Revisión 2027', 'effective_on' => '2027-01-01', 'retroactive_months' => 2, 'horizon_years' => 3, 'default_state' => 'JAL', 'group_changes' => ['unionized' => 500, 'trusted' => null]]);
    Scenario::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Revisión 2027 · 6 %', 'group_changes' => ['unionized' => 600, 'trusted' => null]]);
    $this->url = route('tenant.compensation.scenarios.report.print', [$this->tenant, $this->scenario->id]);
});

it('prints every part of the report in its order, with the detail that folds on screen open and its charts as drawings', function (): void {
    $this->actingAs($this->owner)->get($this->url)->assertOk()
        ->assertViewIs('compensation.report-print')
        ->assertSeeInOrder([
            'Revisión 2027', 'Reporte de impacto · Compensación', 'Acme Industrial · desde el 1 de enero de 2027 · 5 % sindicalizados y confianza · 2 meses de retroactivo',
            'Lo que cuesta este aumento', 'Este aumento cuesta', 'Cuesta el primer año', 'Sube la nómina', 'Por persona al mes', 'de aumento cuesta', 'El número tiene 1 salvedad que lo puede mover',
            '1. De dónde sale el costo', 'Salario', 'Primer año', 'Las cuotas del IMSS incluyen',
            '2. El cálculo paso a paso', 'Aumento salarial', 'Prestaciones vinculadas', 'Cuotas patronales adicionales', 'Costo integral', 'Total de la plantilla', 'Costo del primer año',
            '3. Quién recibe el aumento', 'Sindicalizados · 5 %', 'Supervisor · A', 'Operador · A', 'Escala común de', 'Para la negociación', 'Un monto fijo reparte distinto',
            '4. Frente a otros niveles y otras propuestas', 'Si el aumento fuera distinto', '(esta)', 'Cada punto de aumento al salario cuesta', 'Otras propuestas', 'Revisión 2027 · 6 %',
            '5. Los próximos años', 'En 3 años', '% al año',
            '6. Qué más evaluar', 'Compresión salarial', 'Productividad',
            '7. Supuestos y salvedades', 'para que el número sea exacto', 'Tasas y valores del año.', 'Redondeo.', 'Lo que no se calcula.', 'Fijado el',
            '8. Anexo: detalle por concepto', 'Concepto', 'Con retroactivo (MXN)', 'Total', '9 de 10 personas costeadas.',
            '9 de 10 personas costeadas', '1 persona queda fuera', 'E-900',
            'Mes a mes del primer año', 'Proyección a 3 años', 'Dónde pesa', 'Por área', 'Producción', 'Por categoría y nivel', 'Por grupo', 'Prima de antigüedad', 'Cuánto vale un punto',
            'Datos agregados. Ningún monto identifica a una persona.',
        ])
        ->assertSee('<svg class="waterfall"', false)
        ->assertSee('<svg class="columns"', false)
        ->assertSee('Importes en pesos mexicanos (MXN).')
        ->assertDontSee('Pasa el cursor')
        ->assertDontSee('Probar un monto fijo')
        ->assertDontSee('Ver la comparación completa')
        ->assertDontSee('Cambiar supuestos')
        ->assertDontSee('Valor para la persona')
        ->assertDontSee('Persona Secreta')
        ->assertDontSee('E-001')
        ->assertDontSee('style="', false);
});

it('speaks to nobody in particular on paper, the sources of the platform\'s assumptions included, while the screen keeps its words', function (): void {
    $average = Scenario::factory()->average()->create(['tenant_id' => $this->tenant->id, 'name' => 'Plantilla promedio']);
    $roster = $this->actingAs($this->owner)->get($this->url)->assertOk();
    $quick = $this->actingAs($this->owner)->get(route('tenant.compensation.quick.report.print', [$this->tenant, $average->id]))->assertOk()
        ->assertSee('Riesgo de trabajo con la prima media de clase I.')
        ->assertSee('Así se puede comprobar cada cifra.');

    expect(informalWords((string) $roster->getContent()))->toBe([])
        ->and(informalWords((string) $quick->getContent()))->toBe([]);
    $roster->assertSee('Conviene capturar la de la empresa.')->assertSee('conviene capturar el de la empresa.')->assertSee('Si se captura, es un aumento más');

    $this->actingAs($this->owner)->get(route('tenant.compensation.scenarios.report', [$this->tenant, $this->scenario->id]))
        ->assertInertia(fn (Assert $page) => $page->where('assumptions', fn ($rows): bool => collect($rows)->contains('source', App\Modules\Compensation\Enums\AssumptionKey::Turnover->defaultSource())));
});

it('prints the worker gross against the company cost in a union\'s account, as its screen does', function (): void {
    $this->tenant->update(['type' => 'union']);

    $this->actingAs($this->owner)->get($this->url)->assertOk()
        ->assertSee('Reporte de impacto · Propuesta del sindicato')
        ->assertSee('Valor para la persona y costo para la empresa')
        ->assertSee('agremiados');
});

it('wears the logo and accent of the company and records the printing, with a folio taken from that record', function (): void {
    Log::spy();
    $this->tenant->update(['logo_path' => 'logos/x/a.png', 'logo_width' => 100, 'logo_height' => 40, 'brand_color' => '#6a1b9a']);

    $response = $this->actingAs($this->owner)->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'compensation.report_printed')->sole();
    expect($entry->actor_id)->toBe($this->owner->id)->and($entry->metadata)->toEqual(['scenario_id' => $this->scenario->id])
        ->and((string) $response->getContent())->toMatch('/<img class="logo" src="[^"]*logos\/x\/a\.png"/')->toContain(':root{--primary:'.BrandPalette::from('#6a1b9a')->light.';');
    $response->assertSee('CMP-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('compensation.report_printed', ['scenario_id' => $this->scenario->id])->once();
});

it('is printed by whoever views compensation, for the scenarios of the account only, at the pages of its kind', function (): void {
    $foreign = Scenario::factory()->create();

    $this->actingAs($this->owner)->get(route('tenant.compensation.scenarios.report.print', [$this->tenant, $foreign->id]))->assertNotFound();
    $this->actingAs($this->owner)->get(route('tenant.compensation.quick.report.print', [$this->tenant, $this->scenario->id]))->assertRedirect($this->url);
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($this->url)->assertForbidden();
    expect(AuditEntry::query()->where('event', 'compensation.report_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed report', function (): void {
    $this->actingAs($this->owner)->get(route('tenant.compensation.scenarios.report', [$this->tenant, $this->scenario->id]))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
});
