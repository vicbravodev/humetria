<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\IssueKioskDevice;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use Database\Factories\Organization\EmployeeFactory;
use Pest\Browser\Api\AwaitableWebpage;
use Tests\Support\FakeSignableSource;

/*
 * «Documentos por firmar» on the center's tablet (spec «Firma por documento» §10; board «Tableta»): on a screen paired with the
 * center, a person types their badge and PIN, opens a document, reads it, draws their signature and confirms with the PIN again.
 * Nothing of the person before the PIN; nothing kept after: «Terminar», or the idle time, forgets them.
 */
const SIGNING_TABLET_PIN = '482913';

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin(SIGNING_TABLET_PIN)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    $this->source = new FakeSignableSource;
    $this->source->askedOf = $this->ana->id;
    $this->source->pending = ['policy-1', 'contract-1'];
    $this->source->offTablet = ['contract-1'];
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
});

/** The link that pairs this browser with a screen of «Planta Norte» allowed to take marks with a badge. */
function signingTabletLink(WorkCenter $center): string
{
    return route('attendance.device.kiosk.activate', ['acme', resolve(IssueKioskDevice::class)->handle($center->id, 'Entrada principal', true)], absolute: false);
}

/** The paired screen, then its «Documentos por firmar». */
function toSigningTablet(): Closure
{
    return fn (AwaitableWebpage $page) => $page->navigate('/a/acme/sign')->waitForText('Escriba su gafete');
}

/** Six numbers on the screen's own keypad. */
function signingKeypad(AwaitableWebpage $page, string $pin = SIGNING_TABLET_PIN): AwaitableWebpage
{
    $keys = json_encode(str_split($pin), JSON_THROW_ON_ERROR);
    $page->script("() => { for (const key of {$keys}) { [...document.querySelectorAll('[data-pin-pad] button')].find((button) => button.textContent.trim() === key).click(); } }");

    return $page;
}

/** From the badge to the list: the badge typed, then the PIN; nothing of Ana before it. */
function signingIdentify(AwaitableWebpage $page): AwaitableWebpage
{
    $page->assertDontSee('Ana López')
        ->type('#tablet-badge', 'k7m2-q9xr-4t8p')
        ->click('Continuar')
        ->waitForText('Escriba su PIN')
        ->assertDontSee('Ana López');

    return signingKeypad($page)->waitForText('Documentos por firmar')->assertSee('Ana López, abra un documento para leerlo y firmarlo.');
}

it('shows the screen with nothing of anyone', function (bool $dark, bool $mobile, string $shot): void {
    visitPage('signatures/tablet', signingTabletLink($this->plant), $dark, $mobile, toSigningTablet())
        ->assertSee('Acme')
        ->assertSee('Planta Norte')
        ->assertDontSee('Ana López')
        ->assertDontSee('Política de prevención')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->screenshot(fullPage: true, filename: $shot);
})->with([
    'light' => [false, false, 'signatures-tablet-badge-light'],
    'dark' => [true, false, 'signatures-tablet-badge-dark'],
    'phone' => [false, true, 'signatures-tablet-badge-375'],
]);

