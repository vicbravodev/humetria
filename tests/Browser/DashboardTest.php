<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\InstrumentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Participant;
use App\Modules\Campaigns\Models\ParticipantInstrument;
use App\Modules\Campaigns\Support\CampaignClock;
use App\Modules\Disclosure\Models\DocumentCenter;
use App\Modules\Responses\Models\AnonymousResponse;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Database\Factories\Telework\WorkerNoticeFactory;

/**
 * A company like the demo: an evaluation in course in Oficinas Monterrey; in Planta Querétaro a draft, one closed with two
 * people to channel, and someone who teleworks and reported an accident.
 */
function panelCompany(): string
{
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    $offices = WorkCenter::factory()->for($tenant)->create(['name' => 'Oficinas Monterrey']);
    $plant = WorkCenter::factory()->for($tenant)->create(['name' => 'Planta Querétaro']);
    $active = Campaign::factory()->active(CampaignClock::today()->addDays(11)->toDateString())->create(['tenant_id' => $tenant->id, 'work_center_id' => $offices->id, 'instruments' => ['nom035.guide-i', 'nom035.guide-iii'], 'workers' => 60]);
    Campaign::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $closed = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    foreach ([[$active, 'nom035.guide-iii', InstrumentStatus::Completed], [$active, 'nom035.guide-iii', InstrumentStatus::Pending], [$closed, 'nom035.guide-ii', InstrumentStatus::Completed]] as [$campaign, $instrument, $status]) {
        ParticipantInstrument::factory()->count(3)->create([
            'participant_id' => fn () => Participant::factory()->create(['campaign_id' => $campaign->id])->id,
            'instrument' => $instrument,
            'status' => $status,
            'completed_at' => $status === InstrumentStatus::Completed ? now() : null,
        ]);
    }

    AnonymousResponse::factory()->count(5)->create(['campaign_id' => $closed->id, 'instrument' => 'nom035.guide-ii', 'answers' => nom035Answers('nom035.guide-ii', 'sometimes')]);
    TraumaScreening::factory()->count(2)->create(['campaign_id' => $closed->id, 'requires_clinical_assessment' => true]);
    // Its policy reached Oficinas Monterrey, so the route there is at the evaluation.
    DocumentCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $offices->id]);
    // Planta Querétaro said that someone works standing; Oficinas Monterrey has not answered «¿Te aplica?» yet.
    SeatingProfile::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    $hugo = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Hugo Saiz']);
    WorkerNoticeFactory::new()->create(['tenant_id' => $tenant->id, 'teleworker_id' => TeleworkerFactory::new()->active()->create(['tenant_id' => $tenant->id, 'employee_id' => $hugo->id])->id]);

    $user = App\Models\User::factory()->create(['name' => 'Rita Ramírez']);
    TenantMembership::factory()->for($tenant)->for($user)->role(TenantRole::Hr)->create();
    test()->actingAs($user);

    return '/admin/acme';
}

it('offers no «Ver todos» in «Atiende primero» to whoever has no inbox', function (): void {
    visit(panelCompany())
        ->assertSeeIn('[aria-labelledby="urgent"]', 'Atiende primero')
        ->assertMissing('[aria-labelledby="urgent"] a[href$="/pending"]');
});

it('sends from «Atiende primero» to the whole of Pendientes', function (): void {
    $url = panelCompany();
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]));

    visit($url)
        ->assertSeeIn('[aria-labelledby="urgent"] a[href$="/pending"]', 'Ver todos')
        ->click('[aria-labelledby="urgent"] a[href$="/pending"]')
        ->assertScript(pathBecomes('/admin/acme/pending'), true)
        ->assertNoJavaScriptErrors();
});

