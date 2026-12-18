<?php

declare(strict_types=1);

use App\Modules\Onboarding\Actions\UploadOnboardingDocument;
use App\Modules\Onboarding\Actions\UseDocumentCurp;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Enums\RejectionReason;
use App\Modules\Onboarding\Http\Requests\DocumentCurpRequest;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Support\DocumentCurp;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(DocumentCurp::class, UseDocumentCurp::class, DocumentCurpRequest::class, UploadOnboardingDocument::class);

// The CURP read from the PDF of the «CURP» document (Disposiciones de la STPS, Cuarta III: the registro de jornada carries
// each person's CURP). Only from a PDF with text, as RENAPO's site gives it; never from a photo, and never by AI. Kept
// encrypted on the document; RH sees whether it matches the one on file and saves it with a click, nothing changes on its
// own; the person finds it already written in «Mi ingreso».

const PDF_CURP = 'HEGG560427MVZRRL04';

/** RENAPO's constancia as its site gives it: a PDF with text. */
function curpPdf(string $name = 'curp.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, (string) file_get_contents(base_path('tests/Fixtures/onboarding/curp.pdf')));
}

/** A PDF without text: a scan. */
function scannedPdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('escaneo.pdf', (string) file_get_contents(base_path('tests/Fixtures/recruitment/scanned.pdf')));
}

beforeEach(function (): void {
    $this->travelTo('2026-12-17 18:00:00');
    Notification::fake();
    Storage::fake(config()->string('filesystems.onboarding_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->a);
    $this->person = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Mariana Torres', 'gender' => null]);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id, 'status' => FileStatus::Review]);
    $this->curpDocument = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 0]);
    $this->birth = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Acta de nacimiento', 'position' => 1]);
});

/** The person hands in a document from «Mi ingreso». */
function handIn(OnboardingDocument $document, UploadedFile $file): void
{
    enteredAs(test()->person->id);
    resolve(WorkerSessionStore::class)->prove();
    test()->post(route('portal.onboarding.documents.store', ['acme', $document->id]), ['file' => $file])->assertSessionHasNoErrors();
}

/** Records a CURP on the person, as their portal or their ficha would. */
function recordCurp(string $employeeId, string $curp): void
{
    resolve(IdentityDocuments::class)->record($employeeId, new IdentityDocumentsData($curp, null, null));
}

it('reads the CURP of the PDF handed in as «CURP» and keeps it encrypted, never in the logs', function (): void {
    Log::spy();

    handIn($this->curpDocument, curpPdf());

    $raw = DB::table('onboarding_documents')->where('id', $this->curpDocument->id)->value('read_curp');
    expect($this->curpDocument->refresh()->read_curp)->toBe(PDF_CURP)
        ->and($raw)->toBeString()->not->toContain(PDF_CURP);
    Log::shouldNotHaveReceived('info', fn (string $event, array $context = []): bool => str_contains((string) json_encode($context), PDF_CURP));
});

it('reads no CURP from a photo, a PDF without text, or the PDF of another document', function (): void {
    handIn($this->curpDocument, UploadedFile::fake()->image('curp.jpg', 40, 40));
    expect($this->curpDocument->refresh()->read_curp)->toBeNull();

    handIn($this->curpDocument, scannedPdf());
    expect($this->curpDocument->refresh()->read_curp)->toBeNull();

    // A birth certificate also carries a CURP, but only the «CURP» document is read.
    handIn($this->birth, curpPdf('acta.pdf'));
    expect($this->birth->refresh()->read_curp)->toBeNull();
});

it('reads it from a document the company named with CURP in it, whatever its case', function (string $name): void {
    $this->curpDocument->update(['name' => $name]);

    handIn($this->curpDocument, curpPdf());

    expect($this->curpDocument->refresh()->read_curp)->toBe(PDF_CURP);
})->with(['Constancia de CURP', 'curp (RENAPO)']);

it('forgets the CURP read once the person hands in another file in its place', function (): void {
    handIn($this->curpDocument, curpPdf());
    handIn($this->curpDocument, UploadedFile::fake()->image('curp.jpg', 40, 40));

    expect($this->curpDocument->refresh()->read_curp)->toBeNull();
});

it('tells whoever reviews the documents what the PDF says next to the CURP on file', function (?string $recorded, string $state, ?string $shown): void {
    handIn($this->curpDocument, curpPdf());
    if ($recorded !== null) {
        recordCurp($this->person->id, $recorded);
    }
    $this->actingAs(memberOf($this->a, TenantRole::Owner));

    $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('curpReading', ['documentId' => $this->curpDocument->id, 'state' => $state, 'curp' => PDF_CURP, 'recorded' => $shown]));
})->with([
    'none on file' => [null, 'new', null],
    'the same' => [PDF_CURP, 'matches', null],
    'a different one' => ['GODE561231HDFRRN00', 'differs', 'GODE561231HDFRRN00'],
]);

