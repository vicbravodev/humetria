<?php

declare(strict_types=1);

use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;

/** RH's panel with Bob, who has no schedule yet. */
function timePanel(): string
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Norte']);
    EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Bob Díaz', 'job_title' => 'Almacenista']);

    return $url;
}

it('takes a time typed short or pasted in 12 hours, writes it as HH:mm and saves it', function (): void {
    $url = timePanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('Personalizar días')
        ->assertAttribute('#schedule-start-1', 'type', 'text')
        ->type('#schedule-start-1', '730')
        ->keys('#schedule-start-1', 'Tab')
        ->assertValue('#schedule-start-1', '07:30')
        ->fill('#schedule-start-2', ' 7:30 p. m. ')
        ->keys('#schedule-start-2', 'Tab')
        ->assertValue('#schedule-start-2', '19:30')
        ->click('Guardar horario')
        ->waitForText('Horario de Bob Díaz guardado.')
        ->assertNoJavaScriptErrors();

    $bob = Employee::query()->withoutGlobalScopes()->where('name', 'Bob Díaz')->sole();
    workIn(Tenant::query()->where('slug', 'acme')->sole());
    expect(AttendanceSchedule::query()->where('employee_id', $bob->id)->sole()->starts_by_weekday)
        ->toMatchArray([1 => 450, 2 => 1170]);
});

it('moves the time a quarter of an hour with the arrow keys, from 08:00 when empty', function (): void {
    $url = timePanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('Personalizar días')
        ->keys('#schedule-start-3', 'ArrowUp')
        ->assertValue('#schedule-start-3', '08:00')
        ->keys('#schedule-start-3', ['ArrowUp', 'ArrowUp'])
        ->assertValue('#schedule-start-3', '08:30')
        ->keys('#schedule-start-3', 'ArrowDown')
        ->assertValue('#schedule-start-3', '08:15');
});

it('says when the text is no time, once the field is left', function (): void {
    $url = timePanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('Personalizar días')
        ->fill('#schedule-start-4', '25:00')
        ->assertDontSee('No es una hora')
        ->keys('#schedule-start-4', 'Tab')
        ->assertSee('No es una hora: escríbela como 07:30.')
        ->assertAttribute('#schedule-start-4', 'aria-invalid', 'true');
});

it('says under the field what time of day it holds, so 6:58 is not taken for the evening', function (): void {
    $url = timePanel();

    visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('Personalizar días')
        ->assertMissing('#schedule-start-1-reading')
        ->fill('#schedule-start-1', '658')
        ->assertSeeIn('#schedule-start-1-reading', '6:58 de la mañana')
        ->assertAttributeContains('#schedule-start-1', 'aria-describedby', 'schedule-start-1-reading')
        ->fill('#schedule-start-1', '18:58')
        ->assertSeeIn('#schedule-start-1-reading', '6:58 de la tarde')
        ->fill('#schedule-start-1', '25:00')
        ->assertMissing('#schedule-start-1-reading')
        ->assertNoJavaScriptErrors();
});

/** RH's panel on Bob's schedule, day by day. */
function timeSheet(): mixed
{
    $url = timePanel();

    return visit("{$url}/attendance/schedules")
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('Personalizar días');
}

const GRID = '[data-slot="time-grid"]';

function choice(string $pick): string
{
    return GRID." [data-pick=\"{$pick}\"]";
}

it('lets the hour be picked from a grid that says a.m. or p.m., and the minutes after it, to the minute', function (): void {
    timeSheet()
        ->click('#schedule-start-1')
        ->assertSeeIn(choice('hour-18'), '6 pm')
        ->assertSeeIn(choice('hour-6'), '6 am')
        ->assertDisabled(choice('minute-55'))
        ->assertDisabled(GRID.' button:has-text("Un minuto más")')
        ->click(choice('hour-18'))
        ->assertValue('#schedule-start-1', '18:00')
        ->click(choice('minute-55'))
        ->click(GRID.' button:has-text("Un minuto más")')
        ->assertValue('#schedule-start-1', '18:56')
        ->assertSeeIn('#schedule-start-1-reading', '6:56 de la tarde')
        ->assertAttribute(choice('hour-18'), 'aria-pressed', 'true')
        ->keys(choice('hour-18'), 'Escape')
        ->assertMissing(GRID)
        ->assertPresent('#schedule-start-1:focus')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});

