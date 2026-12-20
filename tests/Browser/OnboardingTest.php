<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Enums\RejectionReason;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

// «Ingresos», «Expediente» and «Ajustes de ingreso»: light and dark, on a desktop and on a phone.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/** A company with one new person whose file has a document to review and another still owed; returns the panel's address. */
function onboardingBrowserSetup(object $test): string
{
    // A week before the person starts: «Ingresa el 1 de diciembre» stays a future date whatever day the suite runs.
    $test->travelTo('2026-11-24 18:00:00');
    Notification::fake();
    Storage::fake(config()->string('filesystems.onboarding_files'));
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    workIn($tenant);
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create(['name' => 'CEDIS Escobedo'])->id,
        'name' => 'Gerardo Treviño Flores', 'job_title' => 'Técnico de mantenimiento eléctrico', 'hired_on' => '2026-12-01', 'gender' => null]);
    $test->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $tenant->id, 'employee_id' => $person->id, 'status' => FileStatus::Review]);
    $test->document = OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $tenant->id, 'onboarding_file_id' => $test->file->id, 'name' => 'Comprobante de domicilio', 'position' => 0]);
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $tenant->id, 'onboarding_file_id' => $test->file->id, 'name' => 'Cuenta para nómina', 'position' => 1]);

    return $url;
}

it('lists the onboardings with their progress and what comes next', function (bool $dark, bool $mobile): void {
    $page = visitPage('onboarding/index', onboardingBrowserSetup($this).'/onboarding', $dark, $mobile)
        ->assertSee('Ingresos')
        ->assertSee('1 documento por revisar')
        ->assertSee('Gerardo Treviño Flores')
        ->assertSee('0 de 2 documentos')
        ->assertSee('Por revisar: Comprobante de domicilio');
    pageIsHealthy($page, $mobile);
})->with($looks);

it('shows the file and rejects a document with its reason', function (bool $dark, bool $mobile): void {
    $page = visitPage('onboarding/file', onboardingBrowserSetup($this)."/onboarding/files/{$this->file->id}", $dark, $mobile)
        ->assertSee('Expediente de ingreso')
        ->assertSee('Ingresa el 1 de diciembre de 2026')
        ->assertSee('0 de 2 documentos listos');
    pageIsHealthy($page, $mobile);

    $page->press('Rechazar')
        ->assertSee('¿Por qué rechazas «Comprobante de domicilio»?')
        ->click('No se lee')
        ->fill('note', 'La foto salió borrosa.')
        ->press('Rechazar documento')
        ->assertSee('Documento rechazado');

    expect(OnboardingDocument::query()->whereKey($this->document->id)->sole()->status)->toBe(DocumentStatus::Rejected);
})->with($looks);

it('accepts a document', function (): void {
    visitPage('onboarding/file', onboardingBrowserSetup($this)."/onboarding/files/{$this->file->id}")
        ->press('Aceptar')
        ->assertSee('Documento aceptado')
        ->assertNoJavaScriptErrors();

    expect(OnboardingDocument::query()->whereKey($this->document->id)->sole()->status)->toBe(DocumentStatus::Accepted)
        ->and(OnboardingFile::query()->whereKey($this->file->id)->sole()->status)->toBe(FileStatus::Collecting);
});

/** What was handed in, really on the disk: the review window loads it. A 600×380 picture stands for the photo of an INE. */
function handedIn(OnboardingDocument $document, string $mime, ?string $contents = null): void
{
    if ($contents === null) {
        $image = imagecreatetruecolor(600, 380);
        ob_start();
        imagepng($image);
        $contents = (string) ob_get_clean();
    }

    $document->forceFill(['mime' => $mime, 'original_name' => 'ine.png'])->save();
    Storage::disk(config()->string('filesystems.onboarding_files'))->put((string) $document->path, $contents);
}

$painted = '() => new Promise((resolve) => { const look = () => document.querySelector("[role=dialog] img")?.naturalWidth === 600 ? resolve(true) : requestAnimationFrame(look); look(); })';

it('shows a photo in a window over the file, and accepts it there', function (bool $dark, bool $mobile) use ($painted): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'image/png');
    $page = visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}", $dark, $mobile);

    // Nothing is loaded, nor audited, until somebody asks to see it.
    $page->assertNotPresent('img[alt="Comprobante de domicilio"]');
    expect(AuditEntry::query()->where('event', 'onboarding.document_viewed')->count())->toBe(0);

    $page->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertSee('Gerardo Treviño Flores · ine.png')
        ->assertScript($painted, true);
    pageIsHealthy($page, $mobile);
    expect(AuditEntry::query()->where('event', 'onboarding.document_viewed')->count())->toBe(1);

    $page->click('[role="dialog"] button[type="submit"]')
        ->assertSee('Documento aceptado')
        ->assertNotPresent('[role="dialog"]');

    expect(OnboardingDocument::query()->whereKey($this->document->id)->sole()->status)->toBe(DocumentStatus::Accepted)
        ->and(AuditEntry::query()->where('event', 'onboarding.document_viewed')->count())->toBe(1);
})->with($looks);

