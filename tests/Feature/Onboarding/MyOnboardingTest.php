<?php

declare(strict_types=1);

use App\Modules\Onboarding\Actions\SaveBeneficiaries;
use App\Modules\Onboarding\Actions\SaveIdentityData;
use App\Modules\Onboarding\Actions\UploadOnboardingDocument;
use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Models\OnboardingDocument;
use App\Modules\Onboarding\Support\OnboardingWorkerSection;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Data\HiredOfferData;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

mutates(UploadOnboardingDocument::class, SaveIdentityData::class, SaveBeneficiaries::class, OnboardingWorkerSection::class, App\Modules\Onboarding\Support\FirstDay::class, App\Modules\Onboarding\Support\PortalOnboarding::class);

// «Mi ingreso» (design §7, artboard mi-ingreso): the person just hired hands in their documents from their phone, captures
// their CURP, RFC and NSS (the CURP fills their gender, which they confirm), the art. 25 fr. I data of their contract and
// their beneficiaries. In «usted», behind a recent proof, and only while their file is not complete.

const MY_CURP = 'GODE561231HDFRRN00';

/** A picture as a phone takes it. */
function phonePhoto(string $name = 'recibo.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name, 40, 40);
}

/**
 * What the person sends with «Guardar mis datos».
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function myData(array $overrides = []): array
{
    return [
        'curp' => MY_CURP, 'rfc' => 'HEGG560427AB1', 'nss' => '12345678903', 'gender_confirmed' => 'yes',
        'marital_status' => 'single', 'nationality' => 'Mexicana', 'address' => 'Río Bravo 214, Valle del Mezquital, Apodaca, N.L., 66632',
        'beneficiaries' => [['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 60], ['name' => 'Luis Treviño Flores', 'relationship' => 'Hermano', 'percent' => 40]],
        ...$overrides,
    ];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 18:00:00', 'UTC'));
    Notification::fake();
    Storage::fake(config()->string('filesystems.onboarding_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($this->a);
    // As a hire arrives: without gender until their CURP, without an area, and here without a center either.
    $this->person = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Gerardo Treviño Flores', 'email' => 'gerardo@example.com', 'hired_on' => '2026-12-01', 'gender' => null, 'area_id' => null, 'work_center_id' => null]);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    $this->rejected = OnboardingDocumentFactory::new()->rejected()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Comprobante de domicilio', 'position' => 0, 'rejection_note' => 'La foto salió borrosa.']);
    $this->pending = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Cuenta para nómina', 'position' => 1]);
    $this->accepted = OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 2]);
    Storage::disk(config()->string('filesystems.onboarding_files'))->put((string) $this->rejected->path, '%PDF-1.7 borroso');
    enteredAs($this->person->id);
    resolve(WorkerSessionStore::class)->prove();
});

it('reaches «Mi ingreso» as a hire without gender, area nor center, first in their start, with what is missing', function (): void {
    $this->get(route('worker.pending', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('frame.sections.0.key', 'onboarding')->where('frame.sections.0.label', 'Mi ingreso')->where('frame.sections.0.pending', 2)->etc());

    $this->get(route('portal.onboarding.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('onboarding/portal/mine')
            ->where('company', 'Aceros del Norte')
            ->where('startsOn', '2026-12-01')
            ->where('progress', ['ready' => 1, 'total' => 3])
            ->where('documents.0.name', 'Comprobante de domicilio')
            ->where('documents.0.status', 'rejected')
            ->where('documents.0.rejection', ['reason' => 'No se lee', 'note' => 'La foto salió borrosa.'])
            ->where('documents.1.status', 'pending')
            ->where('documents.2.status', 'accepted')
            ->where('identity', ['curp' => null, 'rfc' => null, 'nss' => null])
            ->where('contract', ['maritalStatus' => null, 'nationality' => null, 'address' => null, 'genderConfirmed' => null, 'beneficiaries' => []])
            ->etc());
});

it('without proof 403 proofRequired', function (): void {
    resolve(WorkerSessionStore::class)->start($this->person->id, App\Modules\WorkerAccess\Enums\EntryVia::IssuedLink);

    $this->getJson(route('portal.onboarding.show', 'acme'))->assertForbidden()->assertJson(['proofRequired' => true]);
    $this->postJson(route('portal.onboarding.documents.store', ['acme', $this->pending->id]), ['file' => phonePhoto()])->assertForbidden()->assertJson(['proofRequired' => true]);
    $this->putJson(route('portal.onboarding.data.update', 'acme'), myData())->assertForbidden()->assertJson(['proofRequired' => true]);
    $this->get(route('portal.onboarding.show', 'acme'))->assertRedirect(route('worker.proof.show', 'acme'));
    expect(EmploymentContract::query()->exists())->toBeFalse()->and($this->pending->refresh()->status)->toBe(DocumentStatus::Pending);
});

it('upload replaces a rejected document', function (): void {
    $old = (string) $this->rejected->path;

    $this->from(route('portal.onboarding.show', 'acme'))->post(route('portal.onboarding.documents.store', ['acme', $this->rejected->id]), ['file' => phonePhoto()])
        ->assertSessionHasNoErrors()->assertRedirect(route('portal.onboarding.show', 'acme'));

    $document = $this->rejected->refresh();
    expect($document)->status->toBe(DocumentStatus::Uploaded)->mime->toBe('image/jpeg')->original_name->toBe('recibo.jpg')
        ->rejection_reason->toBeNull()->rejection_note->toBeNull()->reviewed_at->toBeNull()
        ->and($document->uploaded_at?->toIso8601String())->toBe('2026-11-27T18:00:00+00:00')
        ->and($document->path)->not->toBe($old)
        ->and(Storage::disk(config()->string('filesystems.onboarding_files'))->exists($old))->toBeFalse()
        ->and(Storage::disk(config()->string('filesystems.onboarding_files'))->exists((string) $document->path))->toBeTrue()
        ->and($this->file->refresh()->status)->toBe(FileStatus::Review);
});

it('hands in a pending document and may change one waiting for review, but never an accepted one', function (): void {
    $this->post(route('portal.onboarding.documents.store', ['acme', $this->pending->id]), ['file' => UploadedFile::fake()->createWithContent('estado.pdf', '%PDF-1.7 carátula')])->assertSessionHasNoErrors();
    expect($this->pending->refresh())->status->toBe(DocumentStatus::Uploaded)->mime->toBe('application/pdf');

    $this->post(route('portal.onboarding.documents.store', ['acme', $this->pending->id]), ['file' => phonePhoto('otra.jpg')])->assertSessionHasNoErrors();
    expect($this->pending->refresh()->original_name)->toBe('otra.jpg');

    $this->post(route('portal.onboarding.documents.store', ['acme', $this->accepted->id]), ['file' => phonePhoto()])->assertSessionHasErrors(['file' => 'Este documento ya fue aceptado.']);
    expect($this->accepted->refresh()->original_name)->toBe('recibo-luz.pdf');
});

it('a full storage of the company answers on the field, never with a 500', function (): void {
    app()->instance(App\Modules\Billing\Contracts\StorageGuard::class, new class implements App\Modules\Billing\Contracts\StorageGuard
    {
        public function admit(string $path, int $bytes): void
        {
            throw new App\Modules\Billing\Exceptions\StorageQuotaExceeded;
        }

        public function release(string $path, int $bytes): void {}
    });

    $this->post(route('portal.onboarding.documents.store', ['acme', $this->pending->id]), ['file' => phonePhoto()])
        ->assertSessionHasErrors(['file' => 'Por ahora no podemos recibir su archivo. Inténtelo de nuevo más tarde.']);
    expect($this->pending->refresh()->status)->toBe(DocumentStatus::Pending);
});

it('refuses what is not a PDF nor a photo, or none at all', function (): void {
    $this->post(route('portal.onboarding.documents.store', ['acme', $this->pending->id]), ['file' => UploadedFile::fake()->createWithContent('virus.exe', 'MZ')])->assertSessionHasErrors(['file' => 'El archivo debe ser un PDF o una foto JPG o PNG.']);
    $this->post(route('portal.onboarding.documents.store', ['acme', $this->pending->id]), [])->assertSessionHasErrors('file');
    expect($this->pending->refresh()->status)->toBe(DocumentStatus::Pending);
});

it('a duplicate CURP shows the field error', function (): void {
    Employee::factory()->create(['tenant_id' => $this->a->id]);
    $other = Employee::factory()->create(['tenant_id' => $this->a->id]);
    resolve(App\Modules\Organization\Contracts\IdentityDocuments::class)->record($other->id, new App\Modules\Organization\Data\IdentityDocumentsData(MY_CURP, null, null));

    $this->put(route('portal.onboarding.data.update', 'acme'), myData())->assertSessionHasErrors(['curp' => 'Esta CURP ya está registrada en tu empresa']);
    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['curp' => 'GODE561231HDFRRN01']))->assertSessionHasErrors(['curp' => 'La CURP no tiene un formato válido']);

    expect($this->person->refresh()->curp)->toBeNull()->and($this->person->gender)->toBeNull()
        ->and(EmploymentContract::query()->exists())->toBeFalse();
});

it('names the RFC or the NSS that another person already has, or that is mistyped, on its own field', function (string $field, string $mistyped, string $duplicate, string $invalid): void {
    $other = Employee::factory()->create(['tenant_id' => $this->a->id]);
    resolve(App\Modules\Organization\Contracts\IdentityDocuments::class)->record($other->id, new App\Modules\Organization\Data\IdentityDocumentsData(null, $field === 'rfc' ? 'HEGG560427AB1' : null, $field === 'nss' ? '12345678903' : null));

    $this->put(route('portal.onboarding.data.update', 'acme'), myData())->assertSessionHasErrors([$field => $duplicate]);
    $this->put(route('portal.onboarding.data.update', 'acme'), myData([$field => $mistyped]))->assertSessionHasErrors([$field => $invalid]);
})->with([
    'RFC' => ['rfc', 'XXXX', 'Este RFC ya está registrado en tu empresa', 'El RFC no tiene un formato válido'],
    'NSS' => ['nss', '12345678900', 'Este NSS ya está registrado en tu empresa', 'El NSS no tiene un formato válido'],
]);

it('gender is shown from the CURP and confirmable', function (string $answer, bool $confirmed): void {
    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['gender_confirmed' => $answer]))->assertSessionHasNoErrors();

    expect($this->person->refresh()->gender)->toBe(Gender::Male);
    $this->get(route('portal.onboarding.show', 'acme'))->assertInertia(fn (Assert $page) => $page
        ->where('identity', ['curp' => MY_CURP, 'rfc' => 'HEGG560427AB1', 'nss' => '12345678903'])
        ->where('contract.genderConfirmed', $confirmed)->etc());
})->with([['yes', true], ['no', false]]);

it('asks whether the gender of the CURP is right whenever a CURP is sent', function (): void {
    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['gender_confirmed' => null]))->assertSessionHasErrors('gender_confirmed');
    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['curp' => null, 'gender_confirmed' => null]))->assertSessionHasNoErrors();
});

it('puts the error of a short or mistyped CURP on the CURP, not on the gender question it cannot show', function (string $curp): void {
    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['curp' => $curp, 'gender_confirmed' => null]))
        ->assertSessionHasErrors(['curp' => 'La CURP no tiene un formato válido'])
        ->assertSessionDoesntHaveErrors('gender_confirmed');

    expect($this->person->refresh()->curp)->toBeNull()->and(EmploymentContract::query()->exists())->toBeFalse();
})->with(['short' => 'GODE561231', 'mistyped' => 'GODE561231HDFRRN01']);

it('beneficiaries must sum 100', function (array $percents, bool $passes): void {
    $beneficiaries = array_map(fn (int $percent): array => ['name' => 'Persona', 'relationship' => 'Hermano', 'percent' => $percent], $percents);
    $response = $this->put(route('portal.onboarding.data.update', 'acme'), myData(['beneficiaries' => $beneficiaries]));

    if ($passes) {
        $response->assertSessionHasNoErrors();
        expect(EmploymentContract::query()->sole()->beneficiaries)->toHaveCount(count($percents));
    } else {
        $response->assertSessionHasErrors(['beneficiaries' => 'Los porcentajes deben sumar 100 %.']);
        expect(EmploymentContract::query()->exists())->toBeFalse();
    }
})->with([
    'one at 100' => [[100], true],
    'two at 60 and 40' => [[60, 40], true],
    'one short' => [[60, 39], false],
    'one over' => [[60, 41], false],
    'one alone below' => [[99], false],
]);

it('saves no beneficiaries when none are given, and refuses one without name, relationship or a percent from 1 to 100', function (): void {
    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['beneficiaries' => []]))->assertSessionHasNoErrors();
    expect(EmploymentContract::query()->sole()->beneficiaries)->toBe([]);

    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['beneficiaries' => [['name' => '', 'relationship' => '', 'percent' => 0], ['name' => 'A', 'relationship' => 'B', 'percent' => 100]]]))
        ->assertSessionHasErrors(['beneficiaries.0.name', 'beneficiaries.0.relationship', 'beneficiaries.0.percent']);
});

it('marital status, nationality and address are saved encrypted on the contract and never on the candidate', function (): void {
    $candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    $before = DB::table('candidates')->where('id', $candidate->id)->first();

    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['marital_status' => 'married']))->assertSessionHasNoErrors();

    $contract = EmploymentContract::query()->sole();
    expect($contract)->onboarding_file_id->toBe($this->file->id)->marital_status->toBe('married')->nationality->toBe('Mexicana')
        ->address->toBe('Río Bravo 214, Valle del Mezquital, Apodaca, N.L., 66632')
        ->beneficiaries->toBe([['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 60], ['name' => 'Luis Treviño Flores', 'relationship' => 'Hermano', 'percent' => 40]]);
    $raw = json_encode(DB::table('employment_contracts')->where('id', $contract->id)->first(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    expect($raw)->not->toContain('married')->not->toContain('Mexicana')->not->toContain('Río Bravo')->not->toContain('María Flores')
        ->and(DB::table('candidates')->where('id', $candidate->id)->first())->toEqual($before)
        ->and(json_encode(DB::table('candidates')->get(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))->not->toContain('Río Bravo')->not->toContain('Mexicana');

    $this->get(route('portal.onboarding.show', 'acme'))->assertInertia(fn (Assert $page) => $page
        ->where('contract.maritalStatus', 'married')->where('contract.nationality', 'Mexicana')->where('contract.beneficiaries.1.percent', 40)->etc());
});

it('refuses a marital status it does not know, and keeps the data the person sends again in one contract', function (): void {
    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['marital_status' => 'complicated']))->assertSessionHasErrors('marital_status');

    $this->put(route('portal.onboarding.data.update', 'acme'), myData())->assertSessionHasNoErrors();
    $this->put(route('portal.onboarding.data.update', 'acme'), myData(['nationality' => 'Guatemalteca']))->assertSessionHasNoErrors();

    expect(EmploymentContract::query()->sole()->nationality)->toBe('Guatemalteca');
});

it('another employee\'s file is 404', function (): void {
    $other = Employee::factory()->create(['tenant_id' => $this->a->id]);
    $theirs = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $other->id])->id]);
    $b = Tenant::factory()->create();
    $elsewhere = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $b->id]);

    $this->post(route('portal.onboarding.documents.store', ['acme', $theirs->id]), ['file' => phonePhoto()])->assertNotFound();
    $this->post(route('portal.onboarding.documents.store', ['acme', $elsewhere->id]), ['file' => phonePhoto()])->assertNotFound();
    expect(OnboardingDocument::query()->whereKey($theirs->id)->sole()->status)->toBe(DocumentStatus::Pending);
});

it('disappears once the file is complete, and without the module', function (): void {
    $this->file->update(['status' => FileStatus::Complete, 'completed_at' => now()]);

    $this->get(route('portal.onboarding.show', 'acme'))->assertNotFound();
    $this->put(route('portal.onboarding.data.update', 'acme'), myData())->assertNotFound();
    $this->get(route('worker.pending', 'acme'))->assertInertia(fn (Assert $page) => $page->where('frame.sections', fn ($sections): bool => collect($sections)->doesntContain('key', 'onboarding'))->etc());

    $this->file->update(['status' => FileStatus::Collecting, 'completed_at' => null]);
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));
    $this->get(route('portal.onboarding.show', 'acme'))->assertNotFound();
    expect(resolve(OnboardingWorkerSection::class)->for(resolve(WorkerSessionStore::class)->current() ?? throw new LogicException))->toBeNull();
});

it('no values in logs', function (): void {
    Log::spy();

    $this->post(route('portal.onboarding.documents.store', ['acme', $this->rejected->id]), ['file' => phonePhoto()])->assertSessionHasNoErrors();
    $this->put(route('portal.onboarding.data.update', 'acme'), myData())->assertSessionHasNoErrors();

    Log::shouldHaveReceived('info')->with('onboarding.document_uploaded', ['document_id' => $this->rejected->id, 'file_id' => $this->file->id]);
    Log::shouldHaveReceived('info')->with('onboarding.identity_saved', ['file_id' => $this->file->id, 'gender_confirmed' => true]);
    Log::shouldHaveReceived('info')->with('onboarding.beneficiaries_saved', ['file_id' => $this->file->id, 'beneficiaries' => 2]);
    $logged = [];
    Log::shouldHaveReceived('info')->withArgs(function (string $event, array $context = []) use (&$logged): bool {
        $logged[] = $event.json_encode($context, JSON_UNESCAPED_UNICODE);

        return true;
    });
    expect(implode("\n", $logged))->not->toContain(MY_CURP)->not->toContain('HEGG560427AB1')->not->toContain('12345678903')
        ->not->toContain('Río Bravo')->not->toContain('Mexicana')->not->toContain('single')->not->toContain('María')->not->toContain('recibo.jpg');
});

/** The offer the person accepted, starting on `$startOn`, as Recruitment gives it. */
function myAcceptedOffer(string $startOn): void
{
    app()->instance(HiredOffers::class, new readonly class($startOn) implements HiredOffers
    {
        public function __construct(private string $startOn) {}

        public function forEmployee(string $employeeId): HiredOfferData
        {
            return new HiredOfferData('Supervisor de turno', '00000000-0000-4000-8000-000000000000', 2_000_000, 'MONTH', CarbonImmutable::parse($this->startOn), 'indefinite', 30, null, false, null, null, null);
        }
    });
}

it('dates their first day by the offer they accepted: a past one has started, and someone who already worked here changes position', function (): void {
    $this->person->update(['hired_on' => '2026-05-02']);
    myAcceptedOffer('2026-11-21');

    $this->get(route('portal.onboarding.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('startsOn', '2026-11-21')->where('started', true)->where('move', true)->etc());
});

it('says a first day still to come has not started, and a new person does not change position', function (): void {
    myAcceptedOffer('2026-12-01');

    $this->get(route('portal.onboarding.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('startsOn', '2026-12-01')->where('started', false)->where('move', false)->etc());
});

it('counts the required documents only, as RH does', function (): void {
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Aviso de retención Infonavit', 'required' => false, 'position' => 3]);

    $this->get(route('portal.onboarding.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('progress', ['ready' => 1, 'total' => 3])->has('documents', 4)->etc());
});

it('counts in the start only the required documents still owed', function (): void {
    OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Aviso de retención Infonavit', 'required' => false, 'position' => 3]);

    $this->get(route('worker.pending', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('frame.sections.0.key', 'onboarding')->where('frame.sections.0.pending', 2)->etc());
});
