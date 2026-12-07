<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\CampaignKind;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Participant;
use App\Modules\Campaigns\Models\ParticipantInstrument;
use App\Modules\Organization\Models\Area;
use App\Modules\Responses\Models\AnonymousResponse;
use App\Modules\Seating\Models\InternalRegulation;
use App\Modules\Seating\Models\MedicalReferral;
use App\Modules\Seating\Models\PauseAgreement;
use App\Modules\Seating\Models\PersonInput;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\PreventiveMeasure;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\Seat;
use App\Modules\Seating\Models\SeatingDocument;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\SeatReport;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;
use Pest\Browser\Api\AwaitableWebpage;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

/** @return array{string, WorkCenter} The panel's address and a work center of the company the user signed in to. */
function seatingCenter(): array
{
    $url = signInToPanel();

    return [$url, WorkCenter::factory()->for(Tenant::query()->where('slug', 'acme')->firstOrFail())->create(['name' => 'Planta Querétaro', 'main_activity' => 'Manufactura'])];
}

// Rediseño v2 (the pattern of board V2-Centros-N037): each center with who works standing there, where it stands and its route.
it('lists the centers of the company with where their route stands', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();
    SeatingProfile::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'sector' => 'commerce']);
    StandingPosition::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);

    visitPage('seating/index', "{$url}/seating", $dark, $mobile)
        ->assertSee('Trabajo de pie en tus centros')
        ->assertSee('Planta Querétaro')
        ->assertSee('Abrir ruta')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth');
})->with($looks);

it('does not say the sector twice in the header of a center whose activity already names it', function (): void {
    $url = signInToPanel();
    $center = WorkCenter::factory()->for(Tenant::query()->where('slug', 'acme')->firstOrFail())->create(['name' => 'Tienda Centro', 'main_activity' => 'Comercio al por menor']);
    SeatingProfile::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'sector' => 'commerce']);

    visit("{$url}/seating/centers/{$center->id}")
        ->assertSee('Comercio al por menor')
        ->assertScript('() => (document.querySelector("h1").parentElement.parentElement.innerText.match(/Comercio/g) ?? []).length', 1)
        ->assertSee('Declarado el');
});

it('shows a center with its declaration form', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();

    visitPage('seating/center', "{$url}/seating/centers/{$center->id}", $dark, $mobile)
        ->assertSee('Planta Querétaro')
        // The declaration opens in the side panel, from the header (docs/design-system/componentes/Sheet.md).
        ->press('Declarar sector')
        ->assertSee('Sector del centro')
        ->assertSee('Guardar declaración');
})->with($looks);

it('does not count as met what has no records: the board says «Sin registros»', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();
    SeatingProfile::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'sector' => 'commerce']);
    StandingPosition::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);

    visitPage('seating/center', "{$url}/seating/centers/{$center->id}", $dark, $mobile)
        ->assertSee('Sin registros')
        ->assertDontSee('9 de 13 cumplen');
    visitPage('seating/inspection', "{$url}/seating/centers/{$center->id}/inspection", $dark, $mobile)
        ->assertSee('Aún no hay evaluaciones firmadas')
        // The same word as the board of the center, not «Te falta»: nothing registered is not the same as missing.
        ->assertSeeIn('[aria-labelledby="unregistered"]', 'Sin registros')
        ->assertDontSeeIn('[aria-labelledby="missing"]', 'Aún no hay evaluaciones firmadas');
})->with($looks);

it('declares the sector of a center from the page', function (): void {
    [$url, $center] = seatingCenter();

    visit("{$url}/seating/centers/{$center->id}")
        ->press('Declarar sector')
        ->click('Servicios')
        ->press('Guardar declaración')
        ->assertSee('Declaración guardada.')
        ->assertSee('Declarado el')
        ->assertNoJavaScriptErrors();
});

it('lists the standing positions of a center with their result', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();
    StandingPosition::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'name' => 'Cajera']);

    visitPage('seating/center', "{$url}/seating/centers/{$center->id}", $dark, $mobile)
        ->assertSee('Puestos de pie')
        ->assertSee('Cajera')
        ->assertSee('Resultado A')
        ->assertSee('Nuevo puesto');
})->with($looks);

it('shows the form of a new position with the questions of Figure 1', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();

    visitPage('seating/position', "{$url}/seating/centers/{$center->id}/positions/create", $dark, $mobile)
        ->assertSee('Nuevo puesto')
        ->assertSee('Paso 1 de 5')
        ->assertSee('Figura 1: dónde va el asiento')
        ->assertSee('Siguiente: Figura 1');
})->with($looks);

// Board LS-Puesto: Figura 1 gives its result as it is answered; with the first two questions, the third is not needed.
it('shows the result of Figura 1 as its questions are answered', function (): void {
    [$url, $center] = seatingCenter();

    visit("{$url}/seating/centers/{$center->id}/positions/create")
        ->type('name', 'Cajera')
        ->type('tasks', 'Cobra de pie.')
        ->click('Prolongada')
        ->type('continuous_minutes', '240')
        ->type('max_people_at_once', '2')
        ->press('@position-next')
        ->assertSee('Paso 2 de 5')
        ->click('label:has(input[name="can_work_seated"][value="1"])')
        ->click('label:has(input[name="has_space_for_seat"][value="1"])')
        ->assertSeeIn('[aria-current="true"]', 'En su lugar de trabajo')
        ->assertSee('Con las dos primeras ya hay resultado')
        ->click('label:has(input[name="has_space_for_seat"][value="0"])')
        ->click('label:has(input[name="needs_to_be_nearby"][value="1"])')
        ->assertSeeIn('[aria-current="true"]', 'Cerca de su lugar')
        ->assertNoJavaScriptErrors();
});