// Rediseño v2 (board V2-Panel): what is urgent, where each route goes by center, the next step and the week.
it('shows the panel as the redesign draws it, in both themes and on a phone', function (bool $dark, bool $mobile): void {
    visitPage('dashboard', panelCompany(), $dark, $mobile)
        ->assertSee('Hola, Rita')
        ->assertSee('Llevas 3 normas en 2 centros. Primero lo urgente, luego dónde vas en cada una.')
        ->assertSeeIn('[aria-labelledby="urgent"]', 'Hugo Saiz avisó un accidente de trabajo')
        ->assertSeeIn('[aria-labelledby="urgent"]', '2 personas esperan valoración clínica')
        ->assertSeeIn('[aria-labelledby="routes"] [data-norm="nom035"]', 'Oficinas Monterrey')
        ->assertSeeIn('[aria-labelledby="routes"] [data-norm="nom035"]', 'Etapa 2 de 6 · 3 de 6 contestaron, cierra en 11 días')
        ->assertSeeIn('[aria-labelledby="routes"] [data-norm="nom037"]', 'Etapa 1 de 6 · define las reglas')
        // Rediseño v2 (decisión A2): where nobody teleworks or works standing yet, the center answers «¿Te aplica?» first.
        ->assertSeeIn('[aria-labelledby="routes"] [data-norm="nom037"]', 'Contesta si te aplica')
        ->assertSeeIn('[aria-labelledby="routes"] [data-norm="seating"] li:first-child', 'Falta contestar')
        ->assertSeeIn('[aria-labelledby="routes"] [data-norm="seating"] li:last-child', 'Etapa 1 de 6 · identifica los puestos de pie')
        // Board V3-Onboarding: before any stage, the questions of the center that has not answered «¿Te aplica?».
        ->assertSeeIn('[aria-labelledby="next-step"]', 'Dos preguntas por centro y armamos todo')
        ->assertSeeIn('[aria-labelledby="next-step"]', '1 centro sin contestar')
        ->assertSeeIn('[aria-labelledby="week"]', 'Nada vence en los próximos 7 días.')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth');
})->with(['light' => false, 'dark' => true])->with(['desktop' => false, 'phone' => true]);

// With reduced motion the panel opens still: nothing slides, scales or keeps moving (auditoria-motion.md, prueba 7).
it('opens the panel still with reduced motion', function (): void {
    signInToPanel();

    visit('/admin/acme', ['reducedMotion' => 'reduce'])
        ->assertScript(movingWithReducedMotion(), '[]')
        ->assertNoJavaScriptErrors();
});

it('opens on the next step with the week beside it, the week below it under 1240 px, and the routes under both', function (): void {
    $page = visitPage('dashboard', panelCompany());
    $layout = <<<'JS'
        () => {
            const step = document.querySelector('[aria-labelledby="next-step"]').getBoundingClientRect();
            const week = document.querySelector('[aria-labelledby="week"]').getBoundingClientRect();
            const routes = document.querySelector('[aria-labelledby="routes"]').getBoundingClientRect();
            const place = week.left >= step.right ? 'beside' : (week.top >= step.bottom ? 'below' : 'overlap');

            return `${place} ${routes.top >= Math.max(step.bottom, week.bottom) ? 'routes under' : 'routes up'}`;
        }
        JS;

    resizeTo($page, 1440)->assertScript($layout, 'beside routes under');
    resizeTo($page, 1100)->assertScript($layout, 'below routes under');
});

it('counts the evaluations in course in the sidebar and tells when the next one closes, until it folds', function (): void {
    // NOM-035's count shows on its family while the family is folded.
    visitPage('dashboard', panelCompany())
        ->assertSeeIn('[data-sidebar="group-badge"]', '1')
        ->assertSeeIn('[data-test="next-obligation"]', 'La próxima evaluación cierra en 11 días')
        ->click('[data-sidebar="trigger"]')
        ->assertScript('() => Promise.all(document.getAnimations().map((a) => a.finished)).then(() => true)')
        ->assertScript('() => getComputedStyle(document.querySelector(\'[data-test="next-obligation"]\')).display', 'none');
});

