<?php

declare(strict_types=1);

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Support\Facades\Storage;

// «Mi ingreso» (artboard mi-ingreso): light and dark, on a desktop and on a phone, and the critical path of the person who
// hands in their documents from their phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** Gerardo, just hired by Aceros del Norte: one document sent back, one still owed, one accepted. Returns his id. */
function myOnboardingForBrowser(object $test): string
{
    $test->travelTo('2026-11-27 18:00:00');
    Storage::fake(config()->string('filesystems.onboarding_files'));
    $tenant = Tenant::query()->where('slug', 'acme')->first() ?? Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($tenant);
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Gerardo Treviño Flores', 'email' => 'gerardo@acme.mx', 'hired_on' => '2026-12-01', 'gender' => null, 'area_id' => null]);
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $tenant->id, 'employee_id' => $person->id]);
    $test->rejected = OnboardingDocumentFactory::new()->rejected()->createOne(['tenant_id' => $tenant->id, 'onboarding_file_id' => $file->id, 'name' => 'Comprobante de domicilio', 'position' => 0, 'rejection_note' => 'No se ve la dirección completa.']);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $tenant->id, 'onboarding_file_id' => $file->id, 'name' => 'Cuenta para nómina', 'position' => 1]);
    OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $tenant->id, 'onboarding_file_id' => $file->id, 'name' => 'Acta de nacimiento', 'position' => 2]);

    return $person->id;
}

/** Into the person's start, proved with a code, and on to «Mi ingreso». */
function intoMyOnboarding(string $person): Closure
{
    $enter = enteringProvedTo($person, 'Mi ingreso');

    return fn ($pending) => openPath($enter($pending), '/me/acme/onboarding')->waitForText('Le faltan 2 documentos');
}

it('shows the person what they still owe, their data and their beneficiaries', function (bool $dark, bool $mobile): void {
    $person = myOnboardingForBrowser($this);

    $page = visitPage('onboarding/portal/mine', '/me/acme', $dark, $mobile, intoMyOnboarding($person))
        ->assertNotPresent('[data-sidebar="sidebar"]')
        ->assertSee('Entra el 1 de diciembre de 2026 a ')
        ->assertSee('1 de 3 documentos listos')
        ->assertSee('Hay que cambiarlo')
        ->assertSee('Recursos Humanos dice: No se lee. No se ve la dirección completa.')
        ->assertSee('Nunca le pediremos un certificado de no embarazo ni una prueba de VIH')
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');

    // The list of steps shows from a wider screen; on a phone «Paso 1 de 4» says where the person is.
    $mobile
        ? $page->assertSee('Paso 1 de 4')
        : $page->assertSee('2. Sus datos para el contrato')->assertSee('3. Sus beneficiarios');
})->with($looks);

// A PDF: the browser harness's upload server mangles binary bytes, so a photo would arrive broken.
it('hands in from the phone the document RH sent back, and sees what the CURP says of their gender', function (): void {
    $person = myOnboardingForBrowser($this);

    $page = visitPage('onboarding/portal/mine', '/me/acme', false, true, intoMyOnboarding($person))
        ->attach("[data-testid=\"document-{$this->rejected->id}\"]", __DIR__.'/../Fixtures/policy.pdf')
        ->assertSee('Recibimos su documento. Recursos Humanos lo revisará.')
        ->assertSee('En revisión')
        // «Mi ingreso» asks one step at a time: the data come after the documents.
        ->click('Siguiente')
        ->fill('curp', 'GODE561231HDFRRN00')
        ->assertSee('Su CURP dice que su sexo es hombre.')
        ->assertNoJavaScriptErrors();
    pageIsHealthy($page, true);

    expect(OnboardingDocument::query()->whereKey($this->rejected->id)->sole())->status->toBe(DocumentStatus::Uploaded)->mime->toBe('application/pdf');
});

it('asks one step at a time, opening on the first one pending, and moves on only with «Siguiente»', function (bool $dark): void {
    $person = myOnboardingForBrowser($this);

    // On a phone «Paso N de 4» says where the person is; the list of steps waits for a wider screen.
    visitPage('onboarding/portal/mine', '/me/acme', $dark, true, intoMyOnboarding($person))
        ->assertSee('Paso 1 de 4')
        ->assertMissing('[aria-label="Pasos de su ingreso"]')
        ->assertPresent("[data-testid=\"document-{$this->rejected->id}\"]")
        ->assertMissing('#curp')
        ->assertScript('() => { const note = [...document.querySelectorAll("span")].find((span) => span.textContent === "Puede volver a cualquier paso"); return note.getClientRects().length === 1 && note.getBoundingClientRect().height < parseFloat(getComputedStyle(note).lineHeight) * 1.5; }', true)
        ->click('Siguiente')
        ->assertSee('Paso 2 de 4')
        ->assertPresent('#curp')
        ->assertMissing("[data-testid=\"document-{$this->rejected->id}\"]")
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
})->with(['light' => false, 'dark' => true]);