it('keeps the questions of Figura 1 readable, with the figure beside them only when there is room', function (int $width): void {
    [$url, $center] = seatingCenter();

    $page = visit("{$url}/seating/centers/{$center->id}/positions/create")
        ->type('name', 'Cajera')
        ->type('tasks', 'Cobra de pie.')
        ->click('Prolongada')
        ->type('continuous_minutes', '240')
        ->type('max_people_at_once', '2')
        ->press('@position-next')
        ->assertSee('Paso 2 de 5');

    resizeTo($page, $width)
        ->assertScript('() => document.querySelector("fieldset:has(input[name=can_work_seated])").getBoundingClientRect().width >= 300', true);
})->with([1100, 1240, 1440]);

it('shows a saved position with its result and its people', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();
    $position = StandingPosition::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'name' => 'Cajera']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'name' => 'Ana Ruiz']);
    PositionAssignment::factory()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id]);

    visitPage('seating/position', "{$url}/seating/positions/{$position->id}", $dark, $mobile)
        ->assertSee('Resultado A')
        ->assertSee('Se recomienda documentar todas las medidas de cumplimiento.')
        ->assertSee('Ana Ruiz')
        ->assertSee('Quitar');
})->with($looks);

// Two fields side by side start at the same line, though only one carries a hint under it.
it('lines up the minutes and the people of a position though only the minutes carry a hint', function (): void {
    [$url, $center] = seatingCenter();

    visit("{$url}/seating/centers/{$center->id}/positions/create")
        ->assertScript('() => Math.abs(document.querySelector("#position-minutes").getBoundingClientRect().top - document.querySelector("#position-people").getBoundingClientRect().top) < 1', true);
});

it('shows what a new position still misses instead of moving on', function (): void {
    [$url, $center] = seatingCenter();

    visit("{$url}/seating/centers/{$center->id}/positions/create")
        ->type('name', 'Cajera')
        ->type('tasks', 'Cobra de pie.')
        ->click('Prolongada')
        ->type('continuous_minutes', '240')
        ->type('max_people_at_once', '2')
        ->press('@position-next')
        ->assertSee('Paso 2 de 5')
        // «Siguiente» does not move on over the questions of Figura 1 nobody answered: it marks them.
        ->press('@position-next')
        ->assertSee('Paso 2 de 5')
        ->assertSee('Este dato es obligatorio.')
        ->assertNoJavaScriptErrors();
});

it('shows the seat inventory with its form', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();
    Seat::factory()->restArea()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'quantity' => 4]);
    $position = StandingPosition::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'name' => 'Cajera', 'max_people_at_once' => 3]);

    visitPage('seating/seats', "{$url}/seating/centers/{$center->id}/seats", $dark, $mobile)
        ->assertSee('Asientos')
        ->assertSee('4 × Silla ergonómica ajustable')
        ->assertSee('Área de descanso')
        ->assertSee('Cajera (0 de 3)')
        ->assertSee('Registrar asiento');
})->with($looks);

it('shows what a new seat still misses instead of registering it', function (): void {
    [$url, $center] = seatingCenter();

    visit("{$url}/seating/centers/{$center->id}/seats")
        // The button of the empty inventory opens the same side panel as the header's.
        ->click('[data-slot="empty-state"] button')
        ->assertSee('El asiento y dónde está')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('es obligatorio')
        ->assertNoJavaScriptErrors();
});

it('opens the seat being edited in the side panel, with its data', function (): void {
    [$url, $center] = seatingCenter();
    $seat = Seat::factory()->restArea()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'quantity' => 4]);

    visit("{$url}/seating/centers/{$center->id}/seats")
        ->click('a:has-text("Editar")')
        ->assertSee('Editar asiento')
        ->assertValue('#seat-quantity', '4')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertDontSee('Editar asiento')
        ->assertSee('4 × Silla ergonómica ajustable')
        ->assertNoJavaScriptErrors();
});

/**
 * The address of one of the person's Ley Silla pages (`$route`), the person, and the steps that take her there through the
 * entrance (she opens it without a session, enters with a link she asked for and lands back on it, showing `$text`).
 *
 * @return array{string, App\Modules\Organization\Models\Employee, Closure}
 */
function seatingPortal(string $route = 'portal.seating.show', string $text = 'Su trabajo de pie'): array
{
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Ruiz']);
    workIn($tenant);

    return [route($route, $tenant->slug, absolute: false), $ana, enteringTo($ana->id, $text)];
}

/**
 * Finding 14: what a Ley Silla screen of the person says about who sees it, in its header or its chip. An identified screen
 * never says «Confidencial» nor «Anónimo»; an anonymous one never says «Solo RH y la Comisión».
 */