it('says why there is no CURP read: a photo, or a PDF without text', function (Closure $file, string $state): void {
    handIn($this->curpDocument, $file());
    $this->actingAs(memberOf($this->a, TenantRole::Owner));

    $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertInertia(fn (Assert $page) => $page
        ->where('curpReading', ['documentId' => $this->curpDocument->id, 'state' => $state, 'curp' => null, 'recorded' => null]));
})->with([
    'a photo' => [fn (): UploadedFile => UploadedFile::fake()->image('curp.jpg', 40, 40), 'photo'],
    'a scan' => [fn (): UploadedFile => scannedPdf(), 'unread'],
]);

it('shows no reading before the CURP is handed in, once it is rejected, without a CURP document, or to a viewer', function (): void {
    $owner = memberOf($this->a, TenantRole::Owner);
    $reading = fn () => $this->actingAs($owner)->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))->assertOk();

    $reading()->assertInertia(fn (Assert $page) => $page->where('curpReading', null));

    handIn($this->curpDocument, curpPdf());
    $this->actingAs(memberOf($this->a, TenantRole::Viewer))->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('curpReading', null))
        ->assertDontSee(PDF_CURP);

    $this->curpDocument->refresh()->update(['status' => DocumentStatus::Rejected, 'reviewed_at' => now(), 'rejection_reason' => RejectionReason::Illegible]);
    $reading()->assertInertia(fn (Assert $page) => $page->where('curpReading', null));

    $this->curpDocument->update(['status' => DocumentStatus::Accepted, 'rejection_reason' => null, 'name' => 'Identificación oficial (INE)']);
    $reading()->assertInertia(fn (Assert $page) => $page->where('curpReading', null));
});

it('saves the CURP read as the person\'s, in place of a different one, when whoever reviews says so', function (?string $before): void {
    handIn($this->curpDocument, curpPdf());
    if ($before !== null) {
        recordCurp($this->person->id, $before);
    }
    Log::spy();
    $this->actingAs(memberOf($this->a, TenantRole::Owner));

    $this->post(route('tenant.onboarding.documents.curp', [$this->a, $this->curpDocument->id]))->assertSessionHasNoErrors()->assertRedirect();

    expect(resolve(IdentityDocuments::class)->for($this->person->id)?->curp)->toBe(PDF_CURP)
        // Organization fills the gender only of whoever has none: a different CURP on file already gave it.
        ->and($this->person->refresh()->gender?->value)->toBe($before === null ? 'female' : 'male');
    Log::shouldHaveReceived('info')->with('onboarding.document_curp_used', ['document_id' => $this->curpDocument->id, 'file_id' => $this->file->id])->once();
})->with(['none on file' => [null], 'a different one' => ['GODE561231HDFRRN00']]);

it('saves nothing without a CURP read, or with one another person of the company has', function (): void {
    $owner = memberOf($this->a, TenantRole::Owner);
    $this->actingAs($owner);
    $this->post(route('tenant.onboarding.documents.curp', [$this->a, $this->curpDocument->id]))
        ->assertSessionHasErrors(['curp' => 'Este documento no tiene una CURP leída: recarga la página.']);

    handIn($this->curpDocument, curpPdf());
    recordCurp(Employee::factory()->create(['tenant_id' => $this->a->id])->id, PDF_CURP);
    $this->actingAs($owner);
    $this->post(route('tenant.onboarding.documents.curp', [$this->a, $this->curpDocument->id]))
        ->assertSessionHasErrors(['curp' => 'Esta CURP ya está registrada en tu empresa.']);

    expect(resolve(IdentityDocuments::class)->for($this->person->id)?->curp)->toBeNull();
});

it('lets only whoever reviews the documents save it, and never across companies (404)', function (): void {
    handIn($this->curpDocument, curpPdf());

    $this->actingAs(memberOf($this->a, TenantRole::Viewer))
        ->post(route('tenant.onboarding.documents.curp', [$this->a, $this->curpDocument->id]))->assertForbidden();

    $b = Tenant::factory()->create();
    $this->actingAs(memberOf($b, TenantRole::Owner));
    workIn($b);
    $this->post(route('tenant.onboarding.documents.curp', [$b, $this->curpDocument->id]))->assertNotFound();

    workIn($this->a);
    expect(resolve(IdentityDocuments::class)->for($this->person->id)?->curp)->toBeNull();
});

it('writes the CURP read in «Mi ingreso» while the person has none, and only from a document not sent back', function (): void {
    $mine = fn () => $this->get(route('portal.onboarding.show', 'acme'))->assertOk();

    handIn($this->curpDocument, curpPdf());
    $mine()->assertInertia(fn (Assert $page) => $page->where('curpFromPdf', PDF_CURP)->where('identity.curp', null));

    $this->curpDocument->refresh()->update(['status' => DocumentStatus::Rejected, 'reviewed_at' => now(), 'rejection_reason' => RejectionReason::Illegible]);
    $mine()->assertInertia(fn (Assert $page) => $page->where('curpFromPdf', null));

    $this->curpDocument->update(['status' => DocumentStatus::Uploaded, 'reviewed_at' => null, 'rejection_reason' => null]);
    recordCurp($this->person->id, 'GODE561231HDFRRN00');
    $mine()->assertInertia(fn (Assert $page) => $page->where('curpFromPdf', null));
});