it('lists, opens and signs a document with the stroke and the PIN again, then forgets the person', function (bool $dark, string $suffix): void {
    $page = resizeTo(visitPage('signatures/tablet', signingTabletLink($this->plant), $dark, reach: toSigningTablet()), 1024, 768);
    $history = $page->script('() => history.length');

    signingIdentify($page)
        ->assertSee('Política de prevención')
        ->assertDontSee('contract-1')
        ->assertSee('Esta pantalla se cierra sola a los 60 s sin uso. Para firmar se le pedirá su PIN otra vez.')
        ->screenshot(fullPage: true, filename: "signatures-tablet-list-{$suffix}");

    $page->click('Política de prevención')->waitForText('Lea el documento')
        ->assertSee('Recibí la política de prevención')
        ->assertButtonDisabled('Firmar con mi PIN');
    $pad = $page->page()->locator('canvas[aria-label="Recuadro para trazar la firma"]');
    $pad->dragTo($pad, ['sourcePosition' => ['x' => 40, 'y' => 40], 'targetPosition' => ['x' => 260, 'y' => 110]]);
    $page->assertButtonEnabled('Firmar con mi PIN')
        ->screenshot(fullPage: true, filename: "signatures-tablet-document-{$suffix}")
        ->click('Firmar con mi PIN')
        ->waitForText('Firme con su PIN');

    signingKeypad($page)->waitForText('Firmado')
        ->assertSee('quedó en su acta, folio')
        ->screenshot(fullPage: true, filename: "signatures-tablet-done-{$suffix}");

    $acta = Signature::query()->sole();
    expect($acta->method)->toBe(SignatureMethod::Badge)
        ->and($acta->signer_employee_id)->toBe($this->ana->id)
        ->and($acta->stroke)->not->toBeNull();

    // «Terminar»: back to the center's code, with nothing of Ana anywhere and no new entry in the history.
    $page->click('Terminar')->waitForText('Escanee para marcar')
        ->assertDontSee('Ana López')
        ->assertScript('() => window.location.pathname', '/a/acme/kiosk')
        ->assertScript('() => [...Object.keys(localStorage), ...Object.keys(sessionStorage)].join()', 'appearance')
        ->assertScript('() => history.length', $history);
})->with([
    'light' => [false, 'light'],
    'dark' => [true, 'dark'],
]);

it('the tablet closes by itself when idle', function (): void {
    config(['signatures.tablet_idle_seconds' => 2]);
    $page = visitPage('signatures/tablet', signingTabletLink($this->plant), reach: toSigningTablet());

    signingIdentify($page)->assertSee('Política de prevención');

    $page->assertScript(eventually("() => document.body.innerText.includes('Escriba su gafete') && ! document.body.innerText.includes('Ana López')"), true)
        ->assertDontSee('Política de prevención')
        ->screenshot(fullPage: true, filename: 'signatures-tablet-idle');
});

it('scrolling a long document counts as use: the screen stays open', function (): void {
    config(['signatures.tablet_idle_seconds' => 2]);
    $page = visitPage('signatures/tablet', signingTabletLink($this->plant), reach: toSigningTablet());

    signingIdentify($page)->click('Política de prevención')->waitForText('Lea el documento');
    $page->script("() => new Promise((done) => { let turns = 0; const tick = setInterval(() => { document.querySelector('main').dispatchEvent(new WheelEvent('wheel', { bubbles: true, deltaY: 120 })); if (++turns === 8) { clearInterval(tick); done(true); } }, 500); })");

    $page->assertSee('Lea el documento')->assertSee('Recibí la política de prevención');
});

it('forgets the person when the browser shows the page again from its history', function (): void {
    $page = visitPage('signatures/tablet', signingTabletLink($this->plant), reach: toSigningTablet());

    signingIdentify($page)->assertSee('Ana López');
    $page->script("() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }))");

    $page->waitForText('Escriba su gafete')->assertDontSee('Ana López')->assertDontSee('Política de prevención');
});

it('keeps the clock on the right on a phone', function (): void {
    visitPage('signatures/tablet', signingTabletLink($this->plant), mobile: true, reach: toSigningTablet())
        ->assertScript("() => { const header = document.querySelector('header'); return Math.round(header.getBoundingClientRect().right - header.lastElementChild.getBoundingClientRect().right); }", 0)
        ->assertScript("() => getComputedStyle(document.querySelector('header').lastElementChild).textAlign", 'right');
});

it('asks whoever cannot draw to sign from their phone or on paper', function (): void {
    $page = visitPage('signatures/tablet', signingTabletLink($this->plant), mobile: true, reach: toSigningTablet());

    signingIdentify($page)->click('Política de prevención')->waitForText('Lea el documento')
        ->press('No puedo trazar')
        ->assertSee('Firme desde su celular o pida a RH la hoja en papel.')
        ->assertButtonDisabled('Firmar con mi PIN')
        ->screenshot(fullPage: true, filename: 'signatures-tablet-document-375');
});

it('offers «Documentos por firmar» on the screen of the center', function (): void {
    visitPage('attendance/kiosk', signingTabletLink($this->plant))
        ->waitForText('Conectada')
        ->screenshot(fullPage: true, filename: 'signatures-tablet-kiosk-button')
        ->click('Documentos por firmar')
        ->waitForText('Escriba su gafete')
        ->assertScript('() => window.location.pathname', '/a/acme/sign');
});