function seesPrivacy(AwaitableWebpage $page, string $label): AwaitableWebpage
{
    $others = array_diff(['Solo RH y la Comisión', 'Anónimo', 'Confidencial'], [$label]);
    $page->assertSee($label);
    foreach ($others as $other) {
        $page->assertDontSee($other);
    }

    return $page;
}

// Finding 13, board SillaHub: the page is a list of tasks; nothing of health and no name on it.
it('shows the person their Ley Silla tasks, each opening its own screen', function (bool $dark, bool $mobile): void {
    [$url, , $enter] = seatingPortal();

    visitPage('seating/portal', $url, $dark, $mobile, $enter)
        ->assertSee('Su trabajo de pie')
        ->assertSee('Usted decide')
        ->assertSee('Cuéntenos de su trabajo de pie')
        ->assertSee('Es voluntario')
        ->assertSee('Avisar de un asiento dañado')
        ->assertSee('Es anónimo')
        ->assertDontSee('Espera su confirmación')
        ->assertDontSee('Ana Ruiz')
        ->assertDontSee('Acepto, quiero contestar');
})->with($looks);

it('puts the result that waits for the person first, with its badge', function (): void {
    [$url, $ana, $enter] = seatingPortal();
    RiskAssessment::factory()->signed()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id]);

    $enter(visit($url)->on()->mobile())
        ->assertSee('Espera su confirmación')
        ->assertSee('Confirme las medidas de su puesto')
        ->assertSee('1 pendiente')
        ->assertNoJavaScriptErrors();
});

// Board SillaConsent: first who sees the answers and that answering is voluntary; saying no costs the same as saying yes.
it('opens the two questions with the voluntary notice and two buttons of the same size', function (bool $dark, bool $mobile): void {
    [$url, , $enter] = seatingPortal('portal.seating.answers', 'Quién ve sus respuestas');

    $page = visitPage('seating/portal-answers', $url, $dark, $mobile, $enter)
        ->assertSee('Ley Silla · 2 preguntas')
        ->assertSee('Contestar es voluntario')
        ->assertSee('Quién ve sus respuestas')
        ->assertSee('Acepto, quiero contestar')
        ->assertSee('Prefiero no contestar')
        ->assertDontSee('Ana Ruiz')
        ->assertDontSee('Pregunta 1 de 2');
    seesPrivacy($page, 'Solo RH y la Comisión')
        ->assertScript('() => { const [yes, no] = [...document.querySelectorAll("a, button")].filter((el) => ["Acepto, quiero contestar", "Prefiero no contestar"].includes(el.textContent.trim())).map((el) => el.getBoundingClientRect()); return yes.height === no.height && yes.width === no.width && yes.height >= 44; }', true);
})->with($looks);

it('asks the two questions one at a time, never moving on alone, and sends them', function (bool $dark, bool $mobile): void {
    [$url, , $enter] = seatingPortal('portal.seating.answers', 'Quién ve sus respuestas');

    $page = visitPage('seating/portal-answers', $url, $dark, $mobile, $enter)
        ->click('@portal-accept')
        ->assertSee('Pregunta 1 de 2')
        ->assertSee('¿Cómo es el calzado que usa para trabajar?')
        ->click('input[name="footwear"][value="1"]')
        ->assertSee('Pregunta 1 de 2')
        ->press('Siguiente')
        ->assertSee('Pregunta 2 de 2')
        ->click('input[name="discomfort"][value="1"]')
        ->press('Enviar mis respuestas')
        ->assertSee('Gracias, quedó enviado')
        ->assertSee('La Comisión lo tomará en cuenta en su evaluación.')
        ->assertSee('Volver a Ley Silla')
        ->assertSee('Cambiar mis respuestas')
        ->assertNoJavaScriptErrors();
    seesPrivacy($page, 'Solo RH y la Comisión');
})->with(['light desktop' => [false, false], 'dark mobile' => [true, true]]);

// Board V3-Estados, «Portal sin conexión»: what the person answered stays on the phone and goes out when the connection is back.
it('keeps the answers when the connection drops and sends them when it is back', function (bool $dark, bool $mobile): void {
    [$url, $ana, $enter] = seatingPortal('portal.seating.answers', 'Quién ve sus respuestas');

    $page = visitPage('seating/portal-answers', $url, $dark, $mobile, $enter)
        ->click('@portal-accept')
        ->click('input[name="footwear"][value="1"]')
        ->press('Siguiente')
        ->click('input[name="discomfort"][value="2"]');
    // Every request fails as without a network until `__offline` is turned off.
    $page->script('() => { const send = XMLHttpRequest.prototype.send; window.__offline = true; XMLHttpRequest.prototype.send = function (...args) { if (window.__offline) { setTimeout(() => this.onerror?.(), 0); return; } send.apply(this, args); }; }');
    accessible($page->press('Enviar mis respuestas')
        ->assertSee('Sin conexión.')
        ->assertSee('Sus respuestas siguen en este teléfono y se envían al volver la conexión.')
        ->assertSee('Pregunta 2 de 2'), 1);

    expect(PersonInput::query()->withoutGlobalScopes()->count())->toBe(0);

    $page->script('() => { window.__offline = false; window.dispatchEvent(new Event("online")); }');
    $page->assertSee('Gracias, quedó enviado')->assertDontSee('Sin conexión.')->assertNoJavaScriptErrors();

    expect(PersonInput::query()->withoutGlobalScopes()->sole()->discomfort)->toBe(2)
        ->and(PersonInput::query()->withoutGlobalScopes()->sole()->employee_id)->toBe($ana->id);
})->with(['light desktop' => [false, false], 'dark mobile' => [true, true]]);

