<?php

declare(strict_types=1);

use App\Modules\Compensation\Models\Benefit;
use App\Modules\Compensation\Models\GradeSalary;
use App\Modules\Compensation\Models\ReportShare;
use App\Modules\Compensation\Models\SalaryOverride;
use App\Modules\Compensation\Models\Scenario;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\File;

/** The scenario of the report tests: two people costed, one left out, a 5 % raise with two months of retroactivity. */
function reportScenario(Tenant $tenant): Scenario
{
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    foreach (['E-001', 'E-002'] as $number) {
        Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2006-03-15', 'staff_group' => 'unionized', 'state' => 'JAL', 'employee_number' => $number]);
    }
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => null, 'hired_on' => null, 'employee_number' => 'E-900']);

    return Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027', 'effective_on' => '2027-01-01', 'retroactive_months' => 2, 'group_changes' => ['unionized' => 500, 'trusted' => null]]);
}

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

/** A CSV on disk for the browser to upload, in a folder of this process that is deleted after each test. */
function salaryCsvOnDisk(string $content): string
{
    $path = storage_path('framework/testing/salaries-'.getmypid().'/'.uniqid().'.csv');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, $content);

    return $path;
}

afterEach(function (): void {
    File::deleteDirectory(storage_path('framework/testing/salaries-'.getmypid()));
});

it('shows Compensación of a company with its next step', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('compensation/index', "{$url}/compensation", $dark, $mobile)
        ->assertSee('Compensación')
        ->assertSee('Cargar el padrón');
})->with($looks);

it('shows Compensación as the start of a union', function (bool $dark, bool $mobile): void {
    $union = Tenant::factory()->union()->create(['slug' => 'sindicato']);
    $this->actingAs(ownerOf($union));

    visitPage('compensation/index', '/admin/sindicato', $dark, $mobile)
        ->assertSee('Compensación')
        ->assertSee('Antes de costear, 3 pasos')
        ->assertSee('Cargar el padrón')
        ->assertSee('La empresa no ve tus datos ni tus propuestas.')
        // The first step keeps its text whole: on a phone its button goes under the text, not squeezed beside it.
        ->assertScript('() => { const step = document.querySelector("[aria-labelledby=first-steps] li"); return step.querySelector("span.font-semibold:not([aria-hidden])").getBoundingClientRect().width > step.getBoundingClientRect().width / 2; }', true);
})->with($looks);

it('shows a union its own proposals, with what the company pays today', function (): void {
    $union = Tenant::factory()->union()->create(['slug' => 'sindicato']);
    $this->actingAs(ownerOf($union));
    $operator = JobGrade::factory()->create(['tenant_id' => $union->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $union->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    Employee::factory()->create(['tenant_id' => $union->id, 'work_center_id' => null, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'employee_number' => 'E-001']);
    Scenario::factory()->create(['tenant_id' => $union->id, 'name' => 'Propuesta del sindicato · 8 %', 'group_changes' => ['unionized' => 800, 'trusted' => null]]);

    visitPage('compensation/index', '/admin/sindicato/compensation')
        ->assertSee('Tus propuestas')
        ->assertSee('Hoy la empresa paga')
        ->assertSee('1 agremiado')
        ->assertSee('Propuesta del sindicato · 8 %');
});

it('shows the catalog of benefits with the base ones and the risk premium', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('compensation/benefits', "{$url}/compensation/benefits", $dark, $mobile)
        ->assertSee('Prestaciones')
        ->assertSee('Aguinaldo')
        ->assertSee('Prima de riesgo de trabajo');
})->with($looks);

it('shows the tabulator with the salary of each category and level', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 52465, 'effective_from' => '2020-01-01']);
    JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Técnico', 'level' => 'B']);

    visitPage('compensation/tabulator', "{$url}/compensation/tabulator", $dark, $mobile)
        ->assertSee('Los datos de tu contrato')
        ->assertSee('Tabulador')
        ->assertSee('1 categoría sin salario')
        ->assertSee('Operador')
        ->assertSee('$524.65')
        ->assertSee('nadie todavía')
        // Importing is an action of the header, beside «Nuevo salario», not a card nor a button under the table.
        ->assertDontSee('Arrastra aquí tu CSV o elige un archivo')
        ->assertScript('() => { const button = [...document.querySelectorAll("button")].find((b) => b.textContent.includes("Importar CSV")); return button.getBoundingClientRect().top < document.querySelector("table").getBoundingClientRect().top; }', true)
        ->press('Importar CSV')
        ->assertSee('Arrastra aquí tu CSV o elige un archivo')
        ->assertSee('Descargar plantilla');
})->with($looks);

it('marks in its row a salary under the minimum, and counts those on the card of the tabulator', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();

    foreach (['Auxiliar', 'Ayudante'] as $category) {
        $grade = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => $category, 'level' => 'A']);
        GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 25000, 'effective_from' => '2025-01-01']);
    }

    visitPage('compensation/tabulator', "{$url}/compensation/tabulator", $dark, $mobile)
        ->assertSee('2 categorías bajo el salario mínimo')
        ->assertScript('() => document.querySelectorAll("tbody tr").length === 2 && [...document.querySelectorAll("tbody tr")].every((row) => row.textContent.includes("Bajo el salario mínimo."))', true);
})->with($looks);

it('fits the tabulator with a below-minimum note in a 1440 px window, and at 375 px only the table scrolls', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $grade = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Auxiliar', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 25000, 'effective_from' => '2025-01-01']);

    $overflow = '() => { const frame = document.querySelector("[data-slot=table-container]"); return frame.scrollWidth - frame.clientWidth; }';

    visit("{$url}/compensation/tabulator")
        ->resize(1440, 900)
        ->assertSee('Bajo el salario mínimo.')
        ->assertScript($overflow, 0)
        // The warning is a one-line chip in the cell: the row keeps its height, and the whole reason is in the chip for a screen
        // reader and in a tooltip for the mouse and the keyboard.
        ->assertScript('() => { const chip = document.querySelector("tbody [data-slot=below-minimum]"); return chip.getClientRects().length === 1 && chip.closest("tr").getBoundingClientRect().height < 80; }', true)
        ->assertScript('() => document.querySelector("tbody [data-slot=below-minimum]").textContent.includes("Está por debajo del salario mínimo")', true)
        ->assertScript('() => new Promise((resolve) => { document.querySelector("tbody [data-slot=below-minimum]").focus(); setTimeout(resolve, 300); }).then(() => true)')
        ->assertScript('() => document.querySelector("[data-slot=tooltip-content]")?.textContent.includes("Está por debajo del salario mínimo")', true);

    visit("{$url}/compensation/tabulator")
        ->resize(375, 800)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true);
});

