<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\IssueKioskCode;
use App\Modules\Attendance\Actions\IssueKioskDevice;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Tenancy\WorkCenterFactory;

/** The link RH hands to the QR screen of «Planta Norte» of Acme (or of the company `$company` describes). */
function kioskLink(array $company = []): string
{
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme', ...$company]);
    workIn($tenant);
    $token = resolve(IssueKioskDevice::class)->handle(WorkCenterFactory::new()->createOne(['tenant_id' => $tenant->id, 'name' => 'Planta Norte'])->id, 'Entrada principal');

    return route('attendance.device.kiosk.activate', [$tenant->slug, $token], absolute: false);
}

it('shows the center\'s code, large, with the seconds it has left, the company\'s clock and that it reaches the server', function (bool $dark, bool $mobile): void {
    visitPage('attendance/kiosk', kioskLink(), $dark, $mobile)
        ->assertSee('Planta Norte · Entrada principal')
        ->assertSee('Acme')
        ->waitForText('Conectada')
        ->assertSee('Escanee para marcar')
        // The three steps, numbered (board «Checador (kiosco): QR de marca»).
        ->assertSee('Apunte la cámara de su teléfono al código.')
        ->assertSee('Abra el enlace que aparece.')
        ->assertSee('Confirme con su huella, su rostro o su PIN.')
        ->assertSee('Un código nuevo cada 30 segundos.')
        ->assertSee('Solo sirve en este centro.')
        ->assertPresent('[data-slot="arc-meter"][aria-label^="Cambia en"]')
        ->assertPresent('[data-kiosk-qr] img[alt="Código para registrar su entrada o su salida"]')
        ->assertScript('() => /\d{2}:\d{2}/.test(document.querySelector("header").textContent)', true)
        ->assertScript('() => window.location.pathname.endsWith("/kiosk")', true);
})->with([
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
]);

it('shows the server\'s time in the zone of the center, whatever the tablet\'s clock says', function (): void {
    // The server says 12:00 UTC (06:00 in Mexico City); the browser's clock is today's.
    $this->travelTo(CarbonImmutable::parse('2026-11-07 12:00:10', 'UTC'));

    visitPage('attendance/kiosk', kioskLink())
        ->waitForText('Conectada')
        ->assertScript('() => document.querySelector("header").textContent.includes("06:00")', true)
        ->assertSee('Sábado 7 de noviembre')
        ->assertSee('Hora del Centro, UTC−6 · Ciudad de México');
});

it('counts the seconds until the code turns', function (): void {
    // Frozen at 12:00:10 of a 30 s window: every answer says 20 s.
    $this->travelTo(CarbonImmutable::parse('2026-11-07 12:00:10', 'UTC'));
    // The arc that empties says the seconds to whoever cannot see it.
    $seconds = '() => Number(document.querySelector("[data-slot=arc-meter]")?.getAttribute("aria-label")?.match(/Cambia en (\d+) s/)?.[1] ?? -1)';

    $page = visitPage('attendance/kiosk', kioskLink())->waitForText('Conectada');
    $first = $page->script($seconds);

    // The countdown ticks on: it must read at least a second less than at first, whenever the runner gets there.
    expect($first)->toBeGreaterThan(15)
        ->and($page->script(eventually("() => ({$seconds})() < ".($first - 1))))->toBeTrue();
});

it('fits the whole code on the screen, from a 1280 × 800 tablet to a projector', function (int $width, int $height): void {
    $page = visitPage('attendance/kiosk', kioskLink())->resize($width, $height)->waitForText('Conectada');

    // Nothing to scroll, and the code at least 400 px wide, inside the screen.
    $page->assertScript('() => document.documentElement.scrollHeight <= window.innerHeight', true)
        ->assertScript('() => { const box = document.querySelector("[data-kiosk-qr] img").getBoundingClientRect(); return box.width >= 400 && box.top >= 0 && box.bottom <= window.innerHeight; }', true);
})->with([
    'tablet' => [1280, 800],
    'laptop' => [1366, 768],
    'projector' => [1920, 1080],
]);

it('says when it lost the connection, shows no code at all, and keeps retrying', function (): void {
    // One second before the code turns: the screen asks again in a second and a half.
    $this->travelTo(CarbonImmutable::parse('2026-11-07 12:00:29', 'UTC'));

    $page = visitPage('attendance/kiosk', kioskLink())->waitForText('Conectada');
    $page->script('() => { window.fetch = () => Promise.reject(new TypeError("offline")); }');

    // A code on the wall that no longer turns could be photographed and used from elsewhere: nothing of it stays on the screen.
    accessible($page->waitForText('Esta pantalla perdió la conexión')
        ->assertSee('Sin conexión')
        ->assertSee('Último código válido')
        ->assertSee('No se muestran códigos mientras no haya internet')
        ->assertSee('avise a RH')
        ->assertMissing('img[alt="Código para registrar su entrada o su salida"]')
        ->assertScript('() => document.documentElement.outerHTML.includes("data:image/svg+xml")', false)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]'), 1);
});

it('asks again at once when «Reintentar ahora» is pressed, and shows a code only when the server answers', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-07 12:00:29', 'UTC'));

    $page = visitPage('attendance/kiosk', kioskLink())->waitForText('Conectada');
    $page->script('() => { window.realFetch = window.fetch; window.fetch = () => Promise.reject(new TypeError("offline")); }');
    $page->waitForText('Esta pantalla perdió la conexión');

    // The network is back: it does not wait for its own retry.
    $page->script('() => { window.fetch = window.realFetch; }');
    $page->press('Reintentar ahora')
        ->waitForText('Conectada')
        ->assertPresent('img[alt="Código para registrar su entrada o su salida"]')
        ->assertDontSee('Esta pantalla perdió la conexión')
        ->assertNoJavaScriptErrors();
});