it('scrolls the sidebar on a short screen without a scrollbar, fading the edge that has more', function (): void {
    $page = visitPage('dashboard', panelCompany());
    $nav = 'document.querySelector(\'[data-sidebar="content"]\')';
    $state = "() => [getComputedStyle({$nav}).scrollbarWidth, {$nav}.hasAttribute('data-more-above'), {$nav}.hasAttribute('data-more-below')].join(' ')";

    // Three groups open, so the list is longer than a short screen; the last opens lower down, so start again at the top.
    foreach (['Personas', 'Tiempo', 'Cumplimiento'] as $group) {
        $page->click("[data-sidebar=\"group-label\"] >> text={$group}");
    }
    $page->assertScript("() => { {$nav}.scrollTop = 0; return new Promise((resolve) => requestAnimationFrame(() => resolve(true))); }", true);

    resizeTo($page, 1440, 560)->assertScript("() => {$nav}.scrollHeight > {$nav}.clientHeight", true)
        ->assertScript($state, 'none false true');
    $page->assertScript("() => { {$nav}.scrollTop = {$nav}.scrollHeight; return new Promise((resolve) => requestAnimationFrame(() => resolve(true))); }", true)
        ->assertScript($state, 'none true false');
    resizeTo($page, 1440, 1400)->assertScript($state, 'none false false');
});

it('tightens the rows of the sidebar to 36 px on a screen 900 px tall or less, each still touched 44 px tall', function (): void {
    $page = visitPage('dashboard', panelCompany());
    $page->click('[data-sidebar="group-label"] >> text=Cumplimiento');
    // The heights of the rows in view (a tool, a family), and the rows shorter than 44 px that a touch 3 px above them
    // misses: the touch reaches past what shows only if nothing clips it.
    $rows = <<<'JS'
        () => {
            const nav = document.querySelector('[data-sidebar="content"]').getBoundingClientRect();
            const selector = '[data-sidebar="menu-button"], [data-sidebar="group-label"]';
            const rows = [...document.querySelectorAll(`[data-sidebar="content"] :is(${selector})`)].filter((row) => {
                const box = row.getBoundingClientRect();
                return box.height > 0 && box.top - 4 >= nav.top && box.bottom + 4 <= nav.bottom;
            });
            const heights = [...new Set(rows.map((row) => Math.round(row.getBoundingClientRect().height)))].join();
            const missed = rows.filter((row) => {
                const box = row.getBoundingClientRect();
                return box.height < 44 && document.elementFromPoint(box.left + box.width / 2, box.top - 3)?.closest(selector) !== row;
            }).length;

            return `${heights} ${missed}`;
        }
        JS;

    resizeTo($page, 1440, 900)->assertScript($rows, '36 0');
    resizeTo($page, 1440, 901)->assertScript($rows, '44 0');
});

it('shows no next obligation without an evaluation in course', function (): void {
    visitPage('dashboard', signInToPanel())->assertMissing('[data-test="next-obligation"]');
});

it('starts an action from the ⌘K palette, grouped under its heading', function (): void {
    accessible(visitPage('dashboard', panelCompany())
        ->assertScript('() => { window.dispatchEvent(new KeyboardEvent("keydown", { key: "k", metaKey: true })); return true; }')
        ->assertSeeIn('[role="listbox"] [role="group"]', 'Acciones')
        ->type('#command-search', 'csv')
        ->assertScript('() => document.querySelector(\'[role="option"][aria-selected="true"] [data-slot="command-label"]\')?.textContent', 'Cargar empleados desde CSV'), 1)
        ->keys('#command-search', 'Enter')
        ->assertScript(pathBecomes('/admin/acme/employees/import'), true)
        ->assertPathIs('/admin/acme/employees/import');
});

