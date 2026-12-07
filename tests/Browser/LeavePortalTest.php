<?php

declare(strict_types=1);

use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveEntry;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * Ana, who reports to Beto in a company that uses Vacaciones, on a Monday at noon in Mexico City: 3 days left of her
 * 2025 period, which could already prescribe, and 14 of the 2026 one.
 *
 * @return array{ana: Employee, boss: Employee, url: string, enter: Closure}
 */
function leaveVacationsPortal(bool $periods = true): array
{
    test()->travelTo('2026-11-02 18:00:00');
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes Demo']);
    LeaveSetting::factory()->create(['tenant_id' => $tenant->id, 'tracking_since' => '2025-01-01']);
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Beto Ruiz']);
    $ana = Employee::factory()->reportingTo($boss)->create(['name' => 'Ana Solís']);

    if ($periods) {
        $older = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'years_of_service' => 1, 'anniversary_on' => '2025-03-15', 'statutory_days' => 12]);
        LeaveEntry::factory()->of($older)->taken(9)->create();
        LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'years_of_service' => 2, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14]);
    }

    workIn($tenant);

    // Ana opens her vacations without a session: she enters with a link she asked for and lands back on them, and proves it
    // is her with a code (asking for days takes a recent proof).
    return ['ana' => $ana, 'boss' => $boss, 'url' => '/me/acme/vacations', 'enter' => enteringProvedTo($ana->id, 'Mis vacaciones')];
}

// Boards LS-Portal and N037-Portal: one column, the person's own frame.
it('shows a person their days by period and what they asked for', function (bool $dark, bool $mobile): void {
    $portal = leaveVacationsPortal();
    LeaveRequest::factory()->rejected()->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id, 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-05', 'working_days' => 5]);

    LeaveRequest::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id, 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-22', 'working_days' => 2]);

    visitPage('leave/portal', $portal['url'], $dark, $mobile, $portal['enter'])
        ->assertSee('Mis vacaciones')
        // The person's own frame, even in a browser signed in to the panel: no sidebar, no top bar.
        ->assertNotPresent('[data-sidebar="sidebar"]')
        // One summary with the total, and the periods below it (there are two): the same figure is never said twice.
        ->assertSeeIn('section[aria-labelledby="leave-balance"]', 'Días disponibles')
        ->assertSeeIn('section[aria-labelledby="leave-balance"]', '17 días')
        ->assertSeeIn('section[aria-labelledby="leave-balance"]', 'Periodo 2025')
        ->assertSeeIn('section[aria-labelledby="leave-balance"]', 'Disfrútelos antes del 15 de septiembre de 2025.')
        ->assertSeeIn('section[aria-labelledby="leave-balance"]', 'Podría prescribir')
        ->assertSeeIn('section[aria-labelledby="leave-balance"]', 'Periodo 2026')
        // The form is not on the page: «Pedir días» is stuck to the foot and opens it.
        ->assertSee('Pedir días')
        ->assertDontSee('Enviar solicitud')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', '21 al 22 de diciembre de 2026 · 2 días laborables')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'Cancelar solicitud')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', '1 al 5 de junio de 2026 · 5 días laborables')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'Rechazada')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'Motivo: Cierre de mes')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

// With reduced motion the portal opens still, and its sheet only fades (auditoria-motion.md, prueba 7).
it('opens the portal and its sheet still with reduced motion', function (): void {
    $portal = leaveVacationsPortal();
    $page = ($portal['enter'])(visit($portal['url'], ['reducedMotion' => 'reduce'])->on()->mobile());

    $page->assertScript(movingWithReducedMotion(), '[]')
        ->press('Pedir días')
        ->assertScript(movingWithReducedMotion(), '[]')
        ->assertNoJavaScriptErrors();
});

it('tells a person with no days yet when they will have them', function (): void {
    visitPage('leave/portal', ($portal = leaveVacationsPortal(periods: false))['url'], reach: $portal['enter'])
        ->assertSee('Aún no tiene días disponibles')
        ->assertSee('Aún no ha pedido días.');
});

// Finding 32: with one period the summary already says it; a list under it would repeat the same figure.
it('says the days of a person with one period once', function (): void {
    $portal = leaveVacationsPortal(periods: false);
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id, 'years_of_service' => 2, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14]);

    visitPage('leave/portal', $portal['url'], reach: $portal['enter'])
        ->assertSeeIn('section[aria-labelledby="leave-balance"] p.tabular-nums', '14 días')
        ->assertSeeIn('section[aria-labelledby="leave-balance"]', 'Periodo 2026, de 14 días otorgados.')
        ->assertNotPresent('section[aria-labelledby="leave-balance"] li');
});