it('tells the person when they already answered, and lets them change the answers', function (): void {
    [$url, $ana] = seatingPortal('portal.seating.answers');
    PersonInput::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id]);

    visitPage('seating/portal-answers', $url, reach: enteringTo($ana->id, 'Gracias, quedó enviado'))
        ->assertSee('Nos contestó el')
        ->press('Cambiar mis respuestas')
        ->assertSee('Pregunta 1 de 2')
        ->assertNoJavaScriptErrors();
});

it('lets the person decline: back to the tasks, nothing kept', function (): void {
    [$url, , $enter] = seatingPortal('portal.seating.answers', 'Quién ve sus respuestas');

    $enter(visit($url))
        ->click('Prefiero no contestar')
        ->assertSee('Usted decide')
        ->assertDontSee('Pregunta 1 de 2')
        ->assertNoJavaScriptErrors();

    expect(PersonInput::query()->withoutGlobalScopes()->count())->toBe(0);
});

// Findings 13 to 15, board SillaAviso: anonymous, with no name on it; the report keeps neither who sends it nor their position.
it('reports a damaged seat from its own anonymous screen', function (bool $dark, bool $mobile): void {
    [$url, $ana, $enter] = seatingPortal('portal.seating.report', 'Qué asiento y qué le pasa');
    $position = StandingPosition::factory()->create(['tenant_id' => $ana->tenant_id, 'work_center_id' => $ana->work_center_id, 'name' => 'Cajera']);
    PositionAssignment::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id]);

    $page = visitPage('seating/portal-report', $url, $dark, $mobile, $enter)
        ->assertSee('Avisar de un asiento dañado')
        ->assertSee('No guardamos quién avisa')
        ->assertDontSee('Ana Ruiz')
        ->assertDontSee('Cajera');
    seesPrivacy($page, 'Anónimo')
        ->type('description', 'El respaldo de la silla de la caja 2 está flojo.')
        ->press('Avisar del asiento dañado')
        ->assertSee('Usted decide')
        ->assertNoJavaScriptErrors();

    $report = SeatReport::query()->withoutGlobalScopes()->sole();
    expect($report->description)->toBe('El respaldo de la silla de la caja 2 está flojo.')
        ->and(array_keys($report->getAttributes()))->not->toContain('position_id')->not->toContain('employee_id');
})->with(['light desktop' => [false, false], 'dark mobile' => [true, true]]);

/** @return array{string, App\Modules\Organization\Models\Employee, StandingPosition, WorkCenter} The panel's address, a person in a position, the position and its center; the user sits on the center's Comisión. */
function assessableCenter(): array
{
    [$url, $center] = seatingCenter();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    CommitteeAssignment::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'user_id' => auth()->id()]);
    $position = StandingPosition::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => 'Cajera']);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => 'Ana Ruiz']);
    PositionAssignment::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'position_id' => $position->id]);

    return [$url, $ana, $position, $center];
}

it('lists the people to assess with their state', function (bool $dark, bool $mobile): void {
    [$url, , , $center] = assessableCenter();

    visitPage('seating/assessments', "{$url}/seating/centers/{$center->id}/assessments", $dark, $mobile)
        ->assertSee('Evaluaciones')
        ->assertSee('Ana Ruiz')
        ->assertSee('Sin evaluar')
        ->assertSee('Evaluar');
})->with($looks);

it('shows the draft of an assessment with its eleven items and seven conditions', function (bool $dark, bool $mobile): void {
    [$url, $ana, $position, $center] = assessableCenter();
    $draft = RiskAssessment::factory()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $center->id]);

    visitPage('seating/assessment', "{$url}/seating/assessments/{$draft->id}", $dark, $mobile)
        ->assertSee('Ana Ruiz')
        ->assertSee('Registro de la Comisión')
        ->assertSee('Las siete condicionantes')
        ->assertSee('Calzado')
        ->assertSee('Firmar evaluación');
})->with($looks);

// Board LS-Evaluacion: beside the conditions, the points chosen so far; the level is computed when it is signed.
it('adds the points of the draft as the Comisión chooses them, and leaves the level to the signature', function (): void {
    [$url, $ana, $position, $center] = assessableCenter();
    $draft = RiskAssessment::factory()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $center->id]);

    visit("{$url}/seating/assessments/{$draft->id}")
        ->assertSeeIn('[aria-labelledby="score"]', '13')
        ->assertSee('Del puesto')
        ->assertSee('Sin respuesta de la persona')
        ->assertSee('El nivel de riesgo se calcula al firmar, con las tablas vigentes.')
        ->click('label:has(input[name="scores[footwear]"][value="3"])')
        ->assertSeeIn('[aria-labelledby="score"]', '16')
        ->assertNoJavaScriptErrors();
});

