<?php

declare(strict_types=1);

use App\Modules\Interventions\Actions\CreateProgram;
use App\Modules\Interventions\Models\ProgramAction;
use App\Modules\Interventions\Models\ProgramItem;
use App\Modules\Tenancy\Models\Tenant;
use Pest\Browser\Api\AwaitableWebpage;

require_once __DIR__.'/form-sheet-helpers.php';

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

/**
 * The panel's address and a closed evaluation of the company the user signed in to, answered in two areas.
 *
 * @return array{string, string}
 */
function programEvaluation(): array
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    [$campaign] = closedEvaluationInAreas($tenant, ['Producción' => 7, 'Ventas' => 6]);

    return [$url, $campaign->id];
}

/** The Programa of the evaluation, with an action planned on its final score and another one done on a domain. */
function programWithActions(string $campaignId): void
{
    $program = resolve(CreateProgram::class)->handle($campaignId, null);
    $rows = ProgramItem::query()->where('program_id', $program?->id)->orderBy('scope_key')->get();
    $tenantId = $program?->tenant_id ?? '';

    ProgramAction::factory()->create(['tenant_id' => $tenantId, 'program_id' => $program?->id, 'item_id' => $rows[0]->id, 'title' => 'Revisar la política', 'due_on' => '2020-01-01']);
    ProgramAction::factory()->done()->create(['tenant_id' => $tenantId, 'program_id' => $program?->id, 'item_id' => $rows[1]->id, 'title' => 'Campaña de sensibilización']);
}

it('offers to create the Programa of an evaluation that asks for one', function (bool $dark, bool $mobile): void {
    [$url, $campaign] = programEvaluation();

    visitPage('interventions/show', "{$url}/campaigns/{$campaign}/program", $dark, $mobile)
        ->assertSee('Programa de intervención')
        ->assertSee('Esta evaluación pide un Programa de intervención')
        ->assertSee('Crear el Programa');
})->with($looks);

it('creates the Programa from the page and shows its rows', function (): void {
    [$url, $campaign] = programEvaluation();

    visit("{$url}/campaigns/{$campaign}/program")
        ->press('Crear el Programa')
        ->assertSee('Programa creado.')
        ->assertSee('Calificación final')
        ->assertSee('Lo que pide la Tabla')
        ->assertSee('Revisar la política de prevención');
});

it('shows the Programa: where it stands, what the Tabla asks and its rows', function (bool $dark, bool $mobile): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visitPage('interventions/show', "{$url}/campaigns/{$campaign}/program", $dark, $mobile)
        ->assertSee('Con acciones vencidas')
        // Rediseño v2 (board V2-N035-Plan): how many themes have actions, heading the Programa.
        ->assertSeeIn('[aria-labelledby="program-coverage"]', 'temas con acciones')
        ->assertSee('1 de 2 acciones hechas')
        ->assertSee('Lo que pide la Tabla')
        ->assertSee('Qué se atiende')
        ->assertSee('Calificación final');
})->with($looks);

it('lists the actions of the Programa with what is overdue', function (bool $dark, bool $mobile): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visitPage('interventions/show', "{$url}/campaigns/{$campaign}/program?tab=actions", $dark, $mobile)
        ->assertSee('Revisar la política')
        ->assertSee('Vencida')
        ->assertSee('Campaña de sensibilización');
})->with($looks);

// A Programa with no actions yet takes whoever manages it to its rows, where each one adds its actions from its menu; a
// filter that leaves none gives the way back without it (EmptyState.md, «La acción»).
it('leads from a Programa without actions to its rows, and out of a filter that leaves none', function (): void {
    [$url, $campaign] = programEvaluation();
    resolve(CreateProgram::class)->handle($campaign, null);

    visit("{$url}/campaigns/{$campaign}/program?tab=actions")
        ->assertSee('Sin acciones todavía')
        ->click('a:has-text("Ir a las filas")')
        ->assertSee('Calificación final')
        ->assertQueryStringMissing('tab');

    visit("{$url}/campaigns/{$campaign}/program?tab=actions&status=done")
        ->assertSee('Ninguna acción coincide')
        ->click('a:has-text("Quitar filtros")')
        ->assertSee('Sin acciones todavía')
        ->assertQueryStringMissing('status')
        ->assertNoJavaScriptErrors();
});