it('tells the person in usted when a typed day is no date', function (): void {
    $portal = leaveVacationsPortal();
    $page = visit($portal['url']);
    $portal['enter']($page);

    $page->press('Pedir días')
        ->fill('#leave-starts-on', '31/02/2018')
        ->keys('#leave-starts-on', 'Tab')
        ->assertSee('No es una fecha: escríbala como 07/10/2018.')
        ->assertDontSee('escríbela');
});

it('lets a person ask for days and see the request waiting', function (bool $dark, bool $mobile): void {
    $portal = leaveVacationsPortal();

    visitPage('leave/portal', $portal['url'], $dark, $mobile, $portal['enter'])
        ->press('Pedir días')
        // The form is a sheet over the page, with the days left in its first line, and its button is never off.
        ->assertSee('Le quedan 17 días disponibles.')
        ->assertButtonEnabled('Enviar solicitud')
        // The dates are picked in a calendar, never typed; it opens on the month of the first day it allows.
        ->click('#leave-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-09"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#leave-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-20"] button')
        ->assertScript(calendarClosed(), true)
        // The live summary: the days it is and what would be left.
        ->assertSee('Son 9 días laborables. Le quedarían 8.')
        // A reminder that never stops the request.
        ->assertSee('La ley le da derecho a 12 días seguidos de vacaciones. Dividirlos es decisión suya.')
        ->assertDontSee('No tiene días disponibles para estas fechas.')
        ->type('#leave-note', 'Viaje familiar')
        ->press('Enviar solicitud')
        ->assertSee('Enviamos su solicitud. Le avisaremos cuando la respondan.')
        // The sheet closes by itself and the page shows the request.
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'Solicitada')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', '9 al 20 de noviembre de 2026 · 9 días laborables')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    expect(LeaveRequest::query()->sole()->only(['employee_id', 'note', 'working_days']))->toBe(['employee_id' => $portal['ana']->id, 'note' => 'Viaje familiar', 'working_days' => 9]);
})->with($looks);

/**
 * A thumb on the grip, moved down by `by` px in ten steps and let go anywhere: it says whether the sheet is still open.
 * It takes a second, so it runs once (`runOnce()`): sent again, a second pull would answer the question the first one asked.
 */
function pullSheet(int $by): string
{
    return runOnce(<<<JS
        () => new Promise((resolve) => {
            const open = () => document.querySelector('[data-sheet-grip]') !== null;
            if (!open()) { resolve(false); return; }
            const grip = document.querySelector('[data-sheet-grip]').getBoundingClientRect();
            const at = (y) => ({ bubbles: true, pointerId: 1, isPrimary: true, pointerType: 'touch', clientX: grip.left + 40, clientY: y, button: 0, buttons: 1 });
            document.querySelector('[data-sheet-grip]').dispatchEvent(new PointerEvent('pointerdown', at(grip.top + 10)));
            let step = 0;
            const move = () => {
                step += 1;
                window.dispatchEvent(new PointerEvent('pointermove', at(grip.top + 10 + ({$by} * step) / 10)));
                if (step < 10) { setTimeout(move, 30); return; }
                window.dispatchEvent(new PointerEvent('pointerup', { ...at(grip.top + 10 + {$by}), buttons: 0 }));
                setTimeout(() => resolve(open()), 700);
            };
            setTimeout(move, 30);
        })
        JS);
}