it('rejects from the window, with the reason it always asks for', function () use ($painted): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'image/png');

    visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}")
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertScript($painted, true)
        ->click('[role="dialog"] [data-reject]')
        ->assertSee('¿Por qué rechazas «Comprobante de domicilio»?')
        ->assertScript('() => document.querySelectorAll("[role=dialog]").length', 1)
        ->click('No se lee')
        ->press('Rechazar documento')
        ->assertSee('Documento rechazado')
        // Rejected is done: the window does not come back, nor is the document opened a second time.
        ->assertNotPresent('[role="dialog"]')
        ->assertNoJavaScriptErrors();

    expect(OnboardingDocument::query()->whereKey($this->document->id)->sole()->status)->toBe(DocumentStatus::Rejected)
        ->and(AuditEntry::query()->where('event', 'onboarding.document_viewed')->count())->toBe(1);
});

it('goes back to the window when a rejection asked for there is cancelled, and only then', function () use ($painted): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'image/png');

    visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}")
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertScript($painted, true)
        ->click('[role="dialog"] [data-reject]')
        ->assertSee('¿Por qué rechazas')
        ->press('Cancelar')
        ->assertScript($painted, true)
        ->assertDontSee('¿Por qué rechazas')
        ->keys('[role="dialog"]', 'Escape')
        ->assertNotPresent('[role="dialog"]')
        // Asked for from the row, cancelling lands on the row.
        ->press('Rechazar')
        ->press('Cancelar')
        ->assertNotPresent('[role="dialog"]');
});

it('opens again what was already reviewed, with only its download', function () use ($painted): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'image/png');
    $this->document->forceFill(['status' => DocumentStatus::Accepted, 'reviewed_at' => now()])->save();

    visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}")
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertScript($painted, true)
        ->assertSeeIn('[role="dialog"]', 'Descargar')
        ->assertSeeIn('[role="dialog"]', 'Aceptado')
        ->assertDontSeeIn('[role="dialog"]', 'Aceptar')
        ->assertDontSeeIn('[role="dialog"]', 'Rechazar');
});

it('says in the window why a document was rejected', function () use ($painted): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'image/png');
    $this->document->forceFill(['status' => DocumentStatus::Rejected, 'reviewed_at' => now(), 'rejection_reason' => RejectionReason::Illegible, 'rejection_note' => 'Está cortada'])->save();

    visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}")
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertScript($painted, true)
        ->assertSeeIn('[role="dialog"]', 'Rechazado')
        ->assertSeeIn('[role="dialog"]', RejectionReason::Illegible->label().': Está cortada');
});

it('enlarges the photo inside the window with a click, and fits it again', function (bool $mobile) use ($painted): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'image/png');
    $wider = '() => { const photo = document.querySelector("[role=dialog] img"); return photo.offsetWidth > photo.closest("[data-photo]").clientWidth * 2; }';

    $page = visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}", mobile: $mobile)
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertScript($painted, true)
        ->assertScript($wider, false)
        ->click('[aria-label="Ampliar la foto"]')
        ->assertScript($wider, true)
        ->assertSee('Ajustar');
    pageIsHealthy($page, $mobile);
    $page->click('[aria-label="Ajustar la foto"]')->assertScript($wider, false);

    // Looking closer is the same view: nothing is loaded again.
    expect(AuditEntry::query()->where('event', 'onboarding.document_viewed')->count())->toBe(1);
})->with(['desktop' => false, 'phone' => true]);

it('keeps the actions of a dialog flush with its bottom edge on a phone', function (): void {
    $page = visitPage('onboarding/file', onboardingBrowserSetup($this)."/onboarding/files/{$this->file->id}", mobile: true)
        ->press('Rechazar')
        ->assertSee('No se lee');

    // Only the 1 px border of the dialog under the footer.
    $page->assertScript('() => { const box = document.querySelector("[role=dialog]"); return Math.abs(box.getBoundingClientRect().bottom - box.querySelector("[data-slot=dialog-footer]").getBoundingClientRect().bottom) <= 1.5; }', true);
});

it('says so when the photo cannot be shown, and tries again', function () use ($painted): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'image/png', 'not a picture');

    $page = visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}")
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertSee('No se pudo mostrar el documento');

    handedIn($this->document, 'image/png');
    $page->press('Reintentar')->assertScript($painted, true);
});

it('frames a PDF where the browser reads it inside the page, and opens it apart on a phone', function (bool $mobile): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'application/pdf', '%PDF-1.7 recibo de luz');

    $page = visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}", mobile: $mobile)
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertSee('Gerardo Treviño Flores');
    $framed = ! $mobile && $page->script('() => navigator.pdfViewerEnabled') === true;

    $framed
        ? $page->assertPresent('[role="dialog"] iframe[title="Comprobante de domicilio"]')
        : $page->assertSeeIn('[role="dialog"]', 'Abrir PDF')->assertNotPresent('[role="dialog"] iframe');
    $page->assertScript(cspViolations(), '[]');
})->with(['desktop' => false, 'phone' => true]);