it('captures the salary of a category that has none in its own row (board V4-Comp-Datos)', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Coordinador', 'level' => 'A']);

    visit("{$url}/compensation/tabulator")
        ->type('[aria-label^="Salario diario de Coordinador"]', '615')
        ->keys('[aria-label^="Salario diario de Coordinador"]', 'Enter')
        ->assertSee('Salario guardado.')
        ->assertSee('$615.00')
        ->assertNoJavaScriptErrors();

    expect(GradeSalary::query()->withoutGlobalScopes()->sole()->daily_salary_cents)->toBe(61500);
});

it('imports a tabulator file from its page and lists the new categories', function (): void {
    $url = signInToPanel();
    $path = salaryCsvOnDisk("categoria,nivel,salario_diario,vigencia\nOperador,A,524.65,2020-01-01\nTécnico,B,700,2020-01-01\n");

    visit("{$url}/compensation/tabulator")
        ->press('Importar CSV')
        ->attach('file', $path)
        ->press('[role="dialog"] button[type="submit"]')
        ->assertSee('Se importó el tabulador: 2 salarios.')
        ->assertSee('Operador')
        ->assertSee('$700.00')
        ->assertNoJavaScriptErrors();

    expect(GradeSalary::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('deletes a salary of the tabulator that was typed by mistake, after confirming', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 99000, 'effective_from' => '2031-06-01']);

    visit("{$url}/compensation/tabulator")
        ->click('Historial')
        ->click('[aria-label^="Eliminar el salario desde el 1 de junio de 2031"]')
        ->assertSee('¿Eliminar este salario?')
        ->press('Eliminar salario')
        ->assertSee('Salario eliminado.')
        ->assertNoJavaScriptErrors();

    expect(GradeSalary::query()->withoutGlobalScopes()->sole()->daily_salary_cents)->toBe(50000);
});

it('lists the rows of a tabulator file to fix and imports nothing', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $path = salaryCsvOnDisk("categoria,nivel,salario_diario,vigencia\nOperador,A,0,2020-01-01\n");

    visitPage('compensation/tabulator', "{$url}/compensation/tabulator", $dark, $mobile, fn ($page) => $page
        ->press('Importar CSV')
        ->attach('file', $path)
        ->press('[role="dialog"] button[type="submit"]')
        // The dialog stays open with the rows to fix.
        ->assertSee('No se importó nada'))
        ->assertSee('Corrige 1 fila')
        ->assertSeeIn('[aria-labelledby="import-problems"] tbody tr', 'Fila 2')
        ->assertSee('El salario diario debe ser mayor que cero.');

    expect(GradeSalary::query()->withoutGlobalScopes()->count())->toBe(0);
})->with($looks);

it('shows the people with an individual salary and what they have earned', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'employee_number' => 'E-001']);
    SalaryOverride::factory()->create(['tenant_id' => $tenant->id, 'employee_number' => 'E-001', 'daily_salary_cents' => 65025, 'effective_from' => '2020-01-01', 'note' => 'Convenio de planta']);
    SalaryOverride::factory()->create(['tenant_id' => $tenant->id, 'employee_number' => 'E-404', 'effective_from' => '2020-01-01']);

    visitPage('compensation/overrides', "{$url}/compensation/overrides", $dark, $mobile)
        ->assertSee('Sueldos individuales')
        ->assertSee('E-001')
        ->assertSee('Operador · A')
        ->assertSee('$650.25')
        ->assertSee('Convenio de planta')
        ->assertSee('Sin persona que costear')
        // Importing is an action of the header, not a card nor a button under the table.
        ->assertScript('() => { const button = [...document.querySelectorAll("button")].find((b) => b.textContent.includes("Importar CSV")); return button.getBoundingClientRect().top < document.querySelector("table").getBoundingClientRect().top; }', true);
})->with($looks);

it('saves the individual salary of a person from its sheet', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'employee_number' => 'E-001']);

    visit("{$url}/compensation/overrides")
        ->press('Nuevo sueldo')
        ->fill('employee_number', 'E-404')
        ->type('#override-daily_salary', '650.25')
        ->press('Guardar sueldo')
        ->assertSee('No hay una persona activa con este ID de la empresa.')
        ->fill('employee_number', 'e-001')
        ->press('Guardar sueldo')
        ->assertSee('Sueldo individual guardado.')
        ->assertSee('$650.25')
        ->assertNoJavaScriptErrors();

    expect(SalaryOverride::query()->withoutGlobalScopes()->sole()->employee_number)->toBe('E-001');
});

it('imports a file of individual salaries from its page', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'employee_number' => 'E-001']);
    $path = salaryCsvOnDisk("id_de_la_empresa,salario_diario,vigencia\nE-001,650.25,2020-01-01\n");

    visit("{$url}/compensation/overrides")
        ->press('Importar CSV')
        ->attach('file', $path)
        ->press('[role="dialog"] button[type="submit"]')
        ->assertSee('Se importó 1 sueldo individual.')
        ->assertSee('$650.25')
        ->assertNoJavaScriptErrors();

    expect(SalaryOverride::query()->withoutGlobalScopes()->sole()->daily_salary_cents)->toBe(65025);
});

it('lists the rows of an individual salaries file to fix and imports nothing', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $path = salaryCsvOnDisk("id_de_la_empresa,salario_diario,vigencia\nE-404,650.25,2020-01-01\n");

    visitPage('compensation/overrides', "{$url}/compensation/overrides", $dark, $mobile, fn ($page) => $page
        ->press('Importar CSV')
        ->attach('file', $path)
        ->press('[role="dialog"] button[type="submit"]')
        // The dialog stays open with the rows to fix.
        ->assertSee('No se importó nada'))
        ->assertSee('Corrige 1 fila')
        ->assertSeeIn('[aria-labelledby="import-problems"] tbody tr', 'Fila 2')
        ->assertSee('No hay una persona activa con este ID de la empresa.');

    expect(SalaryOverride::query()->withoutGlobalScopes()->count())->toBe(0);
})->with($looks);

it('shows the scenarios with what each proposes and costs', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'state' => 'JAL', 'employee_number' => 'E-001']);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027', 'effective_on' => '2027-01-01', 'retroactive_months' => 2, 'group_changes' => ['unionized' => 575, 'trusted' => 300]]);

    visitPage('compensation/scenarios', "{$url}/compensation/scenarios", $dark, $mobile)
        ->assertSee('Escenarios')
        ->assertSee('Revisión 2027')
        ->assertSee('5.75 % sindicalizados · 3 % confianza')
        ->assertSee('con 2 meses de retroactivo')
        ->assertSee('1 persona costeada');
})->with($looks);