// On a phone the form is a sheet from the bottom that the thumb pulls down to close (BottomSheet); a short pull goes back.
it('closes the sheet of a request when it is pulled down from its grip, and keeps it on a short pull', function (): void {
    $portal = leaveVacationsPortal();

    $page = visitPage('leave/portal', $portal['url'], false, true, $portal['enter'])
        ->press('Pedir días')
        ->assertPresent('[data-bottom-sheet][role="dialog"][aria-modal="true"]')
        // Let go short, it glides back up and stays; pulled far, it closes. (The pull says whether the sheet is still open.)
        ->assertScript(pullSheet(40), true)
        ->assertScript(pullSheet(260), false)
        ->assertMissing('[role="dialog"]')
        // Opened again, it starts in place, not where it was let go.
        ->press('Pedir días')
        ->assertScript(eventually('() => ["none", "matrix(1, 0, 0, 1, 0, 0)"].includes(getComputedStyle(document.querySelector("[data-bottom-sheet] > div")).transform)'), true)
        ->keys('[data-bottom-sheet]', 'Escape')
        ->assertMissing('[role="dialog"]')
        // Esc closes it too, and the focus goes back to the button that opened it.
        ->press('Pedir días')
        ->keys('[data-bottom-sheet]', 'Escape')
        ->assertMissing('[role="dialog"]')
        ->assertScript('() => document.activeElement?.textContent.includes("Pedir días")', true);

    // On a computer the same form is a dialog, without a grip.
    visit($portal['url'])->press('Pedir días')
        ->assertPresent('[data-slot="dialog-content"]')
        ->assertMissing('[data-sheet-grip]');
});

// A sheet with something written asks before it goes, as the panel's forms do (DiscardChangesDialog), in usted: a pull lets
// the sheet glide back up under the question, and Esc asks the same; untouched, it closes at once.
it('asks before a pull or Esc throws away what a person wrote in the sheet', function (): void {
    $portal = leaveVacationsPortal();

    visitPage('leave/portal', $portal['url'], false, true, $portal['enter'])
        ->press('Pedir días')
        ->type('#leave-note', 'Viaje familiar')
        ->assertScript(pullSheet(260), true)
        ->assertSee('¿Descartar los cambios?')
        ->assertSee('Lo que escribió se pierde si cierra ahora.')
        ->assertScript(eventually('() => ["none", "matrix(1, 0, 0, 1, 0, 0)"].includes(getComputedStyle(document.querySelector("[data-bottom-sheet] > div")).transform)'), true)
        ->press('Seguir editando')
        ->assertValue('#leave-note', 'Viaje familiar')
        // Once the question has gone (until then Esc is still its own), Esc asks the same.
        ->assertScript(eventually('() => document.querySelectorAll("[role=dialog]").length === 1'), true)
        ->keys('#leave-note', 'Escape')
        ->assertSee('¿Descartar los cambios?')
        ->press('Descartar')
        ->assertMissing('[data-bottom-sheet]')
        ->assertNoJavaScriptErrors();
});

// Turning the phone or widening the window while the sheet is open keeps it a sheet: a dialog in its place would start the form over.
it('keeps the sheet and what was written when the window changes width while it is open', function (): void {
    $portal = leaveVacationsPortal();

    visitPage('leave/portal', $portal['url'], false, true, $portal['enter'])
        ->press('Pedir días')
        ->type('#leave-note', 'Viaje familiar')
        ->resize(1350, 900)
        // The window is wide now, and a moment after it the sheet is still the one that was open.
        ->assertScript('() => new Promise((resolve) => setTimeout(() => resolve(window.matchMedia("(max-width: 767px)").matches === false && document.querySelector("[data-bottom-sheet]") !== null), 400))', true)
        ->assertValue('#leave-note', 'Viaje familiar');
});

it('says a person has no days for the dates and still lets them send the request', function (): void {
    $portal = leaveVacationsPortal(periods: false);

    visitPage('leave/portal', $portal['url'], reach: $portal['enter'])
        ->press('Pedir días')
        ->click('#leave-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-09"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#leave-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-10"] button')
        ->assertScript(calendarClosed(), true)
        ->assertSee('Son 2 días laborables.')
        ->assertSee('No tiene días disponibles para estas fechas. Puede enviar la solicitud; quien la apruebe lo verá.')
        ->press('Enviar solicitud')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'Solicitada')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'No tenía días disponibles al pedirla; quien la apruebe lo verá.');

    expect(LeaveRequest::query()->sole()->had_balance)->toBeFalse();
});

it('says why dates cannot be asked as soon as they are picked', function (): void {
    visitPage('leave/portal', ($portal = leaveVacationsPortal())['url'], reach: $portal['enter'])
        ->press('Pedir días')
        ->click('#leave-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-07"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#leave-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-08"] button')
        ->assertScript(calendarClosed(), true)
        ->assertSee('Esas fechas no incluyen ningún día laborable.')
        ->assertDontSee('días laborables.');
});