it('shows a signed assessment as final, with its result and the suggestion', function (bool $dark, bool $mobile): void {
    [$url, $ana, $position, $center] = assessableCenter();
    $signed = RiskAssessment::factory()->signed()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $center->id]);

    visitPage('seating/assessment', "{$url}/seating/assessments/{$signed->id}", $dark, $mobile)
        ->assertSee('7 de 21')
        // The date is written as a day, never as the year-month-day the server stores.
        ->assertScript('() => !/Firmada el \\d{4}-/.test(document.body.innerText)', true)
        ->assertSee('Sugerencia de Humetría')
        ->assertDontSee('Firmar evaluación')
        ->assertDontSee('Guardar borrador');
})->with($looks);

it('says what is missing when the Comisión tries to sign an incomplete assessment', function (): void {
    [$url, $ana, $position, $center] = assessableCenter();
    $draft = RiskAssessment::factory()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $center->id]);

    visit("{$url}/seating/assessments/{$draft->id}")
        ->press('Firmar evaluación')
        ->press('Firmar')
        ->assertSee('Falta completar para firmar')
        ->assertNoJavaScriptErrors();
});

it('lists the seat reports of a center, open and resolved', function (bool $dark, bool $mobile): void {
    [$url, , , $center] = assessableCenter();
    SeatReport::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'description' => 'La silla de la caja 2 está floja.']);

    visitPage('seating/reports', "{$url}/seating/centers/{$center->id}/reports", $dark, $mobile)
        ->assertSee('Reportes de asientos')
        ->assertSee('La silla de la caja 2 está floja.')
        ->assertSee('Abiertos')
        ->assertSee('Resueltos');
})->with($looks);

// Finding 34, board SillaAcuse: the result on its own screen, behind the proof (a whole screen, not a dialog); the level big,
// and «Confirmo que me informaron» stuck to the bottom at full width, the only main button.
it('shows the person the result of their assessment to confirm, after proving it is them', function (bool $dark, bool $mobile): void {
    [$url, $ana] = seatingPortal('portal.seating.acknowledgment');
    RiskAssessment::factory()->signed()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id]);
    Illuminate\Support\Facades\Notification::fake();
    $reach = fn (AwaitableWebpage $page): mixed => provedWithCode(enteringTo($ana->id, 'Confirme que es usted')($page), 'Resultado de su evaluación');

    $page = visitPage('seating/portal-acknowledgment', $url, $dark, $mobile, $reach)
        ->assertSee('Su nivel de riesgo')
        ->assertSee('Bajo')
        ->assertSee('Medidas para cuidarle')
        ->assertSee('Al confirmar, queda registrado que le informaron de este resultado.')
        ->assertDontSee('Acepto, quiero contestar')
        ->assertScript('() => document.querySelector("[role=dialog]") === null', true)
        ->assertScript('() => { const button = [...document.querySelectorAll("button")].find((el) => el.textContent.includes("Confirmo que me informaron")); const bar = button.parentElement.getBoundingClientRect(); return Math.abs(button.getBoundingClientRect().width - bar.width) < 1; }', true);
    seesPrivacy($page, 'Solo RH y la Comisión');
})->with($looks);

it('confirms from the result with no dialog, and says so on a screen of its own', function (): void {
    [$url, $ana] = seatingPortal('portal.seating.acknowledgment');
    RiskAssessment::factory()->signed()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id]);
    Illuminate\Support\Facades\Notification::fake();

    $page = provedWithCode(enteringTo($ana->id, 'Confirme que es usted')(visit($url)->on()->mobile()), 'Resultado de su evaluación')
        ->press('Confirmo que me informaron')
        ->assertSee('Gracias, quedó registrado')
        ->assertSee('que le informaron del resultado de su evaluación')
        ->assertScript('() => document.querySelector("[role=dialog]") === null', true)
        ->assertNoJavaScriptErrors();
    seesPrivacy($page, 'Solo RH y la Comisión');

    expect(App\Modules\Seating\Models\RiskAcknowledgment::query()->withoutGlobalScopes()->count())->toBe(1);
});

// The proof lasts 5 minutes: a person who lingers on the result gets the proof as the fallback dialog, and then it goes.
it('asks again for the proof in the dialog when the person lingers past its 5 minutes', function (): void {
    [$url, $ana] = seatingPortal('portal.seating.acknowledgment');
    RiskAssessment::factory()->signed()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id]);
    Illuminate\Support\Facades\Notification::fake();

    $page = provedWithCode(enteringTo($ana->id, 'Confirme que es usted')(visit($url)), 'Resultado de su evaluación');
    $this->travel(6)->minutes();
    $page->press('Confirmo que me informaron')
        ->assertPresent('[role=dialog]')
        ->assertSee('Confirme que es usted');

    expect(App\Modules\Seating\Models\RiskAcknowledgment::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('shows the referrals of a person on their assessment, with the form to add one', function (bool $dark, bool $mobile): void {
    [$url, $ana, $position, $center] = assessableCenter();
    $signed = RiskAssessment::factory()->signed()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $center->id]);
    MedicalReferral::factory()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $center->id, 'note' => 'Valoración en medicina del trabajo.']);

    visitPage('seating/assessment', "{$url}/seating/assessments/{$signed->id}", $dark, $mobile)
        ->assertSee('Canalización')
        ->assertSee('Se canalizó a atención médica')
        ->assertSee('Valoración en medicina del trabajo.')
        ->assertSee('Registrar');
})->with($looks);

