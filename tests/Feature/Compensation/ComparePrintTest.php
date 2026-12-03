<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Compensation\Models\GradeSalary;
use App\Modules\Compensation\Models\Scenario;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Compensation\Http\Controllers\ScenarioComparisonController::class);

// The printed comparison of scenarios: a landscape sheet with every scenario from the cheapest, the distance to negotiate, how the
// cost moves and every concept of the first year, with the company's brand and a folio from the audit entry of the printing.

beforeEach(function (): void {
    $this->travelTo('2026-11-04 10:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    $this->owner = memberOf($this->tenant, TenantRole::Owner);
    workIn($this->tenant);
    $grade = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 50_000, 'effective_from' => '2026-01-01']);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'job_grade_id' => $grade->id, 'hired_on' => '2025-01-01', 'staff_group' => 'unionized', 'state' => 'JAL', 'employee_number' => 'E-001', 'name' => 'Persona Secreta']);
    $this->a = Scenario::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'A: cinco por ciento', 'retroactive_months' => 0, 'group_changes' => ['unionized' => 500, 'trusted' => null]]);
    $this->b = Scenario::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'B: seis por ciento', 'retroactive_months' => 2, 'group_changes' => ['unionized' => 600, 'trusted' => null]]);
    $this->url = route('tenant.compensation.scenarios.compare.print', [$this->tenant, 'ids' => [$this->b->id, $this->a->id]]);
});

it('prints every scenario from the cheapest, the distance to negotiate, how it moves and every concept, on a landscape sheet', function (): void {
    $this->actingAs($this->owner)->get($this->url)->assertOk()
        ->assertViewIs('compensation.compare-print')
        ->assertSeeInOrder(['Comparación de escenarios', 'Ordenados del más barato al más caro',
            'A: cinco por ciento', 'sin retroactivo', 'Primer año', 'Al año, al arranque',
            'B: seis por ciento', '2 meses de retroactivo', 'sobre la más baja',
            'La distancia a negociar', 'Entre «A: cinco por ciento» y «B: seis por ciento» hay', 'el primer año',
            'Cómo se mueve', '1 punto a sindicalizados', '1 mes de retroactivo',
            'Primer año por concepto (MXN)', 'Concepto', 'Diferencia (MXN)', 'Salario', '$9,125.00', '$12,775.00', '+$3,650.00',
            'Costo del primer año', 'Datos agregados. Ningún monto identifica a una persona.'])
        ->assertSee('size: letter landscape', false)
        ->assertSee('Acme Industrial')
        ->assertDontSee('Persona Secreta')
        ->assertDontSee('Probar un punto medio')
        ->assertDontSee('style="', false);
});

it('speaks to nobody in particular on paper', function (): void {
    expect(informalWords((string) $this->actingAs($this->owner)->get($this->url)->assertOk()->getContent()))->toBe([]);
});

it('records the printing with the scenarios compared, with a folio taken from that record', function (): void {
    Log::spy();

    $response = $this->actingAs($this->owner)->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'compensation.comparison_printed')->sole();
    expect($entry->actor_id)->toBe($this->owner->id)->and($entry->metadata)->toEqual(['scenario_ids' => [$this->b->id, $this->a->id]]);
    $response->assertSee('CMP-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('compensation.comparison_printed', ['scenario_ids' => [$this->b->id, $this->a->id]])->once();
});

it('asks for two to four scenarios of the company and of the kind of its pages, as the screen', function (): void {
    $foreign = Scenario::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->actingAs($this->owner)->get(route('tenant.compensation.scenarios.compare.print', [$this->tenant, 'ids' => [$this->a->id]]))->assertRedirect();
    $this->actingAs($this->owner)->get(route('tenant.compensation.scenarios.compare.print', [$this->tenant, 'ids' => [$this->a->id, $foreign->id]]))->assertNotFound();
    $this->actingAs($this->owner)->get(route('tenant.compensation.quick.compare.print', [$this->tenant, 'ids' => [$this->a->id, $this->b->id]]))->assertNotFound();
    expect(AuditEntry::query()->where('event', 'compensation.comparison_printed')->count())->toBe(0);
});

it('is forbidden to whoever does not view compensation', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Committee))->get($this->url)->assertForbidden();
});

it('gives the screen the address of its printed comparison, with the same scenarios', function (): void {
    $this->actingAs($this->owner)->get(route('tenant.compensation.scenarios.compare', [$this->tenant, 'ids' => [$this->b->id, $this->a->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
});