it('keeps the options of an action inside a phone screen, without scrolling the table', function (): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visit("{$url}/campaigns/{$campaign}/program?tab=actions")->on()->mobile()
        ->assertSee('Revisar la política')
        ->assertScript("(() => { const rect = document.querySelector('[aria-label=\"Opciones de Revisar la política\"]').getBoundingClientRect(); return rect.left >= 0 && rect.right <= window.innerWidth; })()", true);
});

it('shows the follow-up evaluation of each row', function (): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visitPage('interventions/show', "{$url}/campaigns/{$campaign}/program?tab=follow-up")
        ->assertSee('Es opcional')
        ->assertSee('Programar o registrar');
});

it('adds an action to a row from its side panel', function (): void {
    [$url, $campaign] = programEvaluation();
    resolve(CreateProgram::class)->handle($campaign, null);

    openOnAppClock(visit("{$url}/campaigns/{$campaign}/program"))
        ->click('[aria-label="Acciones de Calificación final"]')
        ->click('Agregar acción')
        ->assertSee('No escribas nombres ni datos de personas.')
        ->fill('title', 'Difundir la política')
        ->fill('description', 'Difundir la política entre todos los turnos.')
        ->fill('responsible_name', 'Laura Méndez')
        ->click('#action-due')
        ->click('[data-day="'.now('America/Mexico_City')->format('Y-m-d').'"] button')
        ->press('Guardar acción')
        ->assertSee('Acción registrada.');

    expect(ProgramAction::query()->count())->toBe(1);
});

it('adds a row to the Programa in the side panel, the whole width of a phone', function (bool $mobile): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);
    $page = "{$url}/campaigns/{$campaign}/program";
    $open = fn (): AwaitableWebpage => ($mobile ? visit($page)->on()->mobile() : visit($page))->assertNoJavaScriptErrors();

    assertFormSheet($open()->press('Agregar fila'), $mobile);
})->with(['desktop' => false, 'mobile' => true]);

it('tells in the responsible fields who an action falls to when they are left empty', function (): void {
    [$url, $campaign] = programEvaluation();
    resolve(CreateProgram::class)->handle($campaign, null)?->update(['responsible_name' => 'Ing. Carlos Ruiz']);

    visit("{$url}/campaigns/{$campaign}/program")
        ->click('[aria-label="Acciones de Calificación final"]')
        ->click('Agregar acción')
        ->assertSee('Si lo dejas vacío: Ing. Carlos Ruiz')
        ->assertNoJavaScriptErrors();
});

it('records a step of an action from its menu and keeps it in the history', function (): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visit("{$url}/campaigns/{$campaign}/program?tab=actions")
        ->click('[aria-label="Opciones de Revisar la política"]')
        ->click('Registrar avance')
        // C4: the evidence is dropped on or chosen from the zone, never the native field.
        ->assertSee('Arrastra la evidencia aquí o elígela')
        ->fill('note', 'Ya se aprobó el presupuesto.')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Avance registrado.');

    expect(ProgramAction::query()->where('title', 'Revisar la política')->sole()->status->value)->toBe('in_progress');
});

it('lists the Programas of the company, by state', function (bool $dark, bool $mobile): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visitPage('interventions/index', "{$url}/programs", $dark, $mobile)
        ->assertSeeIn('h1', 'NOM-035')
        ->assertSeeIn('[data-slot="page-tabs"] [aria-current="page"]', 'Programas')
        ->assertSee('Con acciones vencidas')
        ->assertSee('Evaluaciones cerradas');
})->with($looks);

// Jerarquía por pantalla (design-system.md): at most three KPIs; the finished Programas are counted in a line below them.
it('shows the Programas by state in three figures and counts the finished ones below them', function (): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visitPage('interventions/index', "{$url}/programs")
        ->assertScript('() => document.querySelectorAll("main .text-kpi").length', 3)
        ->assertSee('Terminados: 0');
});

it('says there are no closed evaluations yet', function (): void {
    $url = signInToPanel();

    visitPage('interventions/index', "{$url}/programs")
        ->assertSee('Aún no hay evaluaciones cerradas');
});

it('prints the Programa in the 7.7 report, next to what HR wrote', function (bool $dark, bool $mobile): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visitPage('results/report', "{$url}/campaigns/{$campaign}/report", $dark, $mobile)
        ->assertSee('Recomendaciones y acciones de intervención')
        ->assertSee('Programa de intervención · Estado al')
        ->assertSee('Revisar la política')
        ->assertSee('1 de 2 acciones hechas');
})->with($looks);