it('offers only the download of a DOCX', function (): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'PK');

    visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}")
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertSee('Este archivo no se puede mostrar aquí')
        // Nothing to paint: no tall empty box.
        ->assertScript('() => document.querySelector("[role=dialog] [data-viewer]").offsetHeight < 200', true);
});

it('keeps the review window off the edges of a tablet and a narrow desktop', function (): void {
    $url = onboardingBrowserSetup($this);
    handedIn($this->document, 'application/pdf', '%PDF-1.7 recibo de luz');
    $page = visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}")
        ->click('[aria-label="Ver Comprobante de domicilio"]')
        ->assertSee('Gerardo Treviño Flores · ine.png');

    foreach ([640, 768, 800, 1350] as $width) {
        // 16 px at each side at least, and never wider than 48 rem.
        resizeTo($page, $width)->assertScript('() => { const box = document.querySelector("[role=dialog]"); return box.offsetLeft - box.offsetWidth / 2 >= 16 && box.offsetWidth <= 768; }', true);
    }
});

it('shows the catalog of documents and adds one', function (bool $dark, bool $mobile): void {
    $page = visitPage('onboarding/settings', onboardingBrowserSetup($this).'/onboarding/settings', $dark, $mobile)
        ->assertSee('Ajustes de ingreso')
        ->assertSee('Identificación oficial (INE)')
        ->assertSee('Aviso de retención Infonavit');
    pageIsHealthy($page, $mobile);

    $page->press('Nuevo documento')
        ->fill('name', 'Certificado de no embarazo')
        ->press('Guardar')
        ->assertSee('La ley prohíbe pedir certificados de no embarazo')
        ->fill('name', 'Carta de recomendación')
        ->press('Guardar')
        ->assertSee('Documento agregado');
})->with($looks);

it('keeps Ver, Rechazar and Aceptar of a document side by side from a tablet up', function (): void {
    $page = visitPage('onboarding/file', onboardingBrowserSetup($this)."/onboarding/files/{$this->file->id}");

    foreach ([768, 1024, 1350, 2000] as $width) {
        resizeTo($page, $width)->assertScript(buttonLinesOfRow('Comprobante de domicilio'), 1);
    }
});

it('marks only a document that is no longer asked for, with no column that says the same on every row', function (): void {
    visitPage('onboarding/settings', onboardingBrowserSetup($this).'/onboarding/settings')
        ->assertSee('Identificación oficial (INE)')
        ->assertScript('() => [...document.querySelectorAll("[data-slot=badge]")].some((badge) => badge.textContent === "Se pide")', false)
        ->assertScript('() => [...document.querySelectorAll("th")].map((th) => th.textContent.trim()).includes("Estado")', false);
});

it('shows the CURP read from the PDF in the window of the «CURP» document, and saves it as the person\'s with a click', function (bool $dark, bool $mobile): void {
    $url = onboardingBrowserSetup($this);
    $curp = OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $this->file->tenant_id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 2, 'original_name' => 'curp.pdf', 'read_curp' => 'HEGG560427MVZRRL04']);
    Storage::disk(config()->string('filesystems.onboarding_files'))->put((string) $curp->path, (string) file_get_contents(base_path('tests/Fixtures/onboarding/curp.pdf')));

    $page = visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}", $dark, $mobile)
        ->click('[aria-label="Ver CURP"]')
        ->assertSeeIn('[data-test="curp-reading"]', 'CURP leída del PDF')
        ->assertSeeIn('[data-test="curp-reading"]', 'Sin CURP registrada')
        ->assertSeeIn('[data-test="curp-reading"]', 'HEGG560427MVZRRL04');
    pageIsHealthy($page, $mobile);

    $page->click('Guardar como su CURP')
        ->assertSee('CURP guardada en su ficha.')
        ->assertSeeIn('[data-test="curp-reading"]', 'Coincide con la registrada')
        ->assertDontSee('Guardar como su CURP');

    expect(Employee::query()->whereKey($this->file->employee_id)->sole()->curp)->toBe('HEGG560427MVZRRL04');
})->with($looks);

it('says in the window of a photo of the CURP that only a PDF with text is read', function (): void {
    $url = onboardingBrowserSetup($this);
    $curp = OnboardingDocumentFactory::new()->uploaded()->createOne(['tenant_id' => $this->file->tenant_id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 2]);
    handedIn($curp, 'image/png');

    visitPage('onboarding/file', "{$url}/onboarding/files/{$this->file->id}")
        ->click('[aria-label="Ver CURP"]')
        ->assertSeeIn('[data-test="curp-reading"]', 'No se leyó la CURP')
        ->assertSeeIn('[data-test="curp-reading"]', 'Es una foto')
        ->assertSeeIn('[data-test="curp-reading"]', 'Solo se lee la CURP de un PDF con texto')
        ->assertNotPresent('[data-test="curp-reading"] button');
});
