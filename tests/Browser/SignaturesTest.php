<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Support\WebAuthn;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;
use Webauthn\PublicKeyCredential;

/**
 * A script that tells whether the signature pad keeps the 5:2 of the acta's box (so the stroke is never squashed), at least
 * 120 px tall to sign with a finger and at most 600 px wide on a large screen.
 */
function padIsFiveByTwo(): string
{
    return "() => { const pad = document.querySelector('canvas[aria-label=\"Recuadro para trazar la firma\"]').getBoundingClientRect(); return Math.abs(pad.width / pad.height - 2.5) < 0.05 && pad.height >= 120 && pad.width <= 600; }";
}

/** A script that answers `$expression` once two frames went by: the layout and its ResizeObservers have answered a resize. */
function afterTwoFrames(string $expression): string
{
    return "async () => { await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done))); return {$expression}; }";
}

/** The fake module's document, and Ana of Autopartes Demo, who enters her pages with a link; with a key linked when `$withKey`. */
function signingInPortal(bool $withKey = true): array
{
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);

    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes Demo']);
    workIn($tenant);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís']);

    if ($withKey) {
        $keys = resolve(WorkerKeys::class);
        $key = $keys->verifyRegistration($ana->id, (new SoftAuthenticator)->create($keys->registrationOptions($ana->id, 'Ana')));
        WorkerCredential::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);
    }

    return ['source' => $source, 'ana' => $ana, 'url' => '/me/acme/sign?kind='.FakeSignableSource::KIND.'&reference=policy-1', 'enter' => enteringTo($ana->id, 'Firmar documento')];
}

it('shows the person the document and the pad to sign it with their key', function (bool $dark, bool $mobile, string $shot): void {
    $portal = signingInPortal();

    $page = visitPage('signatures/portal-sign', $portal['url'], $dark, $mobile, $portal['enter'])
        ->assertSee('Autopartes Demo')
        ->assertSee('Recibí la política de prevención')
        ->assertSee('Trace su firma')
        ->assertSee('Confirmar con su llave')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript(padIsFiveByTwo(), true);

    $page->screenshot(fullPage: true, filename: $shot);
})->with([
    'light' => [false, false, 'signatures-portal-sign-light'],
    'dark' => [true, false, 'signatures-portal-sign-dark'],
    'phone' => [false, true, 'signatures-portal-sign-375'],
]);

it('opens the person\'s acta on a phone within the screen\'s width', function (): void {
    $portal = signingInPortal();
    $acta = Signature::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'signer_employee_id' => $portal['ana']->id, 'signer_name' => 'Ana Solís', 'title' => 'Política de prevención de riesgos psicosociales']);
    $page = visitPage('signatures/portal-sign', $portal['url'], mobile: true, reach: $portal['enter']);

    openPath($page, '/me/acme/actas/'.$acta->id.'/print')->assertSee('Acta de firma')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        // With the company's logo (up to 150 pt wide) beside the folio and the date, as a branded company prints it.
        ->assertScript("() => { const logo = document.createElement('div'); logo.className = 'logo'; logo.style.width = '200px'; document.querySelector('header > div').prepend(logo); return document.documentElement.scrollWidth <= document.documentElement.clientWidth; }", true);
});

it('lets the person sign with the key alone when they cannot draw, and draw again', function (): void {
    $portal = signingInPortal();

    visitPage('signatures/portal-sign', $portal['url'], mobile: true, reach: $portal['enter'])
        ->press('No puedo trazar')
        ->assertSee('Firmará solo con su llave. El acta lo dirá y mostrará su nombre.')
        ->assertSee('Confirme con su llave')
        ->assertButtonEnabled('Confirmar con su llave')
        ->screenshot(fullPage: true, filename: 'signatures-portal-sign-cannot-trace')
        ->press('Volver a trazar')
        ->assertSee('Trace su firma')
        ->assertButtonDisabled('Confirmar con su llave');
});

it('keeps the stroke when the phone\'s browser bar hides, and starts over when the phone turns', function (): void {
    $portal = signingInPortal();
    $page = visitPage('signatures/portal-sign', $portal['url'], mobile: true, reach: $portal['enter'])->assertButtonDisabled('Confirmar con su llave');
    $pad = $page->page()->locator('canvas[aria-label="Recuadro para trazar la firma"]');
    $pad->dragTo($pad, ['sourcePosition' => ['x' => 40, 'y' => 40], 'targetPosition' => ['x' => 260, 'y' => 110]]);
    $page->assertButtonEnabled('Confirmar con su llave');

    // Only the height of the window changes: the pad measures the same. Two frames later every ResizeObserver has answered.
    $page->resize(375, 700)->assertScript(afterTwoFrames('window.innerHeight'), 700)->assertButtonEnabled('Confirmar con su llave');
    // Turned: the pad has another size, and its points were of the old one.
    $page->resize(812, 375)->assertScript(afterTwoFrames('window.innerWidth'), 812)->assertButtonDisabled('Confirmar con su llave');
});