it('compares two ticked scenarios by concept', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'state' => 'JAL', 'employee_number' => 'E-001']);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Cinco', 'effective_on' => '2027-01-01', 'group_changes' => ['unionized' => 500, 'trusted' => null]]);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Seis', 'effective_on' => '2027-01-01', 'group_changes' => ['unionized' => 600, 'trusted' => null]]);

    visit("{$url}/compensation/scenarios")
        ->click('[aria-label="Comparar Cinco"]')
        ->click('[aria-label="Comparar Seis"]')
        ->click('Comparar 2')
        ->assertPathBeginsWith("{$url}/compensation/scenarios/compare")
        ->assertSee('Comparar escenarios')
        ->assertSee('$9,125.00')
        ->assertSee('$10,950.00')
        ->assertSee('IMSS: invalidez y vida')
        ->assertNoJavaScriptErrors();

    $ids = Scenario::query()->withoutGlobalScopes()->pluck('id')->all();

    visitPage('compensation/scenario-compare', "{$url}/compensation/scenarios/compare?ids[]={$ids[0]}&ids[]={$ids[1]}", $dark, $mobile)
        ->assertSee('La distancia a negociar')
        ->assertSee('Entre «Cinco» y «Seis» hay')
        ->assertSee('1 mes de retroactivo')
        ->assertSee('Costo del primer año')
        ->assertSee('Salario');
})->with($looks);

it('opens the printed comparison as a landscape sheet of its own, with nothing the policy of the page blocks', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $five = Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Cinco', 'group_changes' => ['unionized' => 500, 'trusted' => null]]);
    $six = Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Seis', 'group_changes' => ['unionized' => 600, 'trusted' => null]]);

    visit("{$url}/compensation/scenarios/compare/print?ids[]={$five->id}&ids[]={$six->id}")
        ->assertSee('Comparación de escenarios')
        ->assertSee('Entre «Cinco» y «Seis» hay')
        ->assertSee('Primer año por concepto (MXN)')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('tries the point in between of two scenarios in a new one', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $five = Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Cinco', 'group_changes' => ['unionized' => 500, 'trusted' => null]]);
    $six = Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Seis', 'group_changes' => ['unionized' => 600, 'trusted' => null]]);

    visit("{$url}/compensation/scenarios/compare?ids[]={$five->id}&ids[]={$six->id}")
        ->click('Probar un punto medio')
        ->assertScript(pathBecomes("{$url}/compensation/scenarios/create"), true)
        ->assertPathIs("{$url}/compensation/scenarios/create")
        ->assertValue('name', 'Punto medio')
        ->assertValue('unionized_raise', '5.5')
        ->assertNoJavaScriptErrors();
});

it('shows the report of a scenario with its analysis, one notice of accuracy and the detail folded (board V4-Comp-Reporte)', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $scenario = reportScenario(Tenant::query()->where('slug', 'acme')->sole());

    visitPage('compensation/report', "{$url}/compensation/scenarios/{$scenario->id}/report", $dark, $mobile)
        ->assertSee('Revisión 2027')
        ->assertSee('Lo que cuesta este aumento')
        ->assertSee("Cada \$1.00\u{A0}MXN de aumento cuesta")
        ->assertSee('1. De dónde sale el costo')
        ->assertSee('2. El cálculo paso a paso')
        ->assertSee('3. Quién recibe el aumento')
        ->assertSee('Operador · A')
        ->assertSee('4. Frente a otros niveles de aumento')
        // The header of «Frente a otros niveles» says the currency; on a phone the table turns into cards without it, so each amount says it itself.
        ->assertScript('() => document.querySelector("#frente thead").textContent.includes("Primer año (MXN)")', true)
        ->assertScript('() => document.querySelector("#frente tbody tr").innerText.split("\u00a0MXN").length - 1', $mobile ? 2 : 0)
        ->assertSee('5. Los próximos años')
        ->assertSee('6. Qué más evaluar')
        ->assertSee('7. Supuestos y salvedades')
        ->assertSee('8. Anexo: detalle por concepto')
        ->assertSee('2 de 3 personas costeadas')
        ->assertDontSee('Frente a las otras propuestas')
        // The assumptions and what is missing live in one place, not folded.
        ->assertSee('para que el número sea exacto')
        ->assertSee('Meta de inflación del Banco de México')
        ->click('[data-test="report-detail"]')
        ->assertSee('E-900')
        ->assertSee('Prima de antigüedad')
        // Its figures are cards, not table cells: each says MXN.
        ->assertScript('() => [...[...document.querySelectorAll("section h2")].find((title) => title.textContent === "Prima de antigüedad").closest("section").querySelectorAll("dd")].every((figure) => figure.innerText.endsWith("\u00a0MXN"))', true)
        ->assertDontSee('Valor para la persona y costo para la empresa');
})->with($looks);

// Jerarquía por pantalla (design-system.md): at most three KPIs; what each $1 of raise costs goes in a line below them.
it('sums the report up in three figures and says what each $1 of raise costs below them', function (): void {
    $url = signInToPanel();
    $scenario = reportScenario(Tenant::query()->where('slug', 'acme')->sole());

    visitPage('compensation/report', "{$url}/compensation/scenarios/{$scenario->id}/report")
        ->assertScript('() => document.querySelectorAll("#resumen .text-kpi").length', 3)
        ->assertSee("Cada \$1.00\u{A0}MXN de aumento cuesta");
});

it('has the final figures of the report in print without waiting for the count', function (): void {
    $url = signInToPanel();
    $scenario = reportScenario(Tenant::query()->where('slug', 'acme')->sole());

    $page = visit("{$url}/compensation/scenarios/{$scenario->id}/report")
        ->assertScript('(() => { window.requestAnimationFrame = (callback) => setTimeout(() => callback(performance.now()), 60000); return true; })()', true)
        ->assertSee('Costo del primer año');

    emulatePrint($page)->assertScript("(() => { const figures = [...document.querySelectorAll('dd.tabular-nums')].map((figure) => figure.innerText.trim()); return figures.length >= 3 && figures.every((text) => text !== '' && !/^[$]?0(\\.0)?( %)?$/.test(text)); })()", true);
});

