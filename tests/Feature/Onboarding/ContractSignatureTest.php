<?php

declare(strict_types=1);

use App\Modules\Onboarding\Actions\AcknowledgeContract;
use App\Modules\Onboarding\Actions\FillContract;
use App\Modules\Onboarding\Data\ContractTerms;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Support\ContractPage;
use App\Modules\Onboarding\Support\ContractSignableSource;
use App\Modules\Onboarding\Support\FileProgress;
use App\Modules\Onboarding\Support\PortalOnboarding;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Data\HiredOfferData;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PortalSigning;

mutates(ContractSignableSource::class, AcknowledgeContract::class, PortalOnboarding::class, ContractPage::class, FileProgress::class);

/*
 * The acknowledgement of the contract of art. 25 LFT is an acta of signature (spec «Firma por documento» §7, criterio C-16 of
 * reclutamiento): the person reads it, draws the signature and confirms with their key, whose challenge is the hash of the
 * manifest, which carries the text. Never at the tablet (the salary on a shared screen) and never without a signature: without
 * a key the person creates one first. The valid signature of the contract is still the one on paper.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 18:00:00', 'UTC'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte', 'legal_name' => 'Aceros del Norte, S.A. de C.V.', 'rfc' => 'ANO050311KJ2']);
    workIn($this->a);
    $this->center = WorkCenter::factory()->for($this->a)->create(['name' => 'CEDIS Escobedo', 'street' => 'Carretera a Colombia', 'exterior_number' => 'km 9.5', 'neighborhood' => 'Industrial',
        'postal_code' => '66050', 'municipality' => 'Escobedo', 'state' => MexicanState::NuevoLeon]);
    $this->person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'name' => 'Gerardo Treviño Flores', 'job_title' => 'Técnico de mantenimiento',
        'hired_on' => '2026-12-01']);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    resolve(IdentityDocuments::class)->record($this->person->id, new IdentityDocumentsData('GODE561231HDFRRN00', 'HEGG560427AB1', '12345678903'));
    $this->contract = EmploymentContract::query()->create(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'marital_status' => 'single', 'nationality' => 'Mexicana',
        'address' => 'Río Bravo 214, Valle del Mezquital, Apodaca, N.L., 66632',
        'beneficiaries' => [['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 100]]]);
    app()->instance(HiredOffers::class, new readonly class(new HiredOfferData(jobTitle: 'Técnico de mantenimiento', workCenterId: $this->center->id, salaryCents: 2_000_000, salaryUnit: 'MONTH', startOn: CarbonImmutable::parse('2026-12-01'), contractType: 'indefinite', probationDays: 30, conditions: null, managementOrSpecialist: false, schedule: 'Diurna de 48 horas a la semana.', description: 'Mantenimiento de montacargas.', workMode: 'onsite')) implements HiredOffers
    {
        public function __construct(private HiredOfferData $offer) {}

        public function forEmployee(string $employeeId): HiredOfferData
        {
            return $this->offer;
        }
    });
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    $this->hr = memberOf($this->a, TenantRole::Hr);
});

/** The text Gerardo signs of his contract, as it reads now. */
const GERARDO_CONTRACT_TEXT = "Contrato individual de trabajo por tiempo indeterminado\nAceros del Norte, S.A. de C.V.\n\n"
    ."Celebran este contrato, con fundamento en el artículo 25 de la Ley Federal del Trabajo, Aceros del Norte, S.A. de C.V., y Gerardo Treviño Flores, conforme a lo siguiente:\n\n"
    .'I. Datos de las partes. Trabajador: Gerardo Treviño Flores, de nacionalidad mexicana, de 69 años, hombre, soltero(a), CURP GODE561231HDFRRN00, RFC HEGG560427AB1, con domicilio en Río Bravo 214, Valle del Mezquital, Apodaca, N.L., 66632. '
    ."Patrón: Aceros del Norte, S.A. de C.V., RFC ANO050311KJ2, con domicilio en Carretera a Colombia km 9.5, col. Industrial, C.P. 66050, Escobedo, Nuevo León.\n\n"
    ."II. Duración. Por tiempo indeterminado, a partir del 1 de diciembre de 2026, con un periodo de prueba de 30 días (art. 39-A).\n\n"
    ."III. Servicios. Técnico de mantenimiento: Mantenimiento de montacargas.\n\n"
    ."IV. Lugar de trabajo. CEDIS Escobedo, Carretera a Colombia km 9.5, col. Industrial, C.P. 66050, Escobedo, Nuevo León.\n\n"
    ."V. Jornada. Diurna de 48 horas a la semana.\n\n"
    ."VI. Salario. $20,000.00\u{A0}MXN mensuales.\n\n"
    ."VII. Día y lugar de pago. Por quincena, por transferencia.\n\n"
    ."VIII. Capacitación. La persona trabajadora recibirá la capacitación y el adiestramiento de los planes y programas de la empresa (art. 153-A).\n\n"
    ."IX. Descansos, vacaciones y otras condiciones. Un día de descanso con goce de salario íntegro por cada seis de trabajo (art. 69). Vacaciones conforme al art. 76, con una prima vacacional de al menos 25 % (art. 80). Aguinaldo de al menos 15 días de salario (art. 87).\n\n"
    ."X. Beneficiarios. Para el pago de los salarios y las prestaciones pendientes en caso de fallecimiento (art. 501): María Flores Garza (madre), 100 %.\n\n"
    ."Leído el contrato, las partes lo firman por duplicado en Escobedo, Nuevo León, el ____ de ______________ de ______.\n\n"
    .'Firmo que recibí y leí este contrato. Este acuse no sustituye mi firma del contrato en papel.';