it('shows the action plan with its measures and its pause agreements', function (bool $dark, bool $mobile): void {
    [$url, , $position, $center] = assessableCenter();
    PreventiveMeasure::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'position_id' => $position->id, 'kind' => 'task_rotation']);
    PauseAgreement::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'position_id' => $position->id]);

    // It opens on the measures; the pause agreements are the other tab, never under the board.
    visitPage('seating/plan', "{$url}/seating/centers/{$center->id}/plan", $dark, $mobile)
        ->assertSee('Plan de medidas y pausas')
        ->assertSee('Planeada')
        ->assertSee('Alternar tareas para cambiar de postura')
        ->assertDontSee('3 por turno de 10 min');
    visitPage('seating/plan', "{$url}/seating/centers/{$center->id}/plan?tab=agreements", $dark, $mobile)
        ->assertSee('3 por turno de 10 min')
        ->assertDontSee('Alternar tareas para cambiar de postura')
        ->press('Registrar acuerdo')
        ->assertSee('Registrar un acuerdo de pausas')
        ->assertSee('Arrastra la evidencia aquí o elígela');
})->with($looks);

it('follows a measure up in the side panel, opened from the board', function (): void {
    [$url, , $position, $center] = assessableCenter();
    PreventiveMeasure::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'position_id' => $position->id, 'kind' => 'task_rotation']);

    visit("{$url}/seating/centers/{$center->id}/plan")
        ->click('a:has-text("Dar seguimiento")')
        ->assertSee('Dar seguimiento: Alternar tareas para cambiar de postura')
        ->assertSee('Guardar seguimiento')
        ->press('Cancelar')
        // The header's button registers a new measure, not the one followed up.
        ->press('Registrar medida')
        ->assertSee('Registrar una medida')
        ->assertSee('Tipo de medida')
        ->assertNoJavaScriptErrors();
});

it('lets the Comisión propose a measure from the assessment', function (): void {
    [$url, $ana, $position, $center] = assessableCenter();
    $signed = RiskAssessment::factory()->signed()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $center->id]);

    visit("{$url}/seating/assessments/{$signed->id}")
        ->assertSee('Proponer una medida')
        ->assertSee('Sugerencia de Humetría')
        ->assertNoJavaScriptErrors();
});

it('lists the documents of a center with their incisos and the form to add one', function (bool $dark, bool $mobile): void {
    [$url, , , $center] = assessableCenter();
    SeatingDocument::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'title' => 'Acta de febrero', 'incisos' => ['B', 'C']]);

    visitPage('seating/documents', "{$url}/seating/centers/{$center->id}/documents", $dark, $mobile)
        ->assertSee('Acta de febrero')
        ->assertSee('Acta de la Comisión')
        ->assertSee('B, C')
        // C4: the file is dropped on or chosen from the zone, never the native field; the form opens in the side panel.
        ->press('Guardar documento')
        ->assertSee('Arrastra el PDF aquí o elígelo')
        ->assertSee('Guardar documento');
})->with($looks);

it('shows the regulation before it is drafted, with the notice that it is not legal advice', function (bool $dark, bool $mobile): void {
    [$url, , , $center] = assessableCenter();

    visitPage('seating/regulation', "{$url}/seating/centers/{$center->id}/regulation", $dark, $mobile)
        ->assertSee('no es asesoría legal')
        ->assertSee('Todavía no hay borrador')
        ->assertSee('Preparar borrador con los datos del centro');
})->with($looks);

it('shows a drafted regulation with its parts, its progress and the next step', function (bool $dark, bool $mobile): void {
    [$url, , , $center] = assessableCenter();
    InternalRegulation::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);

    visitPage('seating/regulation', "{$url}/seating/centers/{$center->id}/regulation", $dark, $mobile)
        ->assertSee('no es asesoría legal')
        ->assertSee('Borrador')
        ->assertSee('Registrar la firma de la comisión mixta')
        ->assertSee('Imprimir o guardar PDF');
})->with($looks);

it('drafts the regulation from the page', function (): void {
    [$url, , , $center] = assessableCenter();

    visit("{$url}/seating/centers/{$center->id}/regulation")
        ->press('Preparar borrador con los datos del centro')
        ->assertSee('Factores de riesgo')
        ->assertNoJavaScriptErrors();
});

it('opens the confidential survey of the seats with its first question about standing', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme']);
    $campaign = Campaign::factory()->active(now()->addDays(10)->toDateString())->create(['tenant_id' => $tenant->id, 'kind' => CampaignKind::SeatingSurvey, 'instruments' => ['seating.survey']]);
    $participant = Participant::factory()->create(['campaign_id' => $campaign->id, 'token_hash' => Participant::hashToken('the-token')]);
    ParticipantInstrument::factory()->create(['participant_id' => $participant->id, 'instrument' => 'seating.survey']);

    visitPage('campaigns/survey', '/survey/the-token', $dark, $mobile)
        ->assertSee('Encuesta de Ley Silla')
        ->assertSee('Confidencial');
})->with($looks);