it('prints the report as a letter document: letterhead, no controls, the folded detail open and the summary on the first sheet', function (): void {
    $url = signInToPanel();
    $scenario = reportScenario(Tenant::query()->where('slug', 'acme')->sole());

    $page = visit("{$url}/compensation/scenarios/{$scenario->id}/report", ['reducedMotion' => 'reduce'])
        ->assertSee('Lo que cuesta este aumento')
        ->assertScript('() => getComputedStyle(document.querySelector(\'[data-slot="print-letterhead"]\')).display', 'none');

    emulatePrint($page)
        // The letterhead names the company and the scenario and the day it was issued, and the sheet is the `report` named page.
        ->assertScript('() => getComputedStyle(document.querySelector(\'[data-slot="print-letterhead"]\')).display', 'flex')
        ->assertScript('() => /Emitido el \\d{1,2} de \\w+ de \\d{4}/.test(document.querySelector(\'[data-slot="print-letterhead"]\').innerText)', true)
        // A printed document says once which currency its amounts are in.
        ->assertScript('() => document.querySelector(\'[data-slot="print-letterhead"]\').innerText.includes("Importes en pesos mexicanos (MXN).")', true)
        ->assertScript('() => getComputedStyle(document.querySelector("[data-report-sheet]")).page', 'report')
        // The running head of the next sheets travels as custom properties of the page.
        ->assertScript('() => getComputedStyle(document.documentElement).getPropertyValue("--print-report-title").includes("Revisión 2027")', true)
        // Nothing to press on paper: no tabs, buttons or links that are only for the screen.
        ->assertScript('() => [...document.querySelectorAll("main button, main nav a, main [role=tab]")].filter((element) => element.offsetParent !== null && element.closest("[data-report-sheet]") !== null).length', 0)
        // The summary is first, and every part of the report is there, in order.
        ->assertScript('() => { const ids = ["resumen", "costo", "calculo", "quien", "frente", "anios", "evaluar", "supuestos", "anexo"]; const tops = ids.map((id) => document.getElementById(id)?.getBoundingClientRect().top ?? -1); return tops.every((top, index) => top >= 0 && (index === 0 || top > tops[index - 1])); }', true)
        // What is folded on screen is open on paper.
        ->assertScript('() => { const details = document.querySelector("details"); return getComputedStyle(details, "::details-content").contentVisibility; }', 'visible')
        ->assertScript('() => getComputedStyle(document.querySelector("details > summary")).display', 'none')
        ->assertScript('() => document.querySelector("#costo").classList.contains("print:break-before-page")', false)
        ->assertScript('() => document.querySelector("#calculo").classList.contains("print:break-before-page")', true)
        ->assertNoJavaScriptErrors();
});

it('keeps the columns of the table of raise levels on paper, however narrow the sheet', function (): void {
    $url = signInToPanel();
    $scenario = Scenario::factory()->average()->create(['tenant_id' => Tenant::query()->where('slug', 'acme')->sole()->id, 'name' => 'Promedio 2027', 'effective_on' => '2027-01-01', 'group_changes' => ['unionized' => 600, 'trusted' => null]]);

    $page = resizeTo(visit("{$url}/compensation/quick/{$scenario->id}/report", ['reducedMotion' => 'reduce'])->assertSee('Si el aumento fuera distinto'), 620);

    // Narrower than a tablet the table turns into cards on screen; on paper it is always the table of four columns.
    emulatePrint($page)
        ->assertScript('() => getComputedStyle(document.querySelector("#frente table")).display', 'table')
        ->assertScript('() => document.querySelectorAll("#frente thead th").length', 4)
        // Each figure falls under its heading, and no heading breaks in two lines.
        ->assertScript('() => { const heads = [...document.querySelectorAll("#frente thead th")]; const cells = [...document.querySelectorAll("#frente tbody tr")[0].children]; return heads.every((head, index) => Math.abs(head.getBoundingClientRect().left - cells[index].getBoundingClientRect().left) < 2 && head.getBoundingClientRect().height < 60); }', true)
        ->assertScript('() => { const body = document.querySelector("#frente tbody").getBoundingClientRect(); const head = document.querySelector("#frente thead").getBoundingClientRect(); return Math.abs(body.right - head.right) < 2 && Math.abs(body.left - head.left) < 2; }', true)
        // The proposal in question stands out without color: a thick bar at its side.
        ->assertScript('() => getComputedStyle(document.querySelector("#frente tbody tr:nth-child(2) td")).borderLeftWidth', '4px')
        ->assertNoJavaScriptErrors();
});

/** A script that waits a moment for the tooltip and says whether it opened telling `$start`. */
function tooltipTells(string $start): string
{
    return '() => new Promise((resolve) => setTimeout(() => resolve(document.querySelector(\'[data-slot="tooltip-content"]\')?.textContent.startsWith('.json_encode($start).') ?? false), 300))';
}

it('weighs the report against the other proposals of the account and tells each bar on focus and on hover', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $scenario = reportScenario($tenant);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027 · 4 %', 'effective_on' => '2027-01-01', 'group_changes' => ['unionized' => 400, 'trusted' => null]]);

    visit("{$url}/compensation/scenarios/{$scenario->id}/report")
        ->assertSee('4. Frente a otros niveles y otras propuestas')
        ->assertSee('Revisión 2027 (esta)')
        ->assertSee('Ver la comparación completa')
        // The keyboard reaches each bar and its tooltip opens; so does the cursor. The chart is on screen first: a tooltip
        // closes when the page scrolls under it.
        ->assertScript('() => new Promise((resolve) => { document.getElementById("costo").scrollIntoView({ block: "start" }); requestAnimationFrame(() => requestAnimationFrame(() => resolve(true))); })', true)
        ->keys('[role="img"][aria-label^="Salario:"]', 'Shift')
        ->assertScript(tooltipTells('Salario:'), true)
        ->hover('[role="img"][aria-label^="Infonavit:"]')
        ->assertScript(tooltipTells('Infonavit:'), true)
        ->assertNoJavaScriptErrors()
        ->click('Ver la comparación completa')
        ->assertSee('Comparar escenarios')
        ->assertNoJavaScriptErrors();
});

it('fits the report and the comparison in the page when another scenario has a long name', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $scenario = reportScenario($tenant);
    $other = Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2026: contrapropuesta de la empresa al pliego del sindicato', 'effective_on' => '2027-01-01', 'group_changes' => ['unionized' => 400, 'trusted' => null]]);

    $report = visit("{$url}/compensation/scenarios/{$scenario->id}/report")->assertSee('4. Frente a otros niveles y otras propuestas');
    $compare = visit("{$url}/compensation/scenarios/compare?ids[]={$scenario->id}&ids[]={$other->id}")->assertSee('Comparar escenarios');

    foreach ([$report, $compare] as $page) {
        foreach ([375, 1440] as $width) {
            resizeTo($page, $width)->assertScript(spilledOut(), '');
        }
    }
});

it('draws the report still with reduced motion, and prints it in the light theme', function (): void {
    $url = signInToPanel();
    $scenario = reportScenario(Tenant::query()->where('slug', 'acme')->sole());

    visit("{$url}/compensation/scenarios/{$scenario->id}/report", ['reducedMotion' => 'reduce'])->inDarkMode()
        ->assertSee('Costo del primer año')
        // Nothing grows or counts up: no animation runs, and the first figure is already whole.
        ->assertScript('() => document.getAnimations().filter((animation) => animation.playState === "running").length', 0)
        ->assertScript('() => /^\$[1-9]/.test(document.querySelector("#resumen dd").textContent)', true)
        ->assertScript('() => { window.dispatchEvent(new Event("beforeprint")); return document.documentElement.classList.contains("dark"); }', false)
        ->assertNoJavaScriptErrors();
});