function contractSource(): ContractSignableSource
{
    return resolve(ContractSignableSource::class);
}

/** Gerardo signs his contract from his phone, with a key of his. */
function signContract(object $test): Illuminate\Testing\TestResponse
{
    $phone = PortalSigning::phone($test->person);
    asPerson($test->person->id);

    return PortalSigning::sign($test->person, 'acme', 'onboarding.contract', $test->file->id, $phone);
}

it('hands out the contract as a document to sign with a stroke, never at the tablet nor without a signature', function (): void {
    $document = contractSource()->find('onboarding.contract', $this->file->id, Signer::person($this->person->id));

    expect(contractSource()->kinds())->toBe(['onboarding.contract'])
        ->and(contractSource()->ability())->toBe('review-onboarding-documents')
        ->and($document?->kind)->toBe('onboarding.contract')
        ->and($document?->reference)->toBe($this->file->id)
        ->and($document?->title)->toBe('Contrato individual de trabajo por tiempo indeterminado')
        ->and($document?->text)->toBe(GERARDO_CONTRACT_TEXT)
        ->and($document?->fileSha256)->toBeNull()
        ->and($document?->withStroke)->toBeTrue()
        ->and($document?->onTablet)->toBeFalse()
        ->and($document?->unsignedUrl)->toBeNull()
        ->and($document?->answer)->toBe([])
        ->and($document?->returnUrl)->toBe(route('portal.onboarding.show', 'acme'));
});

it('the person signs the acknowledgement with their key, and the contract keeps the acta id and the text it says', function (): void {
    Log::spy();

    signContract($this)->assertOk()->assertJson(['redirect' => PortalSigning::urls('acme', 'onboarding.contract', $this->file->id)['show']]);

    $acta = Signature::query()->sole();
    $contract = $this->contract->refresh();
    expect($acta->kind)->toBe('onboarding.contract')
        ->and($acta->reference)->toBe($this->file->id)
        ->and($acta->signer_employee_id)->toBe($this->person->id)
        ->and($acta->text)->toBe(GERARDO_CONTRACT_TEXT)
        ->and($acta->method->value)->toBe('worker_key')
        ->and($contract->acknowledged_signature_id)->toBe($acta->id)
        ->and($contract->acknowledged_credential_id)->toBeNull()
        ->and($contract->acknowledged_sha256)->toBe(resolve(App\Modules\Onboarding\Support\ContractSheet::class)->for($this->file)->sha256())
        ->and($contract->acknowledged_text)->toBe(resolve(App\Modules\Onboarding\Support\ContractSheet::class)->for($this->file)->text())
        ->and($contract->acknowledged_at?->toIso8601String())->toBe('2026-11-27T18:00:00+00:00')
        ->and($contract->acknowledgement()['state'])->toBe('signed');
    Log::shouldHaveReceived('info')->with('onboarding.contract_acknowledged', ['file_id' => $this->file->id, 'signature_id' => $acta->id])->once();
});

it('goes back to «Mi ingreso» while the file waits for more, and to the person\'s start when the signature completes it', function (): void {
    expect(contractSource()->find('onboarding.contract', $this->file->id, Signer::person($this->person->id))?->returnUrl)->toBe(route('portal.onboarding.show', 'acme'));

    OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'INE']);
    $document = contractSource()->find('onboarding.contract', $this->file->id, Signer::person($this->person->id));
    expect($document?->returnUrl)->toBe(route('worker.home', 'acme'));

    signContract($this)->assertOk();
    expect($this->file->refresh()->status)->toBe(FileStatus::Complete);
    $this->get(PortalSigning::urls('acme', 'onboarding.contract', $this->file->id)['show'])->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('signed.returnUrl', route('worker.home', 'acme'))->etc());
    $this->followingRedirects()->get(route('worker.home', 'acme'))->assertOk();
});