it('offers to launch the survey of a center that has none', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();

    visitPage('seating/survey', "{$url}/seating/centers/{$center->id}/survey", $dark, $mobile)
        ->assertSee('Encuesta confidencial')
        ->assertSee('Aún no hay encuesta en este centro')
        ->press('Lanzar la encuesta')
        ->assertSee('Último día para contestar');
})->with($looks);

it('shows the closed survey counted per question, with the minimum of people', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();
    $survey = Campaign::factory()->closed()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'kind' => CampaignKind::SeatingSurvey, 'instruments' => ['seating.survey']]);
    $area = Area::factory()->create(['tenant_id' => $center->tenant_id, 'name' => 'Almacén']);
    AnonymousResponse::factory()->count(6)->create(['campaign_id' => $survey->id, 'area_id' => $area->id, 'instrument' => 'seating.survey', 'instrument_version' => 'dof-2025-07-17', 'answers' => surveyAnswers('yes')]);

    visitPage('seating/survey', "{$url}/seating/centers/{$center->id}/survey", $dark, $mobile)
        ->assertSee('Todo el centro de trabajo: 6 respuestas')
        ->assertSee('SS-01')
        ->assertSee('Sí 6 · No 0 · No aplica 0');
})->with($looks);

it('shows the board of a center with its thirteen requirements and its tabs', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();

    visitPage('seating/center', "{$url}/seating/centers/{$center->id}", $dark, $mobile)
        ->assertSee('Requisitos del centro')
        ->assertSee('R1')
        ->assertSee('R13')
        ->assertSee('Falta')
        ->assertSee('Inventario')
        ->assertSee('Encuesta');
})->with($looks);

it('opens the printed dossier and the printed regulation as sheets of their own, with nothing the policy of the page blocks', function (): void {
    [$url, $center] = seatingCenter();
    InternalRegulation::factory()->distributed()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);

    visit("{$url}/seating/centers/{$center->id}/dossier/print")
        ->assertSee('Expediente de Ley Silla para la inspección')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
    visit("{$url}/seating/centers/{$center->id}/regulation/print")
        ->assertSee('Reglamento interior')
        ->assertSee('Norma de uso del asiento')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('puts the letterhead on the Ley Silla dossier when it is printed', function (): void {
    [$url, $center] = seatingCenter();

    assertPrintLetterhead(visit("{$url}/seating/centers/{$center->id}/dossier")->assertSee('Expediente de Ley Silla'), $center->name);
});

it('shows the printable dossier of a center with a section per requirement and the fine note', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();
    InternalRegulation::factory()->distributed()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id]);

    visitPage('seating/dossier', "{$url}/seating/centers/{$center->id}/dossier", $dark, $mobile)
        ->assertSee('Expediente de Ley Silla para la inspección')
        ->assertSee('R10')
        ->assertSee('Folio del depósito: CFCRL-2026-0001')
        ->assertSee('Falta')
        ->assertSee('no fija una multa propia')
        ->assertSee('Imprimir o guardar PDF');
})->with($looks);

it('opens the dossier from the center page', function (): void {
    [$url, $center] = seatingCenter();

    visit("{$url}/seating/centers/{$center->id}")
        ->click('Expediente para inspección')
        ->assertSee('Expediente de Ley Silla para la inspección')
        ->assertNoJavaScriptErrors();
});