// With reduced motion a dialog only fades in: no scale and no slide (design-system.md, «Movimiento»).
it('opens a dialog with a fade only when the person asks for reduced motion', function (): void {
    $url = signInToPanel();
    $scenario = reportScenario(Tenant::query()->where('slug', 'acme')->sole());

    visit("{$url}/compensation/scenarios/{$scenario->id}/report", ['reducedMotion' => 'reduce'])
        ->click('Compartir')
        ->assertScript('() => { const style = getComputedStyle(document.querySelector("[data-slot=dialog-content]")); return [style.getPropertyValue("--tw-enter-scale").trim() || "1", style.getPropertyValue("--tw-enter-translate-y").trim() || "0"].join(); }', '1,0')
        ->assertNoJavaScriptErrors();
});

// A dialog comes from its button (design-system.md, «Movimiento»): it starts 10 px off center toward what opened it.
it('opens a dialog from the side of the button that opened it', function (): void {
    $url = signInToPanel();
    $scenario = reportScenario(Tenant::query()->where('slug', 'acme')->sole());

    visit("{$url}/compensation/scenarios/{$scenario->id}/report")
        ->click('Compartir')
        ->assertScript(<<<'JS'
            () => {
                const dialog = document.querySelector("[data-slot=dialog-content]");
                const button = [...document.querySelectorAll("button")].find((each) => each.textContent.trim() === "Compartir").getBoundingClientRect();
                const x = parseFloat(dialog.style.getPropertyValue("--tw-enter-translate-x"));
                const y = parseFloat(dialog.style.getPropertyValue("--tw-enter-translate-y"));
                const toward = Math.sign(button.left + button.width / 2 - innerWidth / 2) === Math.sign(x) && Math.sign(button.top + button.height / 2 - innerHeight / 2) === Math.sign(y);
                return Math.round(Math.hypot(x, y)) === 10 && toward;
            }
            JS, true)
        ->assertNoJavaScriptErrors();
});

it('opens the report of a scenario from its list', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027']);

    visit("{$url}/compensation/scenarios")
        ->click('[data-test="scenario-actions"]')
        ->click('Ver reporte')
        ->assertSee('Reporte de impacto')
        ->assertSee('Revisión 2027')
        ->assertNoJavaScriptErrors();
});

it('shows a union the worker gross against the company cost', function (bool $dark, bool $mobile): void {
    $union = Tenant::factory()->union()->create(['slug' => 'sindicato']);
    $this->actingAs(ownerOf($union));
    $scenario = Scenario::factory()->create(['tenant_id' => $union->id, 'name' => 'Propuesta del sindicato']);

    visitPage('compensation/report', "/admin/sindicato/compensation/scenarios/{$scenario->id}/report", $dark, $mobile)
        ->assertSee('Reporte de impacto · Propuesta del sindicato')
        ->click('[data-test="report-detail"]')
        ->assertSee('Valor para la persona y costo para la empresa');
})->with($looks);

it('shares the report from its page, shows the link once and revokes it', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $scenario = Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027']);

    visit("{$url}/compensation/scenarios/{$scenario->id}/report")
        ->click('Compartir')
        ->press('Crear enlace')
        ->assertSee('Enlace al reporte')
        ->assertSee('Cópialo ahora: no se vuelve a mostrar.')
        ->assertNoJavaScriptErrors();

    expect(ReportShare::query()->withoutGlobalScopes()->sole()->scenario_id)->toBe($scenario->id);

    // The open links live in «Compartir», where they are made: not at the end of the report.
    visit("{$url}/compensation/scenarios/{$scenario->id}/report")
        ->assertDontSee('Enlaces abiertos')
        ->click('Compartir')
        ->assertSee('Enlaces abiertos')
        ->click('[aria-label^="Revocar el enlace"]')
        ->press('Revocar enlace')
        ->assertSee('Enlace revocado.')
        ->assertNoJavaScriptErrors();

    expect(ReportShare::query()->withoutGlobalScopes()->sole()->revoked_at)->not->toBeNull();
});

it('opens the shared report with no account, the small groups folded into Others', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    $grade = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $grade->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    foreach (['Producción' => 12, 'Dirección' => 2] as $name => $count) {
        $area = Area::factory()->create(['tenant_id' => $tenant->id, 'name' => $name]);

        foreach (range(1, $count) as $number) {
            Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $grade->id, 'area_id' => $area->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'state' => 'JAL', 'employee_number' => "{$name}-{$number}"]);
        }
    }
    $scenario = Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027', 'effective_on' => '2027-01-01']);
    ReportShare::factory()->create(['tenant_id' => $tenant->id, 'scenario_id' => $scenario->id, 'token_hash' => ReportShare::hashToken(str_repeat('a', 64)), 'created_at' => now(), 'expires_at' => now()->addDay()]);

    visitPage('compensation/shared-report', '/compensation-report/'.str_repeat('a', 64), $dark, $mobile)
        ->assertSee('Acme compartió este reporte contigo')
        // Finding 37: the common header of the reports by a link, and only one way to print.
        ->assertSee('Vence el')
        ->assertSee('hora de la Ciudad de México')
        ->assertSee('Por privacidad, los grupos con menos de')
        ->assertDontSee('Si el aumento fuera distinto')
        ->assertSeeIn('[data-slot="report-link-bar"]', 'Imprimir')
        ->assertScript('() => Math.round(document.querySelector("[data-slot=report-link-bar]").getBoundingClientRect().height)', 60)
        ->assertScript('() => [...document.querySelectorAll("button, a")].filter((control) => control.textContent.includes("Imprimir")).length', 1)
        ->assertSee('Revisión 2027')
        ->assertSee('1. De dónde sale el costo')
        ->assertSee('Operador · A')
        ->assertDontSee('Frente a las otras propuestas')
        ->assertDontSee('Completar datos')
        ->assertDontSee('Producción-1')
        ->assertDontSee('Anexo por persona');
})->with($looks);

it('says a link that opens nothing is not available, without saying why', function (bool $dark, bool $mobile): void {
    visitPage('compensation/shared-report', '/compensation-report/'.str_repeat('z', 64), $dark, $mobile)
        ->assertSee('Este enlace ya no está disponible');
})->with($looks);