it('lists the steps with how each stands on a wider screen, and opens any of them', function (): void {
    $person = myOnboardingForBrowser($this);

    visitPage('onboarding/portal/mine', '/me/acme', reach: intoMyOnboarding($person))
        ->assertSeeIn('[aria-label="Pasos de su ingreso"]', '2 por subir')
        ->click('[aria-label="Pasos de su ingreso"] button:has-text("3. Sus beneficiarios")')
        ->assertSee('Paso 3 de 4')
        ->assertMissing('#curp')
        ->assertNoJavaScriptErrors();
});

it('saves the data of a step and moves on with one «Guardar y seguir», and stays with what is wrong', function (): void {
    $person = myOnboardingForBrowser($this);

    $page = visitPage('onboarding/portal/mine', '/me/acme', false, true, intoMyOnboarding($person))
        ->click('Siguiente')
        ->assertSee('Paso 2 de 4')
        ->assertDontSee('Siguiente')
        ->fill('nationality', 'Mexicana')
        ->click('Guardar y seguir')
        ->assertSee('Paso 3 de 4');

    expect(App\Modules\Onboarding\Models\EmploymentContract::query()->sole()->nationality)->toBe('Mexicana');

    $page->fill('#beneficiary-0-name', 'María Flores Garza')
        ->fill('#beneficiary-0-relationship', 'Madre')
        ->fill('#beneficiary-0-percent', '60')
        ->click('Guardar y seguir')
        ->assertSee('Paso 3 de 4')
        ->assertSee('Los porcentajes deben sumar 100 %.')
        ->assertNoJavaScriptErrors();
});

it('lines the note of the steps up with their buttons when it drops below them', function (): void {
    $person = myOnboardingForBrowser($this);

    visitPage('onboarding/portal/mine', '/me/acme', false, true, intoMyOnboarding($person))
        ->assertScript('() => { const note = [...document.querySelectorAll("span")].find((span) => span.textContent === "Puede volver a cualquier paso"); const back = [...document.querySelectorAll("button")].find((button) => button.textContent.trim() === "Anterior"); return Math.round(note.getBoundingClientRect().left) === Math.round(back.getBoundingClientRect().left); }', true);
});

it('finds in the data step the CURP read from the PDF they handed in, to check it and save it', function (bool $dark, bool $mobile): void {
    $person = myOnboardingForBrowser($this);
    OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $this->rejected->tenant_id, 'onboarding_file_id' => $this->rejected->onboarding_file_id, 'name' => 'CURP', 'position' => 3, 'read_curp' => 'GODE561231HDFRRN00']);

    $page = visitPage('onboarding/portal/mine', '/me/acme', $dark, $mobile, intoMyOnboarding($person))
        ->click('Siguiente')
        ->assertValue('#curp', 'GODE561231HDFRRN00')
        ->assertSee('La tomamos del PDF de su CURP que subió en el paso 1. Revise que sea la suya antes de seguir.')
        ->assertSee('Su CURP dice que su sexo es hombre.');
    pageIsHealthy($page, $mobile);

    // Changed by hand, it is theirs: the note about the PDF goes away.
    $page->fill('curp', 'HEGG560427MVZRRL04')->assertDontSee('La tomamos del PDF');
})->with($looks);

it('finds the CURP written in the data step right after handing in its PDF, without reloading', function (): void {
    $person = myOnboardingForBrowser($this);
    // The document still owed is the CURP here.
    $curp = OnboardingDocument::query()->where('name', 'Cuenta para nómina')->sole();
    $curp->update(['name' => 'CURP']);

    visitPage('onboarding/portal/mine', '/me/acme', false, true, intoMyOnboarding($person))
        ->attach("[data-testid=\"document-{$curp->id}\"]", __DIR__.'/../Fixtures/onboarding/curp.pdf')
        ->assertSee('Recibimos su documento. Recursos Humanos lo revisará.')
        ->click('Siguiente')
        ->assertValue('#curp', 'HEGG560427MVZRRL04')
        ->assertSee('La tomamos del PDF de su CURP')
        ->assertNoJavaScriptErrors();
});
