<?php

declare(strict_types=1);

use App\Modules\Leave\Models\LeaveHoliday;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Tenancy\Models\Tenant;
use Pest\Browser\Api\AwaitableWebpage;

require_once __DIR__.'/form-sheet-helpers.php';

// Light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * The company tracks vacations since 1 March 2026, has a type of its own and one holiday; returns the address of the settings.
 */
function leaveSettingsBrowserSetup(): string
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    LeaveSetting::factory()->create(['tenant_id' => $tenant->id, 'tracking_since' => '2026-03-01']);
    LeaveType::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Mudanza']);
    LeaveHoliday::factory()->create(['tenant_id' => $tenant->id, 'date' => '2026-11-12', 'name' => 'Aniversario de la empresa']);

    return "{$url}/vacations/settings";
}

it('shows the leave types of the law and of the company', function (bool $dark, bool $mobile): void {
    visitPage('leave/settings', leaveSettingsBrowserSetup(), $dark, $mobile)
        ->assertSee('Configuración')
        ->assertSee('Maternidad')
        ->assertSee('De la ley')
        ->assertSee('Mudanza')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with($looks);

it('lists the holidays of the company', function (): void {
    visitPage('leave/settings', leaveSettingsBrowserSetup().'?tab=holidays')
        ->assertSee('Aniversario de la empresa')
        ->assertSee('12 de noviembre de 2026')
        ->assertNoJavaScriptErrors();
});

it('shows since which day the periods are granted and the working week', function (): void {
    visitPage('leave/settings', leaveSettingsBrowserSetup().'?tab=week')
        ->assertSee('Los periodos se otorgan desde el 1 de marzo de 2026')
        ->assertSee('De lunes a viernes')
        ->assertNoJavaScriptErrors();
});

it('adds and changes a leave type and adds a holiday in the side panel, the whole width of a phone', function (bool $mobile): void {
    $url = leaveSettingsBrowserSetup();
    $open = fn (string $tab = ''): AwaitableWebpage => ($mobile ? visit($url.$tab)->on()->mobile() : visit($url.$tab))->assertNoJavaScriptErrors();

    assertFormSheet($open()->press('Nuevo tipo de permiso'), $mobile);
    assertFormSheet($open()->press('Cambiar'), $mobile);
    assertFormSheet($open('?tab=holidays')->press('Nuevo día festivo'), $mobile);
})->with(['desktop' => false, 'mobile' => true]);

// Closing a form with changes asks first (decisiones.md, «Acabado fino y movimiento»): Escape, the X or «Cancelar» show
// «¿Descartar los cambios?» with the focus on «Seguir editando», which keeps what was written. A change made only in a
// date picker counts too. Without changes the panel closes at once (assertFormSheet).
it('asks before closing a side panel with changes, and keeps them when the person goes on', function (): void {

    visit(leaveSettingsBrowserSetup().'?tab=holidays')
        ->press('Nuevo día festivo')
        ->type('#holiday-name', 'Día de la fundación')
        ->keys('#holiday-name', 'Escape')
        ->assertSee('¿Descartar los cambios?')
        ->assertPresent(FORM_SHEET)
        ->assertScript('() => document.activeElement?.textContent', 'Seguir editando')
        ->keys(':focus', 'Escape')
        ->assertScript(eventually('() => document.querySelector(\'[data-slot="dialog-content"]\') === null && document.activeElement?.id === "holiday-name" && document.activeElement.value === "Día de la fundación"'), true)
        ->click(FORM_SHEET.' button:has-text("Cancelar")')
        ->assertSee('¿Descartar los cambios?')
        ->click('[data-slot="dialog-content"] button:has-text("Descartar")')
        ->assertScript('() => new Promise((resolve) => setTimeout(() => resolve(document.querySelector(\'[data-slot="sheet-content"]\') === null), 500))', true)
        ->press('Nuevo día festivo')
        ->type('#holiday-date', '24122026')
        ->keys('#holiday-date', 'Tab')
        ->keys(':focus', 'Escape')
        ->assertSee('¿Descartar los cambios?')
        ->assertNoJavaScriptErrors();
});

it('adds a leave type from its dialog', function (): void {
    visitPage('leave/settings', leaveSettingsBrowserSetup())
        ->press('Nuevo tipo de permiso')
        ->fill('#type-name', 'Matrimonio')
        ->press('Guardar')
        ->assertSee('Matrimonio')
        ->assertNoJavaScriptErrors();
});

// The question takes the focus a moment before it listens to Escape (Radix adds its listener once it is the top layer, a
// render later): an Escape in that moment reaches the panel. It answers the question all the same, as «Seguir editando»
// does, instead of asking again and being lost (it failed the CI on a busy runner).
it('keeps the changes when Escape reaches the side panel the moment the question appears', function (): void {
    visit(leaveSettingsBrowserSetup().'?tab=holidays')
        ->press('Nuevo día festivo')
        ->type('#holiday-name', 'Día de la fundación')
        ->assertScript(runOnce(<<<'JS'
            () => new Promise((resolve) => {
                const escape = (element) => element.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
                escape(document.querySelector('#holiday-name'));
                const pressAgain = () => {
                    if (document.activeElement?.textContent !== 'Seguir editando') {
                        setTimeout(pressAgain, 0);

                        return;
                    }
                    escape(document.activeElement);
                    const start = performance.now();
                    const check = () => {
                        const answered = document.querySelector('[data-slot="dialog-content"]') === null;
                        answered || performance.now() - start > 10000 ? resolve(answered) : requestAnimationFrame(check);
                    };
                    check();
                };
                pressAgain();
            })
            JS), true)
        ->assertPresent(FORM_SHEET)
        ->assertValue('#holiday-name', 'Día de la fundación')
        ->assertNoJavaScriptErrors();
});