it('takes a union from its roster to a report shared with someone who has no account', function (): void {
    $union = Tenant::factory()->union()->create(['slug' => 'sindicato', 'trade_name' => 'Sindicato Demo']);
    $this->actingAs(ownerOf($union));
    $roster = "numero_de_empleado,categoria,nivel,fecha_de_ingreso,grupo\n".collect(range(1, 8))->map(fn (int $number): string => "E-00{$number},Operador,A,2018-03-15,Sindicalizado")->implode("\n")."\n";

    // 1. The roster, from the union's own template, checked and then imported.
    visit('/admin/sindicato/employees/import')
        ->attach('file', salaryCsvOnDisk($roster))
        ->press('Revisar archivo')
        ->assertSee('Listo para importar 8 empleados')
        ->press('Importar 8 empleados')
        ->assertSee('Se importaron 8 empleados')
        ->assertNoJavaScriptErrors();

    // 2. The tabulator, from its CSV.
    visit('/admin/sindicato/compensation/tabulator')
        ->press('Importar CSV')
        ->attach('file', salaryCsvOnDisk("categoria,nivel,salario_diario,vigencia\nOperador,A,500,2018-01-01\n"))
        ->press('[role="dialog"] button[type="submit"]')
        ->assertSee('Se importó el tabulador: 1 salario.')
        ->assertNoJavaScriptErrors();

    // 3. A scenario from its editor, and its report.
    visit('/admin/sindicato/compensation/scenarios/create')
        ->fill('name', 'Propuesta del sindicato')
        ->fill('unionized_raise', '6')
        ->assertSee('sobre lo que hoy paga la empresa')
        ->press('Guardar y ver reporte')
        ->waitForText('Escenario guardado.')
        ->assertSee('Propuesta del sindicato')
        ->assertSee('8 de 8 personas costeadas')
        ->click('[data-test="report-detail"]')
        ->assertSee('Valor para la persona y costo para la empresa')
        ->click('Compartir')
        ->press('Crear enlace')
        ->assertSee('Cópialo ahora: no se vuelve a mostrar.')
        ->assertNoJavaScriptErrors();

    // 4. The link, with the same token hash the page kept: it opens the report with nobody signed in, and without the worker's gross.
    $token = str_repeat('f', 64);
    $share = ReportShare::query()->withoutGlobalScopes()->sole();
    $share->update(['token_hash' => ReportShare::hashToken($token)]);

    auth()->logout();
    visit("/compensation-report/{$token}")
        ->assertSee('Sindicato Demo compartió este reporte contigo')
        ->assertSee('Propuesta del sindicato')
        ->assertSee('1. De dónde sale el costo')
        ->assertDontSee('Valor para la persona y costo para la empresa')
        ->assertDontSee('E-001')
        ->assertNoJavaScriptErrors();
});

it('shows the first scenario as the next step', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('compensation/scenarios', "{$url}/compensation/scenarios", $dark, $mobile)
        ->assertSee('Todavía no hay escenarios')
        ->assertSee('Nuevo escenario');
})->with($looks);

it('shows the editor of a new scenario with its assumptions', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('compensation/scenario', "{$url}/compensation/scenarios/create", $dark, $mobile)
        ->assertSee('Nuevo escenario')
        ->assertSee('Nada se guarda hasta que tú lo decidas.')
        ->assertSee('El aumento al salario')
        ->assertSee('Costo del primer año')
        ->assertSee('Supuestos de los años siguientes')
        ->click('Revisar')
        ->assertSee('Meta de inflación del Banco de México');
})->with($looks);

// Every panel page carries its h1 through PageHeader (design-system.md, «Piezas»); the name is a field under it.
it('titles the editor of a scenario with its h1 and asks for its name in a field under it', function (): void {
    $url = signInToPanel();
    $scenario = Scenario::factory()->create(['tenant_id' => Tenant::query()->where('slug', 'acme')->sole()->id, 'name' => 'Revisión 2027']);

    visit("{$url}/compensation/scenarios/create")
        ->assertScript('() => document.querySelector("main h1")?.textContent', 'Nuevo escenario')
        ->assertScript('() => document.getElementById("scenario-name").labels[0].textContent', 'Nombre del escenario');

    visit("{$url}/compensation/scenarios/{$scenario->id}")
        ->assertScript('() => document.querySelector("main h1")?.textContent', 'Revisión 2027')
        ->assertValue('name', 'Revisión 2027')
        ->assertNoJavaScriptErrors();
});

it('reads the start date of a scenario in one line beside the retroactive and the years, at 1440 px', function (): void {
    $url = signInToPanel();

    $page = visit("{$url}/compensation/scenarios/create")->assertSee('Vigente desde');

    resizeTo($page, 1440)
        ->assertScript('() => { const field = document.getElementById("scenario-effective_on"); return field.value !== "" && field.scrollWidth <= field.clientWidth; }', true)
        ->assertNoJavaScriptErrors();
});

it('costs the scenario as it is moved, against the others of the account, before saving anything (board V4-Comp-Escenario)', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    Employee::factory()->count(3)->sequence(fn ($sequence) => ['employee_number' => 'E-00'.$sequence->index])->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'state' => 'JAL']);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => null, 'employee_number' => 'E-900']);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027 · 4 %', 'group_changes' => ['unionized' => 400, 'trusted' => null]]);

    visitPage('compensation/scenario', "{$url}/compensation/scenarios/create", $dark, $mobile, fn ($page) => $page
        ->assertSee('3 personas')
        ->click('[aria-label="Subir sindicalizados"]')
        ->click('[aria-label="Subir retroactivo"]')
        ->assertSee('Incluye')
        ->assertSee('1 persona queda fuera porque no tiene categoría o salario.'))
        ->assertSee('Frente a tus otros escenarios')
        ->assertSee('Revisión 2027 · 4 %')
        ->assertSee('Este escenario');

    expect(Scenario::query()->withoutGlobalScopes()->count())->toBe(1);
})->with($looks);

it('keeps the cost inside its card at 1440 px when another scenario has a long name', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    Employee::factory()->count(3)->sequence(fn ($sequence) => ['employee_number' => 'E-00'.$sequence->index])->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'state' => 'JAL']);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2026: contrapropuesta de la empresa al pliego del sindicato', 'group_changes' => ['unionized' => 400, 'trusted' => null]]);

    $page = visit("{$url}/compensation/scenarios/create")
        ->click('[aria-label="Subir sindicalizados"]')
        ->assertSee('Frente a tus otros escenarios');

    resizeTo($page, 1440)
        ->assertScript(<<<'JS'
            () => {
                const aside = document.querySelector('aside[aria-label="Costo del escenario"]');
                const edge = aside.getBoundingClientRect().right - parseFloat(getComputedStyle(aside).paddingRight);
                return Array.from(aside.querySelectorAll('*')).filter((element) => element.getBoundingClientRect().right > edge + 1).map((element) => element.textContent.trim().slice(0, 30)).join(' | ');
            }
            JS, '')
        ->assertNoJavaScriptErrors();
});

it('makes a scenario from its editor and opens its report', function (): void {
    $url = signInToPanel();

    visit("{$url}/compensation/scenarios/create")
        ->fill('name', 'Revisión 2027')
        ->fill('unionized_raise', '5.75')
        ->press('Guardar y ver reporte')
        ->assertPathBeginsWith("{$url}/compensation/scenarios/")
        ->waitForText('Escenario guardado.')
        ->assertSee('Reporte de impacto')
        ->assertSee('Revisión 2027')
        ->assertNoJavaScriptErrors();

    expect(Scenario::query()->withoutGlobalScopes()->sole()->group_changes)->toEqual(['unionized' => 575, 'trusted' => null]);
});