it('shows a signed document as «Firmado», with its acta and the way back', function (bool $dark): void {
    $portal = signingInPortal();
    // Signed and no longer asked of her: the page shows her acta.
    $portal['source']->askedOf = 'nobody';
    $acta = Signature::factory()->create(['tenant_id' => $portal['ana']->tenant_id, 'signer_employee_id' => $portal['ana']->id, 'signer_name' => 'Ana Solís', 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1']);

    $page = visitPage('signatures/portal-sign', $portal['url'], $dark, true, enteringTo($portal['ana']->id, 'Firmado'))
        ->assertSee('Firmado')
        ->assertSee('Su firma quedó registrada en su acta.')
        ->assertSee(App\Modules\Signatures\Support\SignatureFolio::of($acta))
        ->assertSee('Ver mi acta');

    $page->screenshot(fullPage: true, filename: 'signatures-portal-signed-'.($dark ? 'dark' : 'light'));
})->with(['light' => false, 'dark' => true]);

it('sends a person without a key to create one, and offers reading without a signature where the module allows it', function (): void {
    $portal = signingInPortal(withKey: false);
    $portal['source']->unsignedUrl = '/me/acme';

    visitPage('signatures/portal-sign', $portal['url'], mobile: true, reach: $portal['enter'])
        ->assertSee('Para firmar necesita su llave')
        ->assertSee('Crear mi llave')
        ->assertSee('Confirmación sin firma')
        ->assertDontSee('Confirmar con su llave')
        ->screenshot(fullPage: true, filename: 'signatures-portal-sign-no-key');
});

/** The panel of a company whose policy asks the account to sign it; with a passkey of the account when `$withKey`. */
function signingInPanel(bool $withKey): string
{
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    app()->instance(FakeSignableSource::class, new FakeSignableSource);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);

    $user = User::factory()->create();

    if ($withKey) {
        $options = (new GenerateRegistrationOptions)($user);
        $answer = (new SoftAuthenticator)->create(WebAuthn::toBrowserArray($options));
        (new StorePasskey)($user, 'Llave', WebAuthn::fromJson(json_encode($answer, JSON_THROW_ON_ERROR), PublicKeyCredential::class), $options);
    }

    return signInToPanel($user).'/sign?kind='.FakeSignableSource::KIND.'&reference=risk-1';
}

it('shows the document and the pad to sign it with the account key', function (bool $dark, bool $mobile, string $shot): void {
    $page = visitPage('signatures/panel-sign', signingInPanel(withKey: true), dark: $dark, mobile: $mobile)
        ->assertSee('Firmar documento')
        ->assertSee('Recibí la política de prevención')
        ->assertSee('Confirmar con mi llave')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript(padIsFiveByTwo(), true);

    $page->screenshot(fullPage: true, filename: $shot);
})->with([
    'light' => [false, false, 'signatures-panel-sign-light'],
    'dark' => [true, false, 'signatures-panel-sign-dark'],
    'phone' => [false, true, 'signatures-panel-sign-375'],
]);

it('lines the pad up with the content on a large screen: the box where the heading starts, its buttons at the content\'s edges', function (): void {
    visitPage('signatures/panel-sign', signingInPanel(withKey: true))->resize(1350, 900)->assertScript(afterTwoFrames('window.innerWidth'), 1350)
        ->assertScript(padIsFiveByTwo(), true)
        ->assertScript("() => { const pad = document.querySelector('canvas[aria-label=\"Recuadro para trazar la firma\"]').parentElement.getBoundingClientRect(); const section = document.getElementById('sign-trace').closest('section').getBoundingClientRect(); const cannot = Array.from(document.querySelectorAll('button')).find((b) => b.textContent.includes('No puedo trazar')).getBoundingClientRect(); return [Math.round(pad.left - section.left), Math.round(cannot.right - section.right), section.width > pad.width]; }", [0, 0, true]);
});

it('sends an account without a passkey to create one in Seguridad', function (): void {
    visitPage('signatures/panel-sign', signingInPanel(withKey: false))
        ->assertSee('Ir a Seguridad')
        ->assertDontSee('Confirmar con mi llave')
        ->screenshot(fullPage: true, filename: 'signatures-panel-sign-no-key');
});

/** An acta Ana of Autopartes Demo really signed with her key, for the public page its QR opens; returns its code. */
function verifiableActa(): string
{
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes Demo']);
    workIn($tenant);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Solís Ruiz']);
    $phone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($ana->id, $phone->create($keys->registrationOptions($ana->id, 'Ana')));
    WorkerCredential::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);
    $source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
    $signing = resolve(DocumentSignatures::class);
    $pending = $signing->beginWithWorkerKey($source->find(FakeSignableSource::KIND, 'policy-1', Signer::person($ana->id)), $ana->id, null);
    $result = $signing->complete($pending->id, $phone->get($pending->options, $ana->id), fn (): bool => true);

    return Signature::query()->withoutGlobalScope('tenant')->findOrFail($result->signatureId)->verification_code;
}