it('shows the whole grid on a computer without scrolling, minutes beside the hours', function (int $width, int $height): void {
    timeSheet()
        ->resize($width, $height)
        ->click('#schedule-start-3')
        ->assertScript(eventually('() => { const box = document.querySelector("[data-slot=popover-content]"); const edge = box.getBoundingClientRect(); return box.scrollHeight <= box.clientHeight + 1 && edge.top >= 0 && edge.left >= 0 && edge.bottom <= window.innerHeight && edge.right <= window.innerWidth; }'), true)
        ->assertScript('() => [...document.querySelectorAll("[data-slot=time-grid] [data-pick]")].every((b) => { const box = b.getBoundingClientRect(); return b.offsetWidth >= 44 && b.offsetHeight >= 44; })', true)
        ->click(choice('hour-10'))
        ->click(choice('minute-30'))
        // «30 min» reads in one line, beside its two buttons.
        ->assertScript('() => { const [less, more] = [...document.querySelectorAll("[data-slot=time-grid] output ~ button, [data-slot=time-grid] button:has(+ output)")]; const said = document.querySelector("[data-slot=time-grid] output").getBoundingClientRect(); return said.height < 36 && said.left >= less.getBoundingClientRect().right && said.right <= more.getBoundingClientRect().left; }', true);
})->with([[768, 768], [1350, 800]]);

it('keeps the hours and the start of a day level, with the time in words under its field only', function (): void {
    timeSheet()
        ->fill('#schedule-start-1', '0900')
        ->assertSeeIn('#schedule-start-1-reading', '9:00 de la mañana')
        ->assertScript('() => Math.abs(document.querySelector("#schedule-day-1").getBoundingClientRect().top - document.querySelector("#schedule-start-1").closest("[data-slot=input-group]").getBoundingClientRect().top) <= 1', true);
});

it('keeps the typing: a click opens the grid and leaves the cursor in the field', function (): void {
    timeSheet()
        ->click('#schedule-start-1')
        ->assertPresent(GRID)
        ->assertPresent('#schedule-start-1:focus')
        ->type('#schedule-start-1', '1858')
        ->keys('#schedule-start-1', 'Tab')
        ->assertValue('#schedule-start-1', '18:58');
});

it('reaches the grid with the keyboard, from its button or Alt and the arrow down, and the arrows walk it', function (): void {
    timeSheet()
        ->keys('#schedule-start-1', 'Alt+ArrowDown')
        ->assertPresent(choice('hour-8').':focus')
        ->keys(choice('hour-8'), 'ArrowRight')
        ->keys(choice('hour-9'), 'ArrowDown')
        ->assertPresent(choice('hour-15').':focus')
        ->keys(choice('hour-15'), 'Enter')
        ->assertValue('#schedule-start-1', '15:00')
        ->keys(choice('hour-15'), 'Escape')
        ->click('[data-slot="time-picker"]:has(#schedule-start-2) button')
        ->assertPresent(choice('hour-8').':focus');
});

/** The same sheet of Bob's schedule on a phone. */
function timePhone(bool $dark = false): mixed
{
    $url = timePanel();

    return visitPage('attendance/schedules', "{$url}/attendance/schedules", $dark, true)
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('Personalizar días');
}

const PHONE_SHEET = '[role="dialog"]:has(#schedule-start-1-typed)';

it('opens a sheet on a phone, where the hour and the minutes are tapped and «Listo» closes it', function (bool $dark): void {
    $page = timePhone($dark)
        ->assertAttribute('#schedule-start-1', 'readonly', '')
        ->click('#schedule-start-1')
        ->assertSeeIn(PHONE_SHEET.' h2', 'Entrada del lunes')
        ->assertSeeIn(PHONE_SHEET, 'Toca la hora y después los minutos.')
        ->click(choice('hour-18'))
        ->click(choice('minute-55'))
        ->assertSeeIn('#schedule-start-1-typed-reading', '6:55 de la tarde')
        ->assertScript('() => [...document.querySelectorAll("[data-slot=time-grid] button")].every((b) => b.getBoundingClientRect().height >= 44 && b.getBoundingClientRect().width >= 44)', true);

    pageIsHealthy($page, true)
        ->press('Listo')
        ->assertMissing(PHONE_SHEET)
        ->assertValue('#schedule-start-1', '18:55')
        ->assertSeeIn('#schedule-start-1-reading', '6:55 de la tarde');
})->with(['light' => false, 'dark' => true]);

it('takes the time typed in the phone sheet too, says why a text is none, and clears an optional time', function (): void {
    timePhone()
        ->click('#schedule-start-1')
        ->fill('#schedule-start-1-typed', '658')
        ->assertSeeIn('#schedule-start-1-typed-reading', '6:58 de la mañana')
        ->fill('#schedule-start-1-typed', '25:00')
        ->keys('#schedule-start-1-typed', 'Tab')
        ->assertSeeIn(PHONE_SHEET, 'No es una hora: escríbela como 07:30.')
        ->press('Borrar')
        ->assertMissing(PHONE_SHEET)
        ->assertValue('#schedule-start-1', '');
});