it('keeps the page name whole in the top bar at every width, with no company name before it', function (): void {
    $url = panelCompany();
    Tenant::query()->where('slug', 'acme')->update(['trade_name' => 'Martínez, Aponte y Galarza e Hija']);
    $page = visitPage('dashboard', $url);
    // The daily pages head the menu without a group, so the panel's trail is the page alone: nothing to shorten.
    $cut = '() => Array.from(document.querySelectorAll(\'nav[aria-label="Ruta"] li\')).filter((crumb) => crumb.offsetWidth > 0 && crumb.scrollWidth > crumb.clientWidth).map((crumb) => crumb.textContent).join()';
    $crumbs = '() => [...document.querySelectorAll(\'nav[aria-label="Ruta"] li\')].map((crumb) => crumb.textContent.trim()).filter((text) => text !== "").join(" › ")';

    foreach ([375, 768, 1024, 1280] as $width) {
        resizeTo($page, $width)->assertScript($cut, '')->assertScript($crumbs, 'Panel');
    }
});

it('fits each center of each route inside its card at every width', function (): void {
    $page = visitPage('dashboard', panelCompany());

    foreach ([375, 768, 1024, 1280] as $width) {
        // How many rows spill past their card's edge.
        resizeTo($page, $width)->assertScript('() => Array.from(document.querySelectorAll(\'[aria-labelledby="routes"] li, [aria-labelledby="urgent"] li\')).filter((row) => row.scrollWidth > row.clientWidth).length', 0);
    }
});

it('fills the width up to 1440 px and centers the page beyond it', function (bool $dark): void {
    $page = visitPage('dashboard', panelCompany(), $dark);
    $width = <<<'JS'
        () => {
            const body = document.querySelector('[data-slot="page-body"]').getBoundingClientRect();
            const frame = document.querySelector('main');
            const inner = frame.getBoundingClientRect().left + frame.clientLeft;
            const centered = Math.abs((body.left - inner) - (inner + frame.clientWidth - body.right)) <= 1;

            return `${Math.round(body.width) === frame.clientWidth ? 'full' : Math.round(body.width)} ${centered ? 'centered' : 'aside'}`;
        }
        JS;

    resizeTo($page, 1280)->assertScript($width, 'full centered');
    resizeTo($page, 2400)->assertScript($width, '1440 centered');
})->with(['light' => false, 'dark' => true]);

// Board 40 (V4-Menu-Roles): on a phone the menu becomes a bar at the bottom with Panel, Normas, Quejas and Más.
it('folds the menu into a bottom bar on a phone: Panel, Pendientes with its count, and Más', function (): void {
    $url = panelCompany();
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20'), pendingRow('vacations', '2026-11-21')]));
    $page = visit($url)->on()->mobile();

    $chip = '() => document.querySelector(\'nav[aria-label="Menú principal"] [data-chip="current"]\')?.parentElement.textContent';

    $page->assertSeeIn('nav[aria-label="Menú principal"]', 'Panel')
        ->assertSeeIn('nav[aria-label="Menú principal"]', 'Pendientes')
        ->assertDontSeeIn('nav[aria-label="Menú principal"]', 'Normas')
        ->assertDontSeeIn('nav[aria-label="Menú principal"]', 'Quejas')
        // What waits, counted on the tab: the test's two and the company's own, a Guía I to channel and Hugo's accident notice.
        ->assertSeeIn('nav[aria-label="Menú principal"] a[href$="/pending"]', '4')
        // «Más» opens the whole menu, so the top bar carries no second menu button.
        ->assertScript('() => getComputedStyle(document.querySelector(\'[data-sidebar="trigger"]\')).display', 'none')
        // A bar of frosted glass over the page, with a chip under the tab of where the person is.
        ->assertScript('() => getComputedStyle(document.querySelector(\'nav[aria-label="Menú principal"]\')).backdropFilter.includes("blur")', true)
        ->assertScript($chip, 'Panel')
        // Moving to another page cross-fades only its content: the bar and Humi are their own layers, so the content never covers them.
        ->assertScript('() => [getComputedStyle(document.querySelector(\'nav[aria-label="Menú principal"]\')).viewTransitionName, getComputedStyle(document.querySelector(\'button[aria-label="Abrir a Humi"]\')).viewTransitionName].join(" ")', 'tab-bar humi')
        ->click('nav[aria-label="Menú principal"] a[href$="/pending"]')
        ->assertScript(pathBecomes('/admin/acme/pending'), true)
        // The chip glides to Pendientes.
        ->assertScript("() => ({$chip})().includes('Pendientes')", true)
        ->click('Más')
        ->assertSeeIn('[data-mobile="true"]', 'Personas')
        ->assertNoJavaScriptErrors();
});