it('shows anyone with the QR that the acta verifies, with its initials and never the name', function (bool $dark, bool $mobile, string $shot): void {
    $code = verifiableActa();

    $page = visitPage('signatures/verify', '/v/'.$code, $dark, $mobile)
        ->assertSee('La firma verifica')
        ->assertSee('Autopartes Demo')
        ->assertSee('A. S. R.')
        ->assertDontSee('Ana Solís')
        ->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);

    $page->screenshot(fullPage: true, filename: $shot);
})->with([
    'light' => [false, false, 'signatures-verify-light'],
    'dark' => [true, false, 'signatures-verify-dark'],
    'phone' => [false, true, 'signatures-verify-375'],
]);

it('says plainly when an acta does not verify', function (bool $dark, string $shot): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Autopartes Demo']);
    // The factory's key answer is made up: it signs nothing.
    Signature::factory()->create(['tenant_id' => $tenant->id, 'verification_code' => 'n0tverif1edn0tverif1ed00']);

    visitPage('signatures/verify', '/v/n0tverif1edn0tverif1ed00', $dark, mobile: true)
        ->assertSee('La firma no verifica')
        ->assertSee('No lo tome como válido')
        ->screenshot(fullPage: true, filename: $shot);
})->with([
    'light' => [false, 'signatures-verify-fails-375'],
    'dark' => [true, 'signatures-verify-fails-dark-375'],
]);

it('prints the QR that opens the acta\'s public page, drawn on the sheet', function (): void {
    $user = User::factory()->create();
    $panel = signInToPanel($user);
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $acta = Signature::factory()->account()->create(['tenant_id' => $tenant->id, 'signer_user_id' => $user->id, 'verification_code' => 'printed00000000000000000']);

    visit($panel.'/actas/'.$acta->id.'/print')
        ->assertSee('Acta de firma')
        ->assertSee('/v/printed00000000000000000')
        ->assertNoJavaScriptErrors()
        ->assertScript("() => { const qr = document.querySelector('img[alt=\"Código QR de la página que verifica esta acta\"]'); return qr !== null && qr.complete && qr.naturalWidth > 0; }", true)
        ->screenshot(fullPage: true, filename: 'signatures-acta-qr');
});

/** Ana of Autopartes Demo, at a plant whose policy is published and asked of her. */
function policyPublishedForAna(): Employee
{
    $tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Autopartes Demo']);
    workIn($tenant);
    $plant = App\Modules\Tenancy\Models\WorkCenter::factory()->for($tenant)->create();
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana Solís']);
    $hr = memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Hr);
    $draft = resolve(App\Modules\Disclosure\Actions\StartPolicyDraft::class)->handle(null);
    resolve(App\Modules\Disclosure\Actions\SaveDraft::class)->handle($draft->id, array_map(fn (array $section): array => [
        'key' => $section['key'],
        'text' => in_array($section['key'], ['responsibles', 'resources'], true) ? 'La dirección de Recursos Humanos.' : $section['text'],
        'items' => $section['items'],
    ], $draft->content));
    resolve(App\Modules\Disclosure\Actions\PublishPolicy::class)->handle($draft->id, null, ['a', 'b', 'c'], true, $hr->id);

    return $ana;
}