it('offers no confirmation without a signature to a person without a key, only to create one', function (): void {
    asPerson($this->person->id);

    $this->get(PortalSigning::urls('acme', 'onboarding.contract', $this->file->id)['show'])->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('hasKey', false)->where('unsignedUrl', null)->where('keyUrl', route('worker.key.show', 'acme'))->etc());
});

it('is never signed at the center\'s tablet', function (): void {
    $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin('482913')->create(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    $document = contractSource()->find('onboarding.contract', $this->file->id, Signer::person($this->person->id)) ?? throw new LogicException;

    expect(fn () => resolve(DocumentSignatures::class)->signWithBadge($document, $badge->id, $this->person->id, Stroke::fromInput(PortalSigning::STROKE) ?? throw new LogicException,
        fn (string $id, $frozen): bool => contractSource()->signed($frozen, Signer::person($this->person->id), $id)))->toThrow(InvalidArgumentException::class, 'This document is not signed on the tablet.')
        ->and(Signature::query()->count())->toBe(0)
        ->and($this->contract->refresh()->acknowledged_at)->toBeNull();
});

it('finds only the contract of the person\'s open file, whole and not acknowledged, in a company with Ingreso', function (string $case): void {
    $signer = Signer::person($this->person->id);
    $reference = $this->file->id;
    $answer = [];
    match ($case) {
        'an account' => $signer = Signer::account($this->hr->id),
        'an answer' => $answer = ['read' => true],
        'an uppercase reference' => $reference = strtoupper($reference),
        'not an id' => $reference = 'contract-1',
        'another person' => $signer = Signer::person(Employee::factory()->create(['tenant_id' => $this->a->id])->id),
        'missing a fraction' => $this->contract->update(['pay_day' => null]),
        'complete' => $this->file->update(['status' => FileStatus::Complete, 'completed_at' => now()]),
        'cancelled' => $this->file->update(['status' => FileStatus::Cancelled]),
        'acknowledged' => signContract($this)->assertOk(),
        'Ingreso stopped' => resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'another company' => $reference = OnboardingFileFactory::new()->createOne(['tenant_id' => Tenant::factory()->create()->id])->id,
    };
    workIn($this->a);

    expect(contractSource()->find('onboarding.contract', $reference, $signer, $answer))->toBeNull()
        ->and(contractSource()->find('leave.statement', $this->file->id, Signer::person($this->person->id)))->toBeNull();
})->with(['an account', 'an answer', 'an uppercase reference', 'not an id', 'another person', 'missing a fraction', 'complete', 'cancelled', 'acknowledged', 'Ingreso stopped', 'another company']);

it('asks again for a contract whose terms RH changed after it was acknowledged', function (): void {
    signContract($this)->assertOk();

    resolve(FillContract::class)->handle($this->file, new ContractTerms(schedule: 'Nocturna de 42 horas a la semana.', payDay: 'Por quincena', payPlace: 'por transferencia'));

    expect(contractSource()->find('onboarding.contract', $this->file->id, Signer::person($this->person->id))?->text)->toContain("V. Jornada. Nocturna de 42 horas a la semana.\n\n");
});

it('opens no contract of another company to sign, even with its file id', function (): void {
    $other = Tenant::factory()->create();
    $foreign = OnboardingFileFactory::new()->createOne(['tenant_id' => $other->id, 'employee_id' => Employee::factory()->create(['tenant_id' => $other->id])->id]);
    PortalSigning::phone($this->person);
    asPerson($this->person->id);

    $this->get(PortalSigning::urls('acme', 'onboarding.contract', $foreign->id)['show'])->assertNotFound();
    $this->get(PortalSigning::urls('acme', 'onboarding.contract', OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id])->id)['show'])->assertNotFound();
});

