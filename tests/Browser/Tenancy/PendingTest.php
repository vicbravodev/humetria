<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

it('lists what waits for the person, by tool, each with the way to resolve it', function (bool $dark, bool $mobile): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 12:00', 'America/Mexico_City'));
    signInToPanel();
    tagPendingWork(
        pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28', '2026-12-03', 'Solicitud de 5 días (15 al 19 dic)')]),
        pendingWorkSource('complaints', [pendingRow('complaints', '2026-11-26', title: 'Caso nuevo en el canal')]),
    );

    visitPage('tenancy/pending', '/admin/acme/pending', $dark, $mobile)
        ->assertSee('Pendientes')
        ->assertSee('Lo que espera tu respuesta, de todas las herramientas, en un solo lugar.')
        ->assertSee('Todo')
        ->assertSee('Vacaciones')
        ->assertSee('Quejas')
        ->assertSee('Solicitud de 5 días (15 al 19 dic)')
        ->assertSee('Vence el 3 dic')
        ->assertSee('hace 3 días')
        ->assertSee('Revisar');
})->with($looks);

it('says that nothing waits, and that what arrives shows here', function (bool $dark, bool $mobile): void {
    signInToPanel();
    tagPendingWork(pendingWorkSource('vacations', []));

    visitPage('tenancy/pending', '/admin/acme/pending', $dark, $mobile)
        ->assertSee('No tienes pendientes.')
        ->assertSee('Lo nuevo aparece aquí en cuanto llegue.');
})->with($looks);

it('lets the time and the action of a row with no one named start at the edge of its card on a phone', function (): void {
    signInToPanel();
    tagPendingWork(pendingWorkSource('recruitment', [new App\Data\PendingItem('recruitment', 'Oferta: Analista de nómina', null, null, '2026-11-28', null, '/admin/acme/recruitment', 'Revisar')]));

    // The empty «De quién» takes no place: «Desde» lines up under the title, not one gap to its right.
    visit('/admin/acme/pending')->on()->mobile()
        ->assertScript('() => { const cells = [...document.querySelectorAll("main tbody tr:first-child td")]; return Math.abs(cells[3].getBoundingClientRect().left - cells[1].getBoundingClientRect().left) < 1; }', true);
});

it('centers the count of Pendientes on its row in the sidebar, on a short screen too', function (int $height): void {
    signInToPanel();
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));

    visit('/admin/acme/pending')->resize(1350, $height)
        ->assertScript('() => { const badge = document.querySelector(\'[data-sidebar="sidebar"] [data-sidebar="menu-badge"]\').getBoundingClientRect(); const row = document.querySelector(\'[data-sidebar="sidebar"] a[href$="/pending"]\').getBoundingClientRect(); return Math.abs((badge.top + badge.height / 2) - (row.top + row.height / 2)) <= 1; }', true);
})->with([800, 1000]);

it('names the tool above what waits while the screen is too narrow for its own column', function (): void {
    signInToPanel();
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28', title: 'Solicitud de 5 días (15 al 19 dic)')]));

    visit('/admin/acme/pending')->resize(1024, 900)
        ->assertScript('() => getComputedStyle(document.querySelector("main thead th")).display', 'none')
        ->assertSeeIn('main tbody tr:first-child td:nth-child(2)', 'Vacaciones')
        ->resize(1440, 900)
        ->assertScript('() => getComputedStyle(document.querySelector("main thead th")).display', 'table-cell');
});

it('fades the tabs where more continue, and shows the one chosen though it is the last', function (): void {
    signInToPanel();
    tagPendingWork(...array_map(
        fn (string $module): App\Contracts\PendingWork => pendingWorkSource($module, [pendingRow($module, '2026-11-28')]),
        ['vacations', 'expenses', 'attendance', 'onboarding', 'recruitment', 'complaints', 'nom037', 'nom035'],
    ));

    visit('/admin/acme/pending')->resize(1100, 900)
        ->assertScript(eventually('() => document.querySelector(\'nav[aria-label="Pendientes por herramienta"]\').hasAttribute("data-more-end")'), true);

    // Opened wide, where every tab fits, and narrowed after it shows: the chosen tab slides back into sight.
    visit('/admin/acme/pending?tool=screenings')->assertScript(currentInertiaComponent('tenancy/pending'), 'tenancy/pending')->resize(1100, 900)
        ->assertScript(eventually('() => { const track = document.querySelector(\'nav[aria-label="Pendientes por herramienta"]\').getBoundingClientRect(); const tab = document.querySelector(\'nav[aria-label="Pendientes por herramienta"] [aria-current="page"]\').getBoundingClientRect(); return tab.left >= track.left - 1 && tab.right <= track.right + 1; }'), true);
});