it('walks the critical path: the Comisión assesses, the person confirms and reports a seat from the phone, and RH reads the board and the dossier', function (): void {
    [$url, $ana, $position, $center] = assessableCenter();
    $draft = RiskAssessment::factory()->create([
        'tenant_id' => $center->tenant_id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $center->id,
        'scores' => ['standing_time' => 3, 'posture_change' => 2, 'surface' => 3, 'footwear' => 1, 'movement_space' => 2, 'discomfort' => 1, 'pauses' => 2],
        'other_aspects' => 'Ninguno.', 'verified_on' => now()->subDay()->toDateString(),
    ]);

    // The Comisión signs with its account's passkey (spec «Firma por documento» §7): it links one in Seguridad, on localhost,
    // where WebAuthn accepts the relying party, and then signs the assessment with a stroke and that key.
    Pest\Browser\Playwright\Playwright::setHost('localhost');
    $page = visit('/admin/settings/security')
        ->fill('password', 'password')
        ->press('@confirm-password-button')
        ->assertScript(pathBecomes('/admin/settings/security'), true);
    withFingerprintReader($page);
    config(['passkeys.relying_party_id' => 'localhost', 'passkeys.allowed_origins' => config('fortify.passkeys.allowed_origins')]);
    $page->press('Agregar llave')
        ->fill('#passkey-name', 'Llave de la Comisión')
        ->press('Registrar llave de acceso')
        ->waitForText('Llave de la Comisión');

    openPath($page, "{$url}/seating/assessments/{$draft->id}")
        ->press('Firmar evaluación')
        ->press('Firmar')
        ->waitForText('Firmar documento')
        ->assertSee('14 de 21');
    $pad = $page->page()->locator('canvas[aria-label="Recuadro para trazar la firma"]');
    $pad->dragTo($pad, ['sourcePosition' => ['x' => 40, 'y' => 40], 'targetPosition' => ['x' => 260, 'y' => 110]]);
    $page->click('Confirmar con mi llave')
        ->waitForText('Tu firma quedó registrada en su acta.')
        ->click('Volver')
        ->waitForText('Ver el acta de firma')
        ->assertSee('14 de 21')
        ->assertNoJavaScriptErrors();

    $slug = Tenant::query()->findOrFail($ana->tenant_id)->slug;
    $portal = route('portal.seating.show', $slug, absolute: false);

    Illuminate\Support\Facades\Notification::fake();
    $tasks = enteringTo($ana->id, 'Espera su confirmación')(visit($portal)->on()->mobile())
        ->click('Confirme las medidas de su puesto');

    // Entered with a link: the result asks first for a recent proof, a code by email (WorkerAccess), and then opens.
    provedWithCode($tasks, 'Resultado de su evaluación')
        ->press('Confirmo que me informaron')
        ->assertSee('Gracias, quedó registrado')
        ->click('Volver a Ley Silla')
        ->click('Avisar de un asiento dañado')
        ->type('description', 'El respaldo de la silla de la caja 2 está flojo.')
        ->press('Avisar del asiento dañado')
        ->assertNoJavaScriptErrors();

    expect(SeatReport::query()->where('work_center_id', $center->id)->sole()->description)->toBe('El respaldo de la silla de la caja 2 está flojo.');

    visit("{$url}/seating/centers/{$center->id}")
        ->assertSee('Requisitos del centro')
        ->assertSee('R8')
        ->assertNoJavaScriptErrors();

    visit("{$url}/seating/centers/{$center->id}/dossier")
        ->assertSee('Expediente de Ley Silla para la inspección')
        ->assertSee('1 persona con evaluación firmada')
        ->assertNoJavaScriptErrors();
});

it('shows the survey in progress and closes it before its last day', function (bool $dark, bool $mobile): void {
    [$url, $center] = seatingCenter();
    Campaign::factory()->active(now()->addDays(10)->toDateString())->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'kind' => CampaignKind::SeatingSurvey, 'instruments' => ['seating.survey']]);

    visitPage('seating/survey', "{$url}/seating/centers/{$center->id}/survey", $dark, $mobile)
        ->assertSee('La encuesta está en curso')
        ->assertSee('Cerrar la encuesta ahora');
})->with($looks);

it('writes the last day of the survey as a date, not as the year-month-day the server sends', function (): void {
    [$url, $center] = seatingCenter();
    Campaign::factory()->active('2026-11-25')->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'kind' => CampaignKind::SeatingSurvey, 'instruments' => ['seating.survey']]);

    visit("{$url}/seating/centers/{$center->id}/survey")
        ->assertSee('Cierra el 25 de noviembre de 2026')
        ->assertDontSee('2026-11-25');
});

it('says why the survey cannot be launched on a center with nobody in it', function (): void {
    [$url, $center] = seatingCenter();

    visit("{$url}/seating/centers/{$center->id}/survey")
        ->press('Lanzar la encuesta')
        ->click('#survey-closes-on')
        // The last day that can still be picked in the month on screen, or the first of the next one at the end of the month.
        ->assertScript('() => { const days = [...document.querySelectorAll("[role=gridcell] button:not([disabled])")]; if (days.length > 0) { days.at(-1).click(); return true; } document.querySelector(".rdp-button_next").click(); return new Promise((resolve) => setTimeout(() => { document.querySelector("[role=gridcell] button:not([disabled])").click(); resolve(true); }, 300)); }')
        ->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Este centro no tiene personas activas a quienes preguntar')
        ->assertNoJavaScriptErrors();
});

it('closes the survey from its page after asking', function (): void {
    [$url, $center] = seatingCenter();
    $survey = Campaign::factory()->active(now()->addDays(10)->toDateString())->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'kind' => CampaignKind::SeatingSurvey, 'instruments' => ['seating.survey']]);

    visit("{$url}/seating/centers/{$center->id}/survey")
        ->press('Cerrar la encuesta ahora')
        ->press('Cerrar encuesta')
        ->assertSee('Resultados protegidos')
        ->assertNoJavaScriptErrors();

    expect($survey->refresh()->status->value)->toBe('closed');
});

// Rediseño v2 (C7): the list of assessments with nobody to assess says why, and a search that found nobody says so instead.
it('tells a center with nobody to assess apart from a search that found nobody', function (): void {
    [$url, , , $center] = assessableCenter();
    $empty = WorkCenter::factory()->for(Tenant::query()->where('slug', 'acme')->firstOrFail())->create();

    visit("{$url}/seating/centers/{$empty->id}/assessments")
        ->assertSee('Sin personas que evaluar')
        ->assertDontSee('Nadie coincide')
        ->assertNoJavaScriptErrors();

    visit("{$url}/seating/centers/{$center->id}/assessments?q=Zeta")
        ->assertSee('Nadie coincide')
        ->assertDontSee('Sin personas que evaluar')
        ->assertNoJavaScriptErrors();
});

afterEach(function (): void {
    Pest\Browser\Playwright\Playwright::setHost(null);
});