it('keeps nothing when the contract changed after it was found: acknowledged, changed, closed or of someone else', function (string $case): void {
    $document = contractSource()->find('onboarding.contract', $this->file->id, Signer::person($this->person->id)) ?? throw new LogicException;
    $signer = Signer::person($this->person->id);
    match ($case) {
        'acknowledged in between' => signContract($this)->assertOk(),
        'terms changed' => resolve(FillContract::class)->handle($this->file, new ContractTerms(schedule: 'Nocturna de 42 horas a la semana.', payDay: 'Por quincena', payPlace: 'por transferencia')),
        'file cancelled' => $this->file->update(['status' => FileStatus::Cancelled]),
        'someone else' => $signer = Signer::person(Employee::factory()->create(['tenant_id' => $this->a->id])->id),
        'an account' => $signer = Signer::account($this->hr->id),
    };
    workIn($this->a);
    $before = $this->contract->refresh()->only(['acknowledged_at', 'acknowledged_signature_id', 'acknowledged_sha256']);

    $kept = DB::transaction(fn (): bool => contractSource()->signed($document, $signer, '0b6c6a4e-2f7d-4c1a-9a51-6f3a1c2d9e10'));

    expect($kept)->toBeFalse()
        ->and($this->contract->refresh()->only(['acknowledged_at', 'acknowledged_signature_id', 'acknowledged_sha256']))->toEqual($before)
        ->and($this->contract->acknowledged_signature_id)->not->toBe('0b6c6a4e-2f7d-4c1a-9a51-6f3a1c2d9e10');
})->with(['acknowledged in between', 'terms changed', 'file cancelled', 'someone else', 'an account']);

it('records one acta when two signatures begun on the same contract are completed', function (): void {
    $phone = PortalSigning::phone($this->person);
    asPerson($this->person->id);
    $first = PortalSigning::begin('acme', 'onboarding.contract', $this->file->id)->assertOk()->json();
    $second = PortalSigning::begin('acme', 'onboarding.contract', $this->file->id)->assertOk()->json();

    PortalSigning::complete($this->person, 'acme', 'onboarding.contract', $this->file->id, $phone, $first)->assertOk();
    PortalSigning::complete($this->person, 'acme', 'onboarding.contract', $this->file->id, $phone, $second)->assertStatus(409)->assertJson(['reason' => 'changed']);

    expect(Signature::query()->count())->toBe(1);
});

it('waits for the contract of the person\'s open file, and counts those of the company still to acknowledge', function (): void {
    $waiting = Employee::factory()->create(['tenant_id' => $this->a->id]);
    OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $waiting->id]);

    expect(array_map(fn ($document) => $document->reference, contractSource()->pendingFor(Signer::person($this->person->id))))->toBe([$this->file->id])
        ->and(contractSource()->pendingFor(Signer::person($waiting->id)))->toBe([])
        ->and(contractSource()->pendingFor(Signer::account($this->hr->id)))->toBe([])
        ->and(contractSource()->pendingCount())->toBe(1);

    signContract($this)->assertOk();
    workIn($this->a);
    expect(contractSource()->pendingCount())->toBe(0);

    resolve(FillContract::class)->handle($this->file, new ContractTerms(schedule: 'Nocturna de 42 horas a la semana.', payDay: 'Por quincena', payPlace: 'por transferencia'));
    expect(contractSource()->pendingCount())->toBe(1);

    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));
    expect(contractSource()->pendingCount())->toBe(0);
});

it('links «Mi ingreso» to sign the contract, and once signed to the acta', function (): void {
    $phone = PortalSigning::phone($this->person);
    asPerson($this->person->id);
    $this->get(route('portal.onboarding.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.signUrl', PortalSigning::urls('acme', 'onboarding.contract', $this->file->id)['show'])
            ->where('contractSheet.actaUrl', null)->missing('contractSheet.optionsUrl')->missing('contractSheet.acknowledgeUrl')->etc());

    PortalSigning::sign($this->person, 'acme', 'onboarding.contract', $this->file->id, $phone)->assertOk();

    $acta = Signature::query()->sole();
    $this->get(route('portal.onboarding.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.acknowledged', true)->where('contractSheet.signUrl', null)
            ->where('contractSheet.actaUrl', route('signatures.portal.print', ['acme', $acta->id]))->etc());
});