it('saves a raise of a fixed amount a month from the editor', function (): void {
    $url = signInToPanel();

    visit("{$url}/compensation/scenarios/create")
        ->fill('name', 'Monto fijo')
        ->click('Monto fijo al mes')
        // The stepper says what the number is: pesos, in MXN, a month.
        ->assertScript('() => ((text) => text.startsWith("$") && text.endsWith("MXN al mes"))(document.getElementById("scenario-unionized_raise").parentElement.textContent)', true)
        ->fill('unionized_raise', '608')
        ->press('Guardar y ver reporte')
        ->waitForText('Escenario guardado.')
        // Outside of a table, the raise says its currency.
        ->assertSee("\$608.00\u{A0}MXN al mes")
        ->assertNoJavaScriptErrors();

    $scenario = Scenario::query()->withoutGlobalScopes()->sole();

    expect($scenario->raise_unit->value)->toBe('amount')->and($scenario->group_changes)->toEqual(['unionized' => 60_800, 'trusted' => null]);
});

it('adds a benefit to change in the editor, in its own unit, and saves its new value', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $benefit = Benefit::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Bono de transporte', 'kind' => 'fixed_amount', 'frequency' => 'monthly']);

    visit("{$url}/compensation/scenarios/create")
        ->fill('name', 'Con bono')
        ->click('#scenario-benefit-search')
        ->type('[role="combobox"][aria-controls="scenario-benefit-search-options"]', 'transp')
        ->click('[role="option"]:has-text("Bono de transporte")')
        ->assertSee('Nueva en el contrato')
        ->assertSee('Valor nuevo')
        // A value in pesos is typed between «$» and «MXN», not with the unit in the label.
        ->assertScript('() => document.querySelector(\'[name="term_changes[0][value]"]\').closest("[data-slot=input-group]")?.textContent.includes("MXN") ?? false', true)
        ->fill('[name="term_changes[0][value]"]', '1500')
        ->fill('unionized_raise', '0')
        ->press('Guardar y ver reporte')
        ->waitForText('Escenario guardado.')
        ->assertNoJavaScriptErrors();

    expect(Scenario::query()->withoutGlobalScopes()->sole()->term_changes)->toEqual([['benefit_id' => $benefit->id, 'value' => 150000, 'tenure_table' => null]]);
});

it('lists the benefits as soon as the search opens, and not again one already added', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    Benefit::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Bono de transporte', 'kind' => 'fixed_amount', 'frequency' => 'monthly']);
    Benefit::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vales de despensa', 'kind' => 'fixed_amount', 'frequency' => 'monthly']);

    visit("{$url}/compensation/scenarios/create")
        ->click('#scenario-benefit-search')
        ->assertSeeIn('#scenario-benefit-search-options', 'Bono de transporte')
        ->assertSeeIn('#scenario-benefit-search-options', 'Vales de despensa')
        ->click('[role="option"]:has-text("Bono de transporte")')
        ->assertSee('Nueva en el contrato')
        ->click('#scenario-benefit-search')
        ->assertSeeIn('#scenario-benefit-search-options', 'Vales de despensa')
        ->assertDontSeeIn('#scenario-benefit-search-options', 'Bono de transporte')
        ->assertNoJavaScriptErrors();
});

it('shows what is wrong in the editor without saving', function (): void {
    $url = signInToPanel();

    visit("{$url}/compensation/scenarios/create")
        ->fill('name', 'Revisión 2027')
        ->fill('unionized_raise', 'cinco')
        ->assertSee('Escribe un porcentaje como 5 o 5.75.')
        ->press('Guardar y ver reporte')
        ->assertSee('Escribe un porcentaje como 5 o 5.75.')
        ->assertNoJavaScriptErrors();

    expect(Scenario::query()->withoutGlobalScopes()->count())->toBe(0);
});

/** A company with one person costed at $500 a day and two scenarios, so the start shows its data and its scenarios. */
function startWithData(): string
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $operator = JobGrade::factory()->create(['tenant_id' => $tenant->id, 'category' => 'Operador', 'level' => 'A']);
    GradeSalary::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'daily_salary_cents' => 50000, 'effective_from' => '2020-01-01']);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => $operator->id, 'hired_on' => '2020-03-15', 'staff_group' => 'unionized', 'state' => 'JAL', 'employee_number' => 'E-001']);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'job_grade_id' => null, 'employee_number' => 'E-900']);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027 · 4 %', 'group_changes' => ['unionized' => 400, 'trusted' => null]]);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Revisión 2027 · 5 %', 'retroactive_months' => 2, 'group_changes' => ['unionized' => 500, 'trusted' => 300]]);

    return $url;
}

it('shows the data of the contract and the scenarios with their cost on the start (board V4-Comp-Inicio)', function (bool $dark, bool $mobile): void {
    $url = startWithData();

    visitPage('compensation/index', "{$url}/compensation", $dark, $mobile)
        ->assertSee('Los datos de tu contrato')
        ->assertSee('El cálculo cubre 1 de 2 personas. Con 2 datos más, el número es exacto.')
        ->assertSee('1 sin categoría y nivel')
        ->assertSee('Tus escenarios')
        ->assertSee('5 % sindicalizados · 3 % confianza · 2 meses de retroactivo')
        ->assertSee('Comparar los 2')
        ->assertSee('Para la mesa de negociación')
        ->assertDontSee('a confianza, cerca de');
})->with($looks);

it('leads from the data of the contract on the start to each of them', function (string $link, string $path): void {
    $url = startWithData();

    visit("{$url}/compensation")
        ->click($link)
        ->assertScript(pathBecomes("{$url}/{$path}"), true)
        ->assertPathIs("{$url}/{$path}")
        ->assertNoJavaScriptErrors();
})->with([
    'tabulator' => ['Tabulador', 'compensation/tabulator'],
    'benefits' => ['Prestaciones', 'compensation/benefits'],
    'missing data' => ['Completar 2 datos', 'compensation/tabulator'],
    'scenarios to compare' => ['Comparar los 2', 'compensation/scenarios/compare'],
]);

it('shows a new benefit with what it costs today as it is answered (board V4-Comp-Prestacion)', function (bool $dark, bool $mobile): void {
    $url = startWithData();

    visitPage('compensation/benefit-create', "{$url}/compensation/benefits/create", $dark, $mobile, fn ($page) => $page
        ->assertSee('Nueva prestación')
        ->click('Monto fijo')
        ->type('[name="value"]', '100')
        ->assertSee('al año, a 1 persona, con sus cuotas')
        // A value in pesos is typed in a field of pesos, and what it costs says MXN.
        ->assertScript('() => document.querySelector("[name=value]").closest("[data-slot=input-group]")?.innerText.includes("MXN") ?? false', true)
        ->assertScript('() => document.querySelector("aside[aria-label=\'Lo que cuesta hoy\']").innerText.split("\u00a0MXN").length - 1', 2))
        ->assertSee('¿Cuenta para las cuotas del IMSS?')
        ->assertSee('Al guardar, tus 2 escenarios se recalculan solos');
})->with($looks);