it('keeps Pendientes and its count on the bar while the next page brings its own', function (): void {
    $url = panelCompany();
    $page = visit($url)->on()->mobile();
    $tab = 'nav[aria-label="Menú principal"] a[href$="/pending"]';

    $page->assertSeeIn($tab, '2')
        // From here on, any moment the tab or its count is missing is remembered.
        ->assertScript("() => { window.lostPending = false; new MutationObserver(() => { if (! document.querySelector('{$tab}')?.textContent.includes('2')) { window.lostPending = true; } }).observe(document.body, { subtree: true, childList: true, characterData: true }); return true; }", true)
        ->click('Ver ruta')
        ->assertScript("() => ! location.pathname.endsWith('/admin/acme')", true)
        ->assertSeeIn($tab, '2')
        ->assertScript('() => window.lostPending', false)
        ->assertNoJavaScriptErrors();
});

it('leaves room between each label of the bottom bar and the edge of its pill, even «Pendientes»', function (): void {
    $url = panelCompany();
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]));

    visit($url)->on()->mobile()
        ->assertSeeIn('nav[aria-label="Menú principal"]', 'Pendientes')
        ->assertScript(<<<'JS'
            () => [...document.querySelectorAll('nav[aria-label="Menú principal"] a, nav[aria-label="Menú principal"] button')].every((tab) => {
                const range = document.createRange();
                const label = [...tab.childNodes].find((node) => node.nodeType === Node.TEXT_NODE);
                range.selectNodeContents(label);
                const text = range.getBoundingClientRect();
                const pill = tab.getBoundingClientRect();

                return text.left - pill.left >= 8 && pill.right - text.right >= 8;
            })
            JS, true);
});

it('shows five centers in «Dónde vas» and sends the rest to the whole list with «Ver todos»', function (): void {
    $url = panelCompany();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();

    foreach (range(1, 12) as $index) {
        WorkCenter::factory()->for($tenant)->create(['name' => sprintf('Centro extra %02d', $index)]);
    }

    visit($url)->resize(1440, 900)
        ->assertSee('Dónde vas')
        ->assertScript('() => Math.max(...[...document.querySelectorAll(\'#routes ~ * [data-norm]\')].map((norm) => norm.querySelectorAll("ul > li").length))', 5)
        ->assertSeeIn('#routes ~ *', 'Ver todos')
        ->assertScript('() => document.querySelector(\'#routes ~ * a[href$="/work-centers"]\') !== null', true);
});

it('groups the sidebar by area of HR', function (): void {
    visit(panelCompany())
        ->assertScript('() => [...document.querySelectorAll(\'[data-sidebar="group-label"]\')].map((label) => label.querySelector("span").textContent).join(" · ")', 'Personas · Tiempo · Pagos · Cumplimiento · Escucha · Empresa')
        // Every group's name reads whole, with its count beside it.
        ->assertScript('() => [...document.querySelectorAll(\'[data-sidebar="group-label"] span:first-of-type\')].every((name) => name.scrollWidth <= name.clientWidth)', true)
        // Each group carries its own icon (none repeats one of its entries'), then the chevron that folds it.
        ->assertScript('() => [...document.querySelectorAll(\'[data-sidebar="group-label"]\')].map((label) => label.querySelectorAll("svg").length).join(" ")', '2 2 2 2 2 2')
        ->click('[data-sidebar="group-label"] >> text=Cumplimiento')
        ->assertSeeIn('[data-sidebar="sidebar"]', 'Ley Silla')
        ->assertNoJavaScriptErrors();
});