it('says on the report that the Programa is missing, and offers it on the results', function (): void {
    [$url, $campaign] = programEvaluation();

    visitPage('results/report', "{$url}/campaigns/{$campaign}/report")
        ->assertSee('todavía no se ha creado');
    visitPage('results/show', "{$url}/campaigns/{$campaign}/results")
        ->assertSee('Crear el Programa');
});

it('shows on the results where the Programa stands, with the way to it', function (bool $dark, bool $mobile): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visitPage('results/show', "{$url}/campaigns/{$campaign}/results", $dark, $mobile)
        ->assertSee('Programa de intervención')
        ->assertSee('Con acciones vencidas')
        ->assertSee('Ver el Programa')
        // On a phone the state goes under the title instead of pushing the card past the edge.
        ->assertScript('() => [...document.querySelectorAll("main section")].every((section) => section.getBoundingClientRect().right <= window.innerWidth)', true);
})->with($looks);

it('says on the results card how many themes have actions, without 100 % while one has none', function (): void {
    [$url, $campaign] = programEvaluation();
    programWithActions($campaign);

    visitPage('results/show', "{$url}/campaigns/{$campaign}/results")
        ->assertSeeIn('[aria-labelledby="program-title"]', '1 de 2 acciones hechas · 2 de ')
        ->assertSeeIn('[aria-labelledby="program-title"]', 'temas con acciones')
        ->assertDontSeeIn('[aria-labelledby="program-title"]', '100 %');
});

/** The Programa with an action of the final score that starts on 10 Mar 2027 and is due on 20 Mar 2027. */
function programWithDatedAction(string $campaignId): void
{
    $program = resolve(CreateProgram::class)->handle($campaignId, null);
    $row = ProgramItem::query()->where('program_id', $program?->id)->where('scope', 'final')->sole();
    ProgramAction::factory()->create(['tenant_id' => $program?->tenant_id, 'program_id' => $program?->id, 'item_id' => $row->id, 'title' => 'Revisar la política', 'starts_on' => '2027-03-10', 'due_on' => '2027-03-20']);
}

it('stacks the two dates inside the side panel, without a sideways scroll, and greys the due days before the start', function (bool $dark): void {
    [$url, $campaign] = programEvaluation();
    programWithDatedAction($campaign);
    $page = visit("{$url}/campaigns/{$campaign}/program?tab=actions");
    $page = $dark ? $page->inDarkMode() : $page->inLightMode();

    $page->click('[aria-label="Opciones de Revisar la política"]')
        ->click('Editar')
        ->assertValue('#action-starts', '10/03/2027')
        // In a panel of 520 px the written day does not fit two to a row: the due day goes under the start.
        ->assertScript("(() => { const start = document.getElementById('action-starts').getBoundingClientRect(); const due = document.getElementById('action-due').getBoundingClientRect(); return due.top >= start.bottom && Math.abs(due.left - start.left) < 1; })()", true)
        ->assertScript("(() => { let box = document.getElementById('action-due').parentElement; while (box !== document.body && box.scrollHeight <= box.clientHeight) { box = box.parentElement; } return box.scrollWidth <= box.clientWidth; })()", true)
        ->click('#action-due')
        ->assertScript("document.querySelector('[data-day=\"2027-03-09\"] button').disabled", true)
        ->assertScript("document.querySelector('[data-day=\"2027-03-10\"] button').disabled", false)
        ->assertNoJavaScriptErrors();
})->with(['light' => false, 'dark' => true]);

it('keeps the dates of an action inside a phone screen', function (): void {
    [$url, $campaign] = programEvaluation();
    programWithDatedAction($campaign);

    visit("{$url}/campaigns/{$campaign}/program?tab=actions")->on()->mobile()
        ->click('[aria-label="Opciones de Revisar la política"]')
        ->click('Editar')
        ->assertScript("(() => { const due = document.getElementById('action-due').getBoundingClientRect(); return due.left >= 0 && due.right <= window.innerWidth; })()", true);
});

it('clears the error of a field as soon as it is edited', function (): void {
    [$url, $campaign] = programEvaluation();
    resolve(CreateProgram::class)->handle($campaign, null);

    visit("{$url}/campaigns/{$campaign}/program")
        ->click('[aria-label="Acciones de Calificación final"]')
        ->click('Agregar acción')
        ->press('Guardar acción')
        ->assertSee('El campo qué se hará es obligatorio.')
        ->assertSee('El campo título es obligatorio.')
        ->fill('description', 'Difundir la política entre todos los turnos.')
        ->assertDontSee('El campo qué se hará es obligatorio.')
        ->assertSee('El campo título es obligatorio.');
});