it('keeps turning after an answer that is not JSON, as from a captive portal, and recovers', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-07 12:00:29', 'UTC'));

    $page = visitPage('attendance/kiosk', kioskLink())->waitForText('Conectada');
    // The next answer is a 200 page of HTML; the one after, the server's again.
    $page->script('() => { const real = window.fetch; window.fetch = (...args) => { window.fetch = real; return Promise.resolve(new Response("<html>Wi-Fi</html>", { status: 200 })); }; }');

    $page->waitForText('Esta pantalla perdió la conexión')
        ->assertMissing('img[alt="Código para registrar su entrada o su salida"]')
        ->waitForText('Conectada')
        ->assertPresent('img[alt="Código para registrar su entrada o su salida"]')
        ->assertNoJavaScriptErrors();
});

it('opens from a link tapped on another site, as in an email or a chat', function (): void {
    $link = kioskLink();
    $page = visit('/');
    // 127.0.0.1 and localhost are different sites: the browser treats the tap as a cross-site navigation.
    $other = str_replace('127.0.0.1', 'localhost', rtrim($page->url(), '/'));
    $page->script("() => { window.location.href = '{$other}{$link}'; }");

    $page->waitForText('Conectada')
        ->assertSee('Planta Norte')
        ->assertNoJavaScriptErrors();
});

it('wears the brand of the company at its head: its mark and its accent, on the screen on the wall', function (bool $dark): void {
    visitPage('attendance/kiosk', kioskLink(['trade_name' => 'Acme Industrial', 'brand_color' => '#e91e63']), $dark)
        ->waitForText('Conectada')
        ->assertSee('Acme Industrial')
        ->assertScript('() => [...document.querySelectorAll("header span[aria-hidden]")].some((mark) => mark.textContent.trim() === "AI")', true)
        ->assertScript('() => document.querySelectorAll("#brand-accent").length', 1);
})->with([[false], [true]]);

it('fits the six boxes apart inside the card on the narrowest phone', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme']);

    resizeTo(visit(route('attendance.device.kiosk.code', $tenant->slug, absolute: false))->assertSee('Abrir la pantalla del QR'), 320, 700)
        ->assertScript('() => { const boxes = document.querySelector(\'input[name="activation_code"]\').parentElement.getBoundingClientRect(); const card = document.querySelector("form").getBoundingClientRect(); return boxes.left >= card.left && boxes.right <= card.right && document.documentElement.scrollWidth <= window.innerWidth; }', true);
});

it('keeps the ring of the active box clear of the box beside it, and the six inside the card\'s padding, on the narrowest phone', function (): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme']);

    resizeTo(visit(route('attendance.device.kiosk.code', $tenant->slug, absolute: false))->assertSee('Abrir la pantalla del QR'), 320, 700)
        ->type('[name="activation_code"]', '4')
        ->assertScript('() => ((scope) => { const active = [...document.querySelectorAll(scope)].find((box) => getComputedStyle(box).outlineStyle !== "none" && box.nextElementSibling !== null); const style = getComputedStyle(active); const reach = parseFloat(style.outlineOffset) + parseFloat(style.outlineWidth); return active.nextElementSibling.getBoundingClientRect().left - active.getBoundingClientRect().right - reach; })("form div") >= 4', true)
        ->assertScript('() => { const boxes = document.querySelector(\'input[name="activation_code"]\').parentElement.getBoundingClientRect(); const card = document.querySelector("form"); const box = card.getBoundingClientRect(); const pad = parseFloat(getComputedStyle(card).paddingLeft); return boxes.left >= box.left + pad && boxes.right <= box.right - pad; }', true);
});

it('opens a new screen on a tablet without a camera by typing its six digits; a wrong code is told the same', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Acme']);
    workIn($tenant);
    $link = resolve(IssueKioskDevice::class)->handle(WorkCenterFactory::new()->createOne(['tenant_id' => $tenant->id, 'name' => 'Planta Norte'])->id, 'Entrada principal');
    $code = resolve(IssueKioskCode::class)->handle($link) ?? throw new LogicException('No code.');
    $wrong = sprintf('%06d', ((int) $code + 1) % 1_000_000);

    $page = visitPage('attendance/kiosk-code', route('attendance.device.kiosk.code', $tenant->slug, absolute: false), $dark, $mobile)
        ->assertSee('Abrir la pantalla del QR')
        ->assertSee('Sirve una sola vez y vence a los 10 minutos.')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        // The six boxes fit inside the card, also on a phone.
        ->assertScript('() => { const boxes = document.querySelector(\'input[name="activation_code"]\').parentElement.getBoundingClientRect(); const card = document.querySelector("form").getBoundingClientRect(); return boxes.left >= card.left && boxes.right <= card.right; }', true)
        // The ring of the box that takes the next digit stays off the box beside it.
        ->assertScript('() => { const active = [...document.querySelector("form").querySelectorAll("div")].find((box) => getComputedStyle(box).outlineStyle !== "none" && box.nextElementSibling !== null); const style = getComputedStyle(active); const reach = parseFloat(style.outlineOffset) + parseFloat(style.outlineWidth); return active.nextElementSibling.getBoundingClientRect().left >= active.getBoundingClientRect().right + reach; }', true)
        ->type('[name="activation_code"]', $wrong)
        ->click('Abrir la pantalla')
        ->waitForText('Ese código no abrió la pantalla.');

    $page->type('[name="activation_code"]', $code)
        ->click('Abrir la pantalla')
        ->waitForText('Conectada')
        ->assertSee('Planta Norte')
        ->assertScript('() => window.location.pathname.endsWith("/kiosk")', true);
})->with([
    'light desktop' => [false, false],
    'dark mobile' => [true, true],
]);