it('shows a person with a key the way to sign the policy, instead of the confirmation without a signature', function (bool $dark): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $ana = policyPublishedForAna();
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($ana->id, (new SoftAuthenticator)->create($keys->registrationOptions($ana->id, 'Ana')));
    WorkerCredential::factory()->create(['tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);

    visitPage('disclosure/portal-policy', '/me/acme/policy', $dark, true, enteringTo($ana->id, 'Política de prevención de riesgos psicosociales'))
        ->assertSee('Leer y firmar')
        ->assertSee('Va a trazar su firma y confirmarla con su llave.')
        ->assertDontSee('Confirmar que la leí')
        ->screenshot(fullPage: true, filename: 'signatures-policy-to-sign-'.($dark ? 'dark' : 'light').'-375');
})->with(['light' => false, 'dark' => true]);

it('leaves a person without a key the confirmation without a signature, and the way to sign', function (): void {
    $ana = policyPublishedForAna();
    $ack = App\Modules\Disclosure\Models\Acknowledgment::query()->sole();

    visitPage('disclosure/portal-policy', '/me/acme/policy', mobile: true, reach: enteringTo($ana->id, 'Política de prevención de riesgos psicosociales'))
        ->assertSee('Confirmar que la leí')
        ->assertSee('Queda como confirmación sin firma.')
        ->assertDontSee('Leer y firmar')
        ->assertSee('Firmar con mi llave')
        ->assertPresent('a[href$="/me/acme/sign?kind=disclosure.policy&reference='.$ack->id.'"]')
        ->screenshot(fullPage: true, filename: 'signatures-policy-keyless-375');
});

it('gives RH, in the dossier of the center, the acknowledgments by how they were given', function (bool $dark): void {
    $panel = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->sole();
    workIn($tenant);
    $plant = App\Modules\Tenancy\Models\WorkCenter::factory()->for($tenant)->create();
    $policy = App\Modules\Disclosure\Models\Document::factory()->published()->policy()->create(['tenant_id' => $tenant->id]);
    App\Modules\Disclosure\Models\DocumentCenter::factory()->create(['tenant_id' => $tenant->id, 'document_id' => $policy->id, 'work_center_id' => $plant->id]);
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
    App\Modules\Disclosure\Models\Acknowledgment::factory()->portal()->create(['tenant_id' => $tenant->id, 'document_id' => $policy->id, 'employee_id' => $ana->id]);

    visitPage('disclosure/dossier', $panel.'/disclosure/dossier/'.$plant->id, $dark)
        ->assertSee('Confirmación sin firma: 1.')
        ->assertDontSee('Cada acta de firma se verifica')
        ->screenshot(fullPage: true, filename: 'signatures-policy-dossier-'.($dark ? 'dark' : 'light'));
})->with(['light' => false, 'dark' => true]);

it('a person signs the policy from the phone end to end', function (): void {
    Pest\Browser\Playwright\Playwright::setHost('localhost');
    Illuminate\Support\Facades\Notification::fake();
    $ana = policyPublishedForAna();

    // Her phone gets its key from RH's link, then she opens the policy.
    $page = visitPage('worker-access/link', accessLinkPath($ana->id), mobile: true, reach: fn ($page) => withFingerprintReader($page));
    $page->press('button:has-text("Continuar")')->waitForText('cree su llave de acceso')->press('button:has-text("Crear llave")')->waitForText('Pendientes');
    openPath($page, '/me/acme/policy')->waitForText('Política de prevención de riesgos psicosociales')
        ->assertDontSee('Confirmar que la leí')
        ->click('Leer y firmar')
        ->waitForText('Firmar documento')
        // The text she signs is the policy in full.
        ->assertSee('La dirección de Recursos Humanos.')
        ->assertButtonDisabled('Confirmar con su llave');

    $pad = $page->page()->locator('canvas[aria-label="Recuadro para trazar la firma"]');
    $pad->dragTo($pad, ['sourcePosition' => ['x' => 40, 'y' => 40], 'targetPosition' => ['x' => 260, 'y' => 110]]);
    $page->click('Confirmar con su llave')
        ->waitForText('Su firma quedó registrada en su acta.')
        ->assertSee('Firmado con su llave')
        ->assertSee('Ver mi acta')
        ->screenshot(fullPage: true, filename: 'signatures-policy-signed-375');

    $acta = Signature::query()->sole();
    $ack = App\Modules\Disclosure\Models\Acknowledgment::query()->sole();
    expect($acta->kind)->toBe('disclosure.policy')
        ->and($acta->stroke)->not->toBeNull()
        ->and($ack->signature_id)->toBe($acta->id);
    $page->assertAttribute('a:has-text("Ver mi acta")', 'href', route('signatures.portal.print', ['acme', $acta->id]));

    // Back on the policy: signed, with her acta, and nothing left to confirm.
    $page->click('Volver')->waitForText('Usted firmó esta política el')
        ->assertSee('Ver mi acta')
        ->assertDontSee('Leer y firmar')
        ->screenshot(fullPage: true, filename: 'signatures-policy-page-signed-375');

    openPath($page, '/me/acme/actas/'.$acta->id.'/print')->assertSee('Acta de firma')->assertSee(App\Modules\Signatures\Support\SignatureFolio::of($acta));
});

afterEach(function (): void {
    Pest\Browser\Playwright\Playwright::setHost(null);
});