it('drops a text it could not read once the hour is tapped in the grid of the phone sheet', function (): void {
    timePhone()
        ->click('#schedule-start-1')
        ->fill('#schedule-start-1-typed', '25:00')
        ->click(choice('hour-18'))
        ->assertValue('#schedule-start-1-typed', '18:00')
        ->assertDontSee('No es una hora')
        ->press('Listo')
        ->assertValue('#schedule-start-1', '18:00');
});

it('drops it too with «Borrar», so the sheet opens empty again', function (): void {
    timePhone()
        ->click('#schedule-start-1')
        ->fill('#schedule-start-1-typed', '25:00')
        ->press('Borrar')
        ->assertMissing(PHONE_SHEET)
        ->click('#schedule-start-1')
        ->assertValue('#schedule-start-1-typed', '')
        ->assertDontSee('No es una hora');
});

it('ties the phone sheet text to why it is not taken', function (): void {
    timePhone()
        ->click('#schedule-start-1')
        ->fill('#schedule-start-1-typed', '25:00')
        ->keys('#schedule-start-1-typed', 'Tab')
        ->assertAttributeContains('#schedule-start-1-typed', 'aria-describedby', 'schedule-start-1-typed-problem');
});

it('hides the time it says in words and counts in minutes from the recording of the panel', function (): void {
    timeSheet()
        ->fill('#schedule-start-1', '658')
        ->assertAttributeContains('#schedule-start-1-reading', 'class', 'ph-mask')
        ->click('#schedule-start-1')
        ->assertAttributeContains(GRID.' output', 'class', 'ph-mask')
        ->keys('#schedule-start-1', 'Escape')
        ->assertMissing(GRID)
        ->resize(375, 812)
        ->click('#schedule-start-1')
        ->assertAttributeContains('#schedule-start-1-typed-reading', 'class', 'ph-mask');
});

it('changes the field only with «Listo»: leaving the phone sheet any other way keeps the time it had', function (): void {
    $page = typeTime(timePhone(), '#schedule-start-1', '09:00');

    $page->click('#schedule-start-1')
        ->click(choice('hour-18'))
        ->assertValue('#schedule-start-1-typed', '18:00')
        ->assertValue('#schedule-start-1', '09:00')
        ->keys(choice('hour-18'), 'Escape')
        ->assertMissing(PHONE_SHEET)
        ->assertValue('#schedule-start-1', '09:00')
        ->click('#schedule-start-1')
        ->assertValue('#schedule-start-1-typed', '09:00');
});

it('keeps the phone sheet open on «Listo» while its text is no time, and never empties the field with it', function (): void {
    $page = typeTime(timePhone(), '#schedule-start-1', '09:00');

    $page->click('#schedule-start-1')
        ->fill('#schedule-start-1-typed', '99')
        ->press('Listo')
        ->assertSeeIn(PHONE_SHEET, 'No es una hora: escríbela como 07:30.')
        ->assertValue('#schedule-start-1', '09:00')
        ->keys('#schedule-start-1-typed', 'Escape')
        ->assertMissing(PHONE_SHEET)
        ->click('#schedule-start-1')
        ->assertValue('#schedule-start-1-typed', '09:00')
        ->assertDontSee('No es una hora');
});

it('names each hour of the grid for a screen reader with its part of the day', function (): void {
    timeSheet()
        ->click('#schedule-start-1')
        ->assertAttribute(choice('hour-0'), 'aria-label', '00 horas, 12 de la noche')
        ->assertAttribute(choice('hour-18'), 'aria-label', '18 horas, 6 de la tarde')
        ->assertAttribute(choice('minute-5'), 'aria-label', '05 minutos');
});

it('fits the phone sheet on a 320 px screen, with every choice 44 px to touch', function (): void {
    $page = timePhone()->resize(320, 568);

    $page->click('#schedule-start-1')
        ->assertScript(eventually('() => [...document.querySelectorAll("[data-slot=time-grid] button")].every((b) => { const box = b.getBoundingClientRect(); return box.width >= 44 && box.height >= 44 && box.right <= window.innerWidth; })'), true)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        // «12 pm» stays inside its button, with air at both sides.
        ->assertScript('() => [...document.querySelectorAll("[data-slot=time-grid] button span")].every((note) => note.getBoundingClientRect().width <= note.parentElement.clientWidth - 2)', true)
        ->press('Listo')
        ->assertMissing(PHONE_SHEET);
});

it('fits the time fields on a phone, with a numeric keyboard and 44 px to touch', function (bool $dark): void {
    $url = timePanel();

    visitPage('attendance/schedules', "{$url}/attendance/schedules", $dark, true)
        ->click('[aria-label="Acciones de Bob Díaz"]')
        ->click('Fijar horario')
        ->click('Personalizar días')
        ->assertAttribute('#schedule-start-1', 'inputmode', 'numeric')
        ->assertScript('() => document.querySelector("#schedule-start-1").closest("[data-slot=input-group]").getBoundingClientRect().height >= 44', true)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
})->with(['light' => false, 'dark' => true]);