it('gives RH the level and the folio of the acta with a link to print it, never its stroke nor its text', function (): void {
    signContract($this)->assertOk();
    $acta = Signature::query()->sole();

    $response = $this->actingAs($this->hr)->get(route('tenant.onboarding.contract.show', ['acme', $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement', ['state' => 'signed', 'on' => '2026-11-27'])
            ->where('acta', ['level' => 'Firmado con su llave', 'folio' => SignatureFolio::of($acta), 'url' => route('tenant.signatures.print', ['acme', $acta->id])])->etc());

    expect((string) $response->getContent())->not->toContain('strokes')->not->toContain('Firmo que recibí');
});

it('says an acknowledgement made with the key before the actas was one, never «Confirmación sin firma», with no acta to print', function (): void {
    $key = WorkerCredential::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    $draft = resolve(App\Modules\Onboarding\Support\ContractSheet::class)->for($this->file);
    $this->contract->update(['acknowledged_credential_id' => $key->id, 'acknowledged_at' => now(), 'acknowledged_sha256' => $draft->sha256(), 'acknowledged_text' => $draft->text()]);

    $response = $this->actingAs($this->hr)->get(route('tenant.onboarding.contract.show', ['acme', $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement.state', 'signed')->where('acta', ['level' => 'Firmado con su llave', 'folio' => null, 'url' => null])->etc());

    expect((string) $response->getContent())->not->toContain('Confirmación sin firma');
});

it('shows no acta while the acknowledgement is pending or outdated', function (): void {
    $this->actingAs($this->hr)->get(route('tenant.onboarding.contract.show', ['acme', $this->file->id]))->assertInertia(fn (Assert $page) => $page->where('acta', null)->etc());

    signContract($this)->assertOk();
    resolve(FillContract::class)->handle($this->file, new ContractTerms(schedule: 'Nocturna de 42 horas a la semana.', payDay: 'Por quincena', payPlace: 'por transferencia'));

    $this->actingAs($this->hr)->get(route('tenant.onboarding.contract.show', ['acme', $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement.state', 'outdated')->where('acta', null)->etc());
});

it('prints the acta for its signer and for whoever reviews the documents, and to nobody else', function (): void {
    signContract($this)->assertOk();
    $acta = Signature::query()->sole();
    $print = route('tenant.signatures.print', ['acme', $acta->id]);

    $this->get(route('signatures.portal.print', ['acme', $acta->id]))->assertOk()->assertSee('Firmo que recibí y leí este contrato.');
    $this->actingAs($this->hr)->get($print)->assertOk();
    $this->actingAs(memberOf($this->a, TenantRole::Owner))->get($print)->assertOk();
    $this->actingAs(memberOf($this->a, TenantRole::Viewer))->get($print)->assertForbidden();
    $this->actingAs(memberOf($this->a, TenantRole::Committee))->get($print)->assertForbidden();
    $this->actingAs(memberOf(Tenant::factory()->create(['slug' => 'otra']), TenantRole::Hr))->get(route('tenant.signatures.print', ['otra', $acta->id]))->assertNotFound();

    workIn($this->a);
    expect(contractSource()->mayPrint('onboarding.contract', $this->file->id, $this->hr->id))->toBeTrue()
        ->and(contractSource()->mayPrint('leave.statement', $this->file->id, $this->hr->id))->toBeFalse()
        ->and(contractSource()->mayPrint('onboarding.contract', 'contract-1', $this->hr->id))->toBeFalse()
        ->and(contractSource()->mayPrint('onboarding.contract', OnboardingFileFactory::new()->createOne(['tenant_id' => Tenant::factory()->create()->id])->id, $this->hr->id))->toBeFalse();
});

it('keeps an acknowledgement with exactly one way of signing: an acta or, before the actas, a key', function (): void {
    $key = WorkerCredential::factory()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    $both = fn () => $this->contract->update(['acknowledged_credential_id' => $key->id, 'acknowledged_signature_id' => '0b6c6a4e-2f7d-4c1a-9a51-6f3a1c2d9e10', 'acknowledged_at' => now(), 'acknowledged_sha256' => str_repeat('a', 64)]);
    $neither = fn () => $this->contract->update(['acknowledged_at' => now(), 'acknowledged_sha256' => str_repeat('a', 64)]);

    expect($both)->toThrow(Illuminate\Database\QueryException::class)
        ->and($neither)->toThrow(Illuminate\Database\QueryException::class);
});

it('opens the contract to sign and prints its acta only behind a recent proof, as «Mi ingreso» does', function (): void {
    $phone = PortalSigning::phone($this->person);
    $show = PortalSigning::urls('acme', 'onboarding.contract', $this->file->id)['show'];
    asPerson($this->person->id);
    $this->get($show)->assertOk();
    PortalSigning::sign($this->person, 'acme', 'onboarding.contract', $this->file->id, $phone)->assertOk();
    $acta = Signature::query()->sole();

    $this->travel(6)->minutes();

    $this->get($show)->assertOk();
    $this->get($show)->assertRedirect(route('worker.proof.show', 'acme'));
    $this->get(route('signatures.portal.print', ['acme', $acta->id]))->assertRedirect(route('worker.proof.show', 'acme'));
    $this->get(route('portal.onboarding.show', 'acme'))->assertRedirect(route('worker.proof.show', 'acme'));
});