it('folds every group until it is opened, and opens on arriving the one of the page', function (): void {
    $sidebar = 'document.querySelector(\'[data-sidebar="sidebar"]\')';
    $page = visit(panelCompany())
        ->assertScript('() => [...document.querySelectorAll(\'[data-sidebar="group-label"]\')].map((label) => label.getAttribute("aria-expanded")).join(" ")', 'false false false false false false')
        ->assertScript("() => {$sidebar}.innerText.includes('Ley Silla')", false)
        ->click('[data-sidebar="group-label"] >> text=Cumplimiento')
        // It unfolds, it does not pop: its tools grow in with the design system's ease-out.
        ->assertScript('() => document.querySelector(\'[data-sidebar="group"] [data-slot="collapsible-content"][data-state="open"]\').getAnimations().some((animation) => animation.animationName === "collapsible-down")', true)
        ->assertScript("() => {$sidebar}.innerText.includes('Ley Silla')", true)
        // The family is the parent: as big as its tools and bolder, and its tools hang indented under it.
        ->assertScript('() => { const family = document.querySelector(\'[data-sidebar="group-label"][aria-expanded="true"]\'); const tool = family.closest(\'[data-sidebar="group"]\').querySelector(\'[data-sidebar="menu-button"]\'); const [f, t] = [getComputedStyle(family), getComputedStyle(tool)]; return parseFloat(f.fontSize) >= parseFloat(t.fontSize) && Number(f.fontWeight) > Number(t.fontWeight) && tool.getBoundingClientRect().left > family.getBoundingClientRect().left; }', true)
        // Open, the count goes back to NOM-035 itself.
        ->assertMissing('[data-sidebar="group-badge"]')
        ->assertSeeIn('[data-sidebar="menu-badge"]', '1')
        ->click('[data-sidebar="group-label"] >> text=Cumplimiento')
        ->assertScript("() => {$sidebar}.innerText.includes('Ley Silla')", false);

    openPath($page, '/admin/acme/seating')
        ->assertScript('() => [...document.querySelectorAll(\'[data-sidebar="group-label"]\')].map((label) => label.getAttribute("aria-expanded")).join(" ")', 'false false false false true false false')
        ->assertScript("() => {$sidebar}.innerText.includes('Ley Silla')", true)
        ->assertNoJavaScriptErrors();
});

it('keeps the sidebar and the top bar above the content while a new page cross-fades in', function (): void {
    // The content's layer is painted above the page during the cross-fade; the frame around it has layers of its own, so a
    // tall or wide page never covers the sidebar or the top bar on its way out.
    visit(panelCompany())
        ->assertScript('() => [getComputedStyle(document.querySelector(\'[data-sidebar="sidebar"]\').parentElement).viewTransitionName, getComputedStyle(document.querySelector(\'[data-slot="app-topbar"]\').parentElement).viewTransitionName].join(" ")', 'sidebar top-bar');
});

it('closes the phone\'s whole menu on the way to the page picked in it, sliding out above the page that comes in', function (): void {
    $sheet = 'document.querySelector(\'[data-mobile="true"]\')';

    visit(panelCompany())->on()->mobile()
        ->click('nav[aria-label="Menú principal"] button:has-text("Más")')
        // The menu and its veil are layers of their own, so the page fading in never paints over them while they leave.
        ->assertScript("() => [getComputedStyle({$sheet}).viewTransitionName, getComputedStyle(document.querySelector('[data-slot=\"sheet-overlay\"]')).viewTransitionName].join(' ')", 'sidebar sheet-overlay')
        // Centros de trabajo is under «Empresa», folded until it is opened.
        ->click('[data-mobile="true"] [data-sidebar="group-label"] >> text=Empresa')
        ->click('[data-mobile="true"] >> text=Centros de trabajo')
        ->assertScript(pathBecomes('/admin/acme/work-centers'), true)
        ->assertPathIs('/admin/acme/work-centers')
        ->assertScript(eventually("() => {$sheet} === null"), true)
        ->assertNoJavaScriptErrors();
});

it('keeps the bottom bar off a wide screen', function (): void {
    visit(panelCompany())->assertScript('() => getComputedStyle(document.querySelector(\'nav[aria-label="Menú principal"]\')).display', 'none');
});