it('tells the person in usted that days before they were hired cannot be asked (criterio C-04)', function (): void {
    $portal = leaveVacationsPortal();
    $portal['ana']->update(['hired_on' => '2026-11-10']);

    visitPage('leave/portal', $portal['url'], mobile: true, reach: $portal['enter'])
        ->press('Pedir días')
        ->click('#leave-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-04"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#leave-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-05"] button')
        ->assertScript(calendarClosed(), true)
        ->assertSee('Esas fechas son anteriores a su ingreso.')
        ->assertNoJavaScriptErrors();
});

it('lets a person ask for a leave of the company, which uses none of their days', function (): void {
    $portal = leaveVacationsPortal();
    LeaveType::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'name' => 'Paternidad']);

    visitPage('leave/portal', $portal['url'], reach: $portal['enter'])
        ->press('Pedir días')
        ->click('#leave-type')
        ->click('[role="option"]:has-text("Paternidad")')
        ->click('#leave-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-09"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#leave-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-10"] button')
        ->assertScript(calendarClosed(), true)
        ->assertSee('Son 2 días laborables.')
        ->assertDontSee('La ley le da derecho a 12 días seguidos')
        ->press('Enviar solicitud')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'Paternidad')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'Solicitada');
});

it('lets a person cancel a request of theirs, after asking', function (bool $dark, bool $mobile): void {
    $portal = leaveVacationsPortal();
    $request = LeaveRequest::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'employee_id' => $portal['ana']->id]);

    visitPage('leave/portal', $portal['url'], $dark, $mobile, $portal['enter'])
        ->press('Cancelar solicitud')
        ->assertSee('¿Cancelar esta solicitud?')
        // The answer that goes ahead is the dialog's submit: its text has a comma, which a text selector would split.
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Su solicitud quedó cancelada.')
        ->assertSeeIn('section[aria-labelledby="leave-requests"]', 'Cancelada')
        ->assertDontSee('Cancelar solicitud')
        ->assertNoJavaScriptErrors();

    expect($request->refresh()->status->value)->toBe('cancelled');
})->with($looks);

// E-02: the start of the person's pages lists their tools, and every tool leads back to it.
it('leads from the start of the person\'s pages to vacations and back', function (bool $dark, bool $mobile): void {
    $portal = leaveVacationsPortal();
    $home = preg_replace('#/vacations$#', '', $portal['url']) ?? '';
    $enter = enteringTo($portal['ana']->id, ', Ana');

    // The start is Marcar, the Inicio, which lists the person's tools.
    visitPage('attendance/punch', $home, $dark, $mobile, $enter)
        ->assertSee(', Ana')
        ->assertSee('Mis vacaciones')
        ->assertDontSee('teletrabajo')
        ->click('Mis vacaciones')
        ->assertSee('Días disponibles')
        ->click('Atrás')
        ->assertSee(', Ana')
        ->assertSee('Mis vacaciones')
        ->assertNoJavaScriptErrors();
})->with($looks);

// E-10 and E-11: days asked for and not answered are told apart, and what was sent leaves nothing to send twice.
it('tells the days waiting for an answer and leaves nothing to send twice', function (): void {
    $portal = leaveVacationsPortal();

    $page = visitPage('leave/portal', $portal['url'], reach: $portal['enter'])
        ->press('Pedir días')
        ->click('#leave-starts-on')
        ->click('[data-state="open"] [data-day="2026-11-09"] button')
        ->assertScript(calendarClosed(), true)
        ->click('#leave-ends-on')
        ->click('[data-state="open"] [data-day="2026-11-20"] button')
        ->press('Enviar solicitud')
        ->assertSee('Enviamos su solicitud.')
        ->assertSeeIn('section[aria-labelledby="leave-balance"]', '9 días en espera de respuesta')
        // The sheet is gone: there is no second «Enviar solicitud» to tap.
        ->assertMissing('[role="dialog"]');

    $page->assertDontSee('Seleccione')->assertNoJavaScriptErrors();
});

// Finding 32: sending it without dates is answered where it is asked, with the button on.
it('asks for the dates when a person sends the request without them', function (): void {
    $portal = leaveVacationsPortal();

    visitPage('leave/portal', $portal['url'], reach: $portal['enter'])
        ->press('Pedir días')
        ->press('Enviar solicitud')
        ->assertSee('El campo fecha de inicio es obligatorio.')
        ->assertSee('El campo fecha de fin es obligatorio.');

    expect(LeaveRequest::query()->count())->toBe(0);
});