it('saves a new benefit that grows with seniority from its page', function (): void {
    $url = signInToPanel();

    visit("{$url}/compensation/benefits")
        ->click('Nueva prestación')
        ->assertScript(pathBecomes("{$url}/compensation/benefits/create"), true)
        ->assertPathIs("{$url}/compensation/benefits/create")
        ->type('[name="name"]', 'Bono de puntualidad')
        ->type('[name="value"]', '10')
        ->click('label:has([name="has_seniority"][value="yes"])')
        ->type('[name="tenure_table[0][value]"]', '10')
        ->click('Agregar renglón')
        ->type('[name="tenure_table[1][from_years]"]', '5')
        ->type('[name="tenure_table[1][value]"]', '12')
        ->click('Nunca')
        ->press('Guardar prestación')
        ->assertScript(pathBecomes("{$url}/compensation/benefits"), true)
        ->assertPathIs("{$url}/compensation/benefits")
        ->assertSee('Prestación creada.')
        ->assertSee('Bono de puntualidad')
        ->assertNoJavaScriptErrors();

    $saved = Benefit::query()->withoutGlobalScopes()->where('name', 'Bono de puntualidad')->sole();

    expect($saved->kind->value)->toBe('salary_percent')->and($saved->sbc_integration->value)->toBe('never')
        ->and($saved->terms()->withoutGlobalScopes()->sole()->tenure_table)->toEqual([['from_years' => 0, 'value' => 1000], ['from_years' => 5, 'value' => 1200]]);
});

it('shows the Cotizador rápido with its first quote as the next step', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('compensation/scenarios', "{$url}/compensation/quick", $dark, $mobile)
        ->assertSee('Cotizador rápido')
        ->assertSee('Todavía no hay cotizaciones')
        ->assertSee('Nueva cotización');
})->with($looks);

it('shows the editor of an average payroll, with its own card and one raise', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();

    visitPage('compensation/scenario', "{$url}/compensation/quick/create", $dark, $mobile)
        ->assertSee('La plantilla promedio')
        ->assertSee('Personas trabajadoras')
        ->assertSee('El aumento al salario')
        ->assertScript('() => document.querySelector("[name=trusted_raise]") === null && document.querySelector("[name=average_workers]") !== null', true);
})->with($looks);

it('costs an average payroll as it is typed, saves it and opens its report', function (): void {
    $url = signInToPanel();

    visit("{$url}/compensation/quick/create")
        ->fill('name', 'Revisión promedio')
        ->fill('average_workers', '500')
        ->type('#scenario-average_monthly_salary', '15000')
        ->fill('unionized_raise', '6')
        ->assertSee('500 personas')
        ->assertSee('Costo del primer año')
        ->press('Guardar y ver reporte')
        ->assertPathBeginsWith("{$url}/compensation/quick/")
        ->waitForText('Escenario guardado.')
        ->assertSee('Reporte de impacto')
        ->assertSee('plantilla promedio de 500 personas')
        ->assertNoJavaScriptErrors();

    $saved = Scenario::query()->withoutGlobalScopes()->sole();

    expect($saved->source->value)->toBe('average')->and($saved->average_workers)->toBe(500)->and($saved->average_monthly_salary_cents)->toBe(1_500_000);
});

it('shows the report of an average payroll with the notice of the premium of class I and no annex', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $scenario = Scenario::factory()->average()->create(['tenant_id' => $tenant->id, 'name' => 'Promedio 2027', 'effective_on' => '2027-01-01']);

    visitPage('compensation/report', "{$url}/compensation/quick/{$scenario->id}/report", $dark, $mobile)
        ->assertSee('Reporte de impacto')
        ->assertSee("plantilla promedio de 500 personas a \$15,000.00\u{A0}MXN al mes")
        ->assertSee('Riesgo de trabajo con la prima media de clase I.')
        ->assertSee('Capturar mi prima')
        // The step by step of one average worker and the ladder of raises, from the engine; no «Quién recibe» for one row.
        ->assertSee('2. El cálculo paso a paso')
        ->assertSee('Factor de integración')
        ->assertSee('3. Frente a otros niveles de aumento')
        ->assertDontSee('Quién recibe el aumento')
        ->assertScript('() => [...document.querySelectorAll("a")].every((link) => !link.href.includes("/annex"))', true);
})->with($looks);

it('fits the editor of an average payroll in a 375 px window', function (): void {
    $url = signInToPanel();

    visit("{$url}/compensation/quick/create")
        ->resize(375, 800)
        ->assertSee('La plantilla promedio')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('takes the scenarios of an average payroll and the ones of the roster to their own lists', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    Scenario::factory()->average()->create(['tenant_id' => $tenant->id, 'name' => 'Promedio 2027']);
    Scenario::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Plantilla 2027']);

    visit("{$url}/compensation/quick")->assertSee('Promedio 2027')->assertDontSee('Plantilla 2027')->assertNoJavaScriptErrors();
    visit("{$url}/compensation/scenarios")->assertSee('Plantilla 2027')->assertDontSee('Promedio 2027')->assertNoJavaScriptErrors();
});

it('writes the average salary as pesos when the field is left, edits it plain and sends it with no commas', function (): void {
    $url = signInToPanel();

    visit("{$url}/compensation/quick/create")
        ->fill('name', 'Con formato')
        ->fill('average_workers', '500')
        ->type('#scenario-average_monthly_salary', '15,000.5')
        ->click('#scenario-average_workers')
        ->assertValue('#scenario-average_monthly_salary', '15,000.50')
        ->click('#scenario-average_monthly_salary')
        ->assertValue('#scenario-average_monthly_salary', '15000.50')
        ->click('#scenario-average_workers')
        ->assertValue('#scenario-average_monthly_salary', '15,000.50')
        ->fill('unionized_raise', '6')
        ->press('Guardar y ver reporte')
        ->waitForText('Escenario guardado.')
        ->assertNoJavaScriptErrors();

    expect(Scenario::query()->withoutGlobalScopes()->sole()->average_monthly_salary_cents)->toBe(1_500_050);
});

it('shows a saved average salary already written as pesos', function (): void {
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    $scenario = Scenario::factory()->average()->create(['tenant_id' => $tenant->id, 'average_monthly_salary_cents' => 1_234_567]);

    visit("{$url}/compensation/quick/{$scenario->id}")
        ->assertValue('#scenario-average_monthly_salary', '12,345.67')
        ->assertNoJavaScriptErrors();
});
