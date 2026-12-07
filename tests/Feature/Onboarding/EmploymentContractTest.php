<?php

declare(strict_types=1);

use App\Modules\Onboarding\Actions\AcknowledgeContract;
use App\Modules\Onboarding\Actions\FillContract;
use App\Modules\Onboarding\Data\ContractTerms;
use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Jobs\SendContractAcknowledgementRequest;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Notifications\ContractAcknowledgementRequested;
use App\Modules\Onboarding\Support\ContractSheet;
use App\Modules\Onboarding\Support\FileProgress;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Data\HiredOfferData;
use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PortalSigning;
use Tests\Support\SoftAuthenticator;

mutates(FillContract::class, AcknowledgeContract::class, ContractSheet::class, App\Modules\Onboarding\Actions\RequestContractAcknowledgement::class, SendContractAcknowledgementRequest::class, App\Modules\Onboarding\Support\ContractDraft::class, FileProgress::class);

// The contract of art. 25 LFT (design §7, artboards contrato and estado-contrato-bloqueado): it fills itself from the accepted
// offer and what the person captured in «Mi ingreso»; RH writes what neither says (the day and place of payment, the end of a
// fixed-term contract, or everything for a hire without an offer). It prints only with its ten fractions, and says which one
// is missing.

/** The offer a hire accepted, as Recruitment gives it, or none for a hire by hand. */
function hiredWith(?HiredOfferData $offer): void
{
    app()->instance(HiredOffers::class, new readonly class($offer) implements HiredOffers
    {
        public function __construct(private ?HiredOfferData $offer) {}

        public function forEmployee(string $employeeId): ?HiredOfferData
        {
            return $this->offer;
        }
    });
}

/** @param  array<string, mixed>  $overrides */
function acceptedOffer(string $centerId, array $overrides = []): HiredOfferData
{
    $values = [
        'jobTitle' => 'Técnico de mantenimiento', 'workCenterId' => $centerId, 'salaryCents' => 2_000_000, 'salaryUnit' => 'MONTH',
        'startOn' => CarbonImmutable::parse('2026-12-01'), 'contractType' => 'indefinite', 'probationDays' => 30,
        'conditions' => 'Vales de despensa del 10 % del salario.', 'managementOrSpecialist' => false,
        'schedule' => 'Diurna de 48 horas a la semana, de lunes a sábado de 7:00 a 15:00.',
        'description' => 'Mantenimiento preventivo y correctivo de montacargas y bandas transportadoras.', 'workMode' => 'onsite',
        ...$overrides,
    ];

    return new HiredOfferData(...$values);
}

/**
 * What RH writes in «Completar contrato».
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function contractTerms(array $overrides = []): array
{
    return ['pay_day' => 'Por quincena, los días 15 y último de cada mes', 'pay_place' => 'por transferencia a la cuenta que la persona designó', ...$overrides];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 18:00:00', 'UTC'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte', 'legal_name' => 'Aceros del Norte, S.A. de C.V.', 'rfc' => 'ANO050311KJ2']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    $this->center = WorkCenter::factory()->for($this->a)->create(['name' => 'CEDIS Escobedo', 'street' => 'Carretera a Colombia', 'exterior_number' => 'km 9.5', 'neighborhood' => 'Industrial',
        'postal_code' => '66050', 'municipality' => 'Escobedo', 'state' => MexicanState::NuevoLeon]);
    $this->person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'name' => 'Gerardo Treviño Flores', 'job_title' => 'Técnico de mantenimiento',
        'hired_on' => '2026-12-01', 'gender' => null, 'area_id' => null]);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    resolve(IdentityDocuments::class)->record($this->person->id, new IdentityDocumentsData('GODE561231HDFRRN00', 'HEGG560427AB1', '12345678903'));
    $this->contract = EmploymentContract::query()->create(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'marital_status' => 'single', 'nationality' => 'Mexicana',
        'address' => 'Río Bravo 214, Valle del Mezquital, Apodaca, N.L., 66632',
        'beneficiaries' => [['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 60], ['name' => 'Luis Treviño Flores', 'relationship' => 'Hermano', 'percent' => 40]]]);
    hiredWith(acceptedOffer($this->center->id));
});

it('fills every fraction from the accepted offer', function (): void {
    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms())->assertSessionHasNoErrors()
        ->assertRedirect(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]));

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('onboarding/contract-print')
            ->where('person', 'Gerardo Treviño Flores')
            ->where('contract.printable', true)
            ->where('contract.missing', null)
            ->where('contract.title', 'Contrato individual de trabajo por tiempo indeterminado')
            ->where('contract.intro', 'Celebran este contrato, con fundamento en el artículo 25 de la Ley Federal del Trabajo, Aceros del Norte, S.A. de C.V., y Gerardo Treviño Flores, conforme a lo siguiente:')
            ->where('contract.closing', 'Leído el contrato, las partes lo firman por duplicado en Escobedo, Nuevo León, el ____ de ______________ de ______.')
            ->where('contract.employer', 'Aceros del Norte, S.A. de C.V.')
            ->where('contract.center', 'CEDIS Escobedo')
            ->where('contract.fractions', [
                ['number' => 'I', 'title' => 'Datos de las partes', 'missing' => null, 'body' => 'Trabajador: Gerardo Treviño Flores, de nacionalidad mexicana, de 69 años, hombre, soltero(a), CURP GODE561231HDFRRN00, RFC HEGG560427AB1, con domicilio en Río Bravo 214, Valle del Mezquital, Apodaca, N.L., 66632. Patrón: Aceros del Norte, S.A. de C.V., RFC ANO050311KJ2, con domicilio en Carretera a Colombia km 9.5, col. Industrial, C.P. 66050, Escobedo, Nuevo León.'],
                ['number' => 'II', 'title' => 'Duración', 'missing' => null, 'body' => 'Por tiempo indeterminado, a partir del 1 de diciembre de 2026, con un periodo de prueba de 30 días (art. 39-A).'],
                ['number' => 'III', 'title' => 'Servicios', 'missing' => null, 'body' => 'Técnico de mantenimiento: Mantenimiento preventivo y correctivo de montacargas y bandas transportadoras.'],
                ['number' => 'IV', 'title' => 'Lugar de trabajo', 'missing' => null, 'body' => 'CEDIS Escobedo, Carretera a Colombia km 9.5, col. Industrial, C.P. 66050, Escobedo, Nuevo León.'],
                ['number' => 'V', 'title' => 'Jornada', 'missing' => null, 'body' => 'Diurna de 48 horas a la semana, de lunes a sábado de 7:00 a 15:00.'],
                ['number' => 'VI', 'title' => 'Salario', 'missing' => null, 'body' => "\$20,000.00\u{A0}MXN mensuales."],
                ['number' => 'VII', 'title' => 'Día y lugar de pago', 'missing' => null, 'body' => 'Por quincena, los días 15 y último de cada mes, por transferencia a la cuenta que la persona designó.'],
                ['number' => 'VIII', 'title' => 'Capacitación', 'missing' => null, 'body' => 'La persona trabajadora recibirá la capacitación y el adiestramiento de los planes y programas de la empresa (art. 153-A).'],
                ['number' => 'IX', 'title' => 'Descansos, vacaciones y otras condiciones', 'missing' => null, 'body' => 'Un día de descanso con goce de salario íntegro por cada seis de trabajo (art. 69). Vacaciones conforme al art. 76, con una prima vacacional de al menos 25 % (art. 80). Aguinaldo de al menos 15 días de salario (art. 87). Vales de despensa del 10 % del salario.'],
                ['number' => 'X', 'title' => 'Beneficiarios', 'missing' => null, 'body' => 'Para el pago de los salarios y las prestaciones pendientes en caso de fallecimiento (art. 501): María Flores Garza (madre), 60 %; Luis Treviño Flores (hermano), 40 %.'],
            ])
            ->where('terms.payDay', 'Por quincena, los días 15 y último de cada mes')
            ->where('terms.contractType', 'indefinite')
            ->where('terms.salary', '20000.00')
            ->etc());
});

it('printing is blocked with the missing fraction named', function (): void {
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('contract.printable', false)
            ->where('contract.missing', ['number' => 'VII', 'text' => 'el día y el lugar de pago', 'byPerson' => false])
            ->where('contract.fractions.6', ['number' => 'VII', 'title' => 'Día y lugar de pago', 'missing' => 'el día y el lugar de pago', 'body' => null])
            ->where('contract.fractions.0.missing', null)
            ->etc());

    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms(['pay_place' => '']))->assertSessionHasNoErrors();

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.missing', ['number' => 'VII', 'text' => 'el lugar de pago', 'byPerson' => false])->etc());
});

it('fraction I is incomplete until marital status, nationality and address are captured', function (): void {
    $this->contract->update(['marital_status' => null, 'nationality' => null, 'address' => null]);
    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms());
    $missing = 'el estado civil, la nacionalidad y el domicilio de Gerardo Treviño Flores';

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.printable', false)
            ->where('contract.missing', ['number' => 'I', 'text' => $missing, 'byPerson' => true])
            ->where('contract.fractions.0.missing', $missing)->where('contract.fractions.0.body', null)->etc());

    $this->contract->update(['marital_status' => 'married', 'nationality' => 'Mexicana']);
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.missing.text', 'el domicilio de Gerardo Treviño Flores')->etc());

    $this->contract->update(['address' => 'Río Bravo 214, Apodaca, N.L.']);
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.printable', true)->where('contract.fractions.0.missing', null)->etc());
});

it('fraction I also waits for the CURP and the RFC, and fraction X for the beneficiaries', function (): void {
    $other = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $this->center->id, 'name' => 'Karla Ibarra Muñiz', 'hired_on' => '2026-12-01']);
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $other->id]);
    EmploymentContract::query()->create(['tenant_id' => $this->a->id, 'onboarding_file_id' => $file->id, 'marital_status' => 'single', 'nationality' => 'Mexicana', 'address' => 'Juárez 10']);
    $this->put(route('tenant.onboarding.contract.update', [$this->a, $file->id]), contractTerms());

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.missing', ['number' => 'I', 'text' => 'la CURP y el RFC de Karla Ibarra Muñiz', 'byPerson' => true])
            ->where('contract.fractions.9.missing', 'los beneficiarios de Karla Ibarra Muñiz')->etc());
});

it('probation over the legal limit is refused', function (array $terms, bool $passes): void {
    $response = $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms($terms));

    if ($passes) {
        $response->assertSessionHasNoErrors();
        expect($this->contract->refresh()->probation_days)->toBe($terms['probation_days']);
    } else {
        $response->assertSessionHasErrors('probation_days');
        expect($this->contract->refresh()->probation_days)->toBeNull()->and($this->contract->pay_day)->toBeNull();
    }
})->with([
    '30 days' => [['probation_days' => 30], true],
    '31 days' => [['probation_days' => 31], false],
    '180 days for management' => [['probation_days' => 180, 'management_or_specialist' => '1'], true],
    '181 days for management' => [['probation_days' => 181, 'management_or_specialist' => '1'], false],
    '31 days, not management' => [['probation_days' => 31, 'management_or_specialist' => '0'], false],
]);

it('the action itself refuses a probation the law does not allow', function (): void {
    expect(fn () => resolve(FillContract::class)->handle($this->file, new ContractTerms(probationDays: 45, managementOrSpecialist: false)))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

it('a fixed-term contract misses fraction II until its end date', function (): void {
    hiredWith(acceptedOffer($this->center->id, ['contractType' => 'fixed_term']));
    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms());

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.missing', ['number' => 'II', 'text' => 'la fecha de término', 'byPerson' => false])->etc());

    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms(['ends_on' => '2027-03-31']))->assertSessionHasNoErrors();

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.printable', true)
            ->where('contract.title', 'Contrato individual de trabajo por tiempo determinado')
            ->where('contract.fractions.1.body', 'Por tiempo determinado, del 1 de diciembre de 2026 al 31 de marzo de 2027, con un periodo de prueba de 30 días (art. 39-A).')->etc());
});

it('a hire by hand has RH write every fraction the offer would have given', function (): void {
    hiredWith(null);

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.missing', ['number' => 'II', 'text' => 'el tipo de contrato', 'byPerson' => false])
            ->where('contract.fractions.2.missing', 'los servicios')
            ->where('contract.fractions.3.missing', null)
            ->where('contract.fractions.4.missing', 'la jornada')
            ->where('contract.fractions.5.missing', 'el salario')->etc());

    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms([
        'contract_type' => 'indefinite', 'probation_days' => '0', 'services' => 'Atención en mostrador.', 'schedule' => 'Mixta de 42 horas a la semana.',
        'salary' => '450.50', 'salary_unit' => 'DAY',
    ]))->assertSessionHasNoErrors();

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.printable', true)
            ->where('contract.fractions.1.body', 'Por tiempo indeterminado, a partir del 1 de diciembre de 2026, sin periodo de prueba.')
            ->where('contract.fractions.2.body', 'Técnico de mantenimiento: Atención en mostrador.')
            ->where('contract.fractions.5.body', "\$450.50\u{A0}MXN diarios.")
            ->where('contract.fractions.8.body', 'Un día de descanso con goce de salario íntegro por cada seis de trabajo (art. 69). Vacaciones conforme al art. 76, con una prima vacacional de al menos 25 % (art. 80). Aguinaldo de al menos 15 días de salario (art. 87).')
            ->etc());
});

it('what RH writes wins over the offer, and blank leaves the offer', function (): void {
    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms(['schedule' => 'Nocturna de 42 horas a la semana.', 'services' => '']))->assertSessionHasNoErrors();

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.fractions.4.body', 'Nocturna de 42 horas a la semana.')
            ->where('contract.fractions.2.body', 'Técnico de mantenimiento: Mantenimiento preventivo y correctivo de montacargas y bandas transportadoras.')->etc());
});

it('refuses what is not a contract type, a salary unit, a date or an amount', function (): void {
    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms(['contract_type' => 'forever', 'salary_unit' => 'CENTURY', 'ends_on' => 'mañana', 'salary' => '-3']))
        ->assertSessionHasErrors(['contract_type', 'salary_unit', 'ends_on', 'salary']);
});

it('logs the change with ids only, never what the contract says', function (): void {
    Log::spy();

    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms());

    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context): bool => $event === 'onboarding.contract_filled' && $context === ['file_id' => $this->file->id])->once();
});

it('is for whoever reviews the documents: a viewer gets a 403', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))->assertForbidden();
    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms())->assertForbidden();
});

it('B cannot see nor fill the contract of A', function (): void {
    $b = Tenant::factory()->create(['slug' => 'bravo']);
    $this->actingAs(memberOf($b, TenantRole::Owner));
    workIn($b);

    $this->get(route('tenant.onboarding.contract.show', [$b, $this->file->id]))->assertNotFound();
    $this->put(route('tenant.onboarding.contract.update', [$b, $this->file->id]), contractTerms())->assertNotFound();
    workIn($this->a);
    expect($this->contract->refresh()->pay_day)->toBeNull();
});

it('the file page links to the contract for whoever reviews', function (): void {
    $this->get(route('tenant.onboarding.files.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contractUrl', route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))->etc());
});

/**
 * The person of the file on their phone: a key of theirs, and a session in their portal proved with it. Returns the phone.
 */
function signingPerson(object $test): SoftAuthenticator
{
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $phone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($test->person->id, $phone->create($keys->registrationOptions($test->person->id, 'Gerardo')));
    $test->key = WorkerCredential::factory()->create(['tenant_id' => $test->a->id, 'employee_id' => $test->person->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);
    enteredAs($test->person->id);
    resolve(WorkerSessionStore::class)->prove();

    return $phone;
}

/**
 * Begins the signature of the contract as the person's signing page does (the stroke, then a challenge that is the hash of
 * the manifest of the contract shown) and signs it with `$phone` as `$userHandle`; what the server answers. `$optionsRoute`
 * signs a challenge of another purpose instead, and `$signedSha256` another hash than the one of the contract shown.
 */
function acknowledge(object $test, SoftAuthenticator $phone, ?string $userHandle = null, bool $tamper = false, ?string $optionsRoute = null, ?string $signedSha256 = null): Illuminate\Testing\TestResponse
{
    $begun = PortalSigning::begin('acme', 'onboarding.contract', $test->file->id);

    if (! $begun->isOk()) {
        return $begun;
    }

    $options = $optionsRoute === null ? $begun->json('options') : $test->postJson(route($optionsRoute, 'acme'))->assertOk()->json();
    $challenge = $signedSha256 === null ? null : ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded(pack('H*', $signedSha256));

    return $test->postJson(PortalSigning::urls('acme', 'onboarding.contract', $test->file->id)['store'], [
        'pending' => $begun->json('pending'),
        'credential' => $phone->get($options, $userHandle ?? $test->person->id, challenge: $challenge, tamper: $tamper),
    ]);
}

it('acknowledgement needs a valid passkey signature for this contract', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    $phone = signingPerson($this);
    $sha256 = resolve(ContractSheet::class)->for($this->file)->sha256();

    $this->get(route('portal.onboarding.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.printable', true)
            ->where('contractSheet.sha256', $sha256)
            ->where('contractSheet.acknowledged', false)
            ->where('contractSheet.kind', 'Por tiempo indeterminado')
            ->where('contractSheet.contract.fractions.6.body', 'Por quincena, por transferencia.')
            ->where('contractSheet.signUrl', PortalSigning::urls('acme', 'onboarding.contract', $this->file->id)['show'])
            ->etc());

    // A signature that does not verify, one for another purpose, and one of another person's key: the same refusal.
    $other = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Karla Ibarra Muñiz']);
    acknowledge($this, $phone, tamper: true)->assertUnprocessable();
    acknowledge($this, $phone, optionsRoute: 'worker.proof.options')->assertUnprocessable();
    acknowledge($this, $phone, userHandle: $other->id)->assertUnprocessable();
    expect($this->contract->refresh()->acknowledged_at)->toBeNull()
        ->and(App\Modules\Signatures\Models\Signature::query()->count())->toBe(0);

    acknowledge($this, $phone)->assertOk()->assertJson(['redirect' => PortalSigning::urls('acme', 'onboarding.contract', $this->file->id)['show']]);

    $acta = App\Modules\Signatures\Models\Signature::query()->sole();
    expect($acta->key_credential_id)->toBe($this->key->credential_id)
        ->and($this->contract->refresh())
        ->acknowledged_signature_id->toBe($acta->id)
        ->acknowledged_credential_id->toBeNull()
        ->acknowledged_sha256->toBe($sha256)
        ->and($this->contract->acknowledged_at?->toIso8601String())->toBe('2026-11-27T18:00:00+00:00');
    $this->get(route('portal.onboarding.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.acknowledged', true)->etc());
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement', ['state' => 'signed', 'on' => '2026-11-27'])->etc());
});

it('a changed contract needs a new acknowledgement', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    $phone = signingPerson($this);
    $read = resolve(ContractSheet::class)->for($this->file)->sha256();
    // A second signature begun on the contract they read, to complete once RH changed it.
    $begun = PortalSigning::begin('acme', 'onboarding.contract', $this->file->id)->assertOk()->json();
    acknowledge($this, $phone)->assertOk();

    resolve(FillContract::class)->handle($this->file, new ContractTerms(schedule: 'Nocturna de 42 horas a la semana.', payDay: 'Por quincena', payPlace: 'por transferencia'));
    $changed = resolve(ContractSheet::class)->for($this->file)->sha256();

    expect($changed)->not->toBe($read);
    $this->get(route('portal.onboarding.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.acknowledged', false)->where('contractSheet.sha256', $changed)->etc());
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement', ['state' => 'outdated', 'on' => '2026-11-27'])->etc());

    // Signing what they read before is not signing this one: they read it again.
    PortalSigning::complete($this->person, 'acme', 'onboarding.contract', $this->file->id, $phone, $begun)->assertStatus(409)->assertJson(['reason' => 'changed']);
    expect($this->contract->refresh()->acknowledged_sha256)->toBe($read);

    $this->travel(2)->minutes();
    acknowledge($this, $phone)->assertOk();
    expect($this->contract->refresh()->acknowledged_sha256)->toBe($changed)
        ->and($this->contract->acknowledged_at?->toIso8601String())->toBe('2026-11-27T18:02:00+00:00');
});

it('a contract still missing a fraction cannot be acknowledged', function (): void {
    $phone = signingPerson($this);

    $this->get(route('portal.onboarding.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.printable', false)->where('contractSheet.sha256', null)->where('contractSheet.acknowledged', false)->etc());
    acknowledge($this, $phone)->assertNotFound();
    expect($this->contract->refresh()->acknowledged_at)->toBeNull();
});

it('the signature itself proves it is them: no recent proof is asked to acknowledge', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    $phone = signingPerson($this);
    $this->travel(20)->minutes();

    acknowledge($this, $phone)->assertOk();
    expect($this->contract->refresh()->acknowledged_at)->not->toBeNull();
});

it('the acknowledged contract completes a file whose required documents are accepted, and only then', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'INE']);
    $phone = signingPerson($this);
    resolve(FileProgress::class)->settle($this->file);

    expect($this->file->refresh()->status)->toBe(FileStatus::Collecting);

    acknowledge($this, $phone)->assertOk();

    expect($this->file->refresh()->status)->toBe(FileStatus::Complete);
    // «Mi ingreso» closed: the signature goes back to the person's start.
    $this->get(PortalSigning::urls('acme', 'onboarding.contract', $this->file->id)['show'])->assertInertia(fn (Assert $page) => $page->where('signed.returnUrl', route('worker.home', 'acme'))->etc());
});

it('the acknowledgement is logged with ids only, never the key, the signature nor the contract', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    $phone = signingPerson($this);
    Log::spy();

    acknowledge($this, $phone)->assertOk();

    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context): bool => $event === 'onboarding.contract_acknowledged' && $context === ['file_id' => $this->file->id, 'signature_id' => App\Modules\Signatures\Models\Signature::query()->sole()->id])->once();
});

it('takes services as long as a vacancy description can be (5000), and not one more', function (int $length, bool $passes): void {
    $response = $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms(['services' => str_repeat('a', $length)]));

    $passes ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('services');
})->with(['5000' => [5000, true], '5001' => [5001, false]]);

it('writes each fraction as the case says it', function (array $person, array $terms, int $fraction, ?string $body, ?string $missing): void {
    $this->person->update($person);
    $this->contract->update($terms);

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where("contract.fractions.{$fraction}.body", $body)->where("contract.fractions.{$fraction}.missing", $missing)->etc());
})->with([
    'only the day of payment missing' => [[], ['pay_place' => 'en efectivo'], 6, null, 'el día de pago'],
    'one day of probation' => [[], ['probation_days' => 1], 1, 'Por tiempo indeterminado, a partir del 1 de diciembre de 2026, con un periodo de prueba de 1 día (art. 39-A).', null],
    'a specific work until its end' => [[], ['contract_type' => 'specific_work', 'ends_on' => '2027-02-28'], 1, 'Por obra determinada, del 1 de diciembre de 2026 al 28 de febrero de 2027, con un periodo de prueba de 30 días (art. 39-A).', null],
    'an address with its own period' => [[], ['address' => 'Río Bravo 214, Apodaca, N.L.', 'pay_day' => 'Por quincena', 'pay_place' => 'por transferencia.'], 6, 'Por quincena, por transferencia.', null],
]);

it('takes the sex and the age from the CURP of a woman and of a non-binary person', function (string $curp, string $says): void {
    resolve(IdentityDocuments::class)->record($this->person->id, new IdentityDocumentsData($curp, null, null));

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.fractions.0.body', fn (string $body): bool => str_contains($body, $says))->etc());
})->with([
    'a woman born in 2001' => ['GOME011201MDFRRNA1', 'de 25 años, mujer, soltero(a)'],
    'a non-binary person born in 1990' => ['GOXE900515XDFRRN03', 'de 36 años, persona no binaria, soltero(a)'],
]);

it('writes the duration without a date when neither the offer nor the person says the first day', function (): void {
    hiredWith(null);
    $this->person->update(['hired_on' => null]);
    $this->contract->update(['contract_type' => 'indefinite', 'probation_days' => 30]);

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.fractions.1.body', 'Por tiempo indeterminado, con un periodo de prueba de 30 días (art. 39-A).')->etc());
});

it('names every type of contract in fraction II', function (string $type, string $says): void {
    $this->contract->update(['contract_type' => $type]);

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.fractions.1.body', "{$says}, a partir del 1 de diciembre de 2026, con un periodo de prueba de 30 días (art. 39-A).")->etc());
})->with([['indefinite', 'Por tiempo indeterminado'], ['seasonal', 'Por temporada'], ['initial_training', 'Sujeto a capacitación inicial']]);

it('names the salary unit as the offer says it', function (string $unit, string $says): void {
    hiredWith(acceptedOffer($this->center->id, ['salaryUnit' => $unit]));

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.fractions.5.body', "\$20,000.00\u{A0}MXN {$says}.")->etc());
})->with([['HOUR', 'por hora'], ['DAY', 'diarios'], ['WEEK', 'semanales'], ['MONTH', 'mensuales'], ['YEAR', 'anuales']]);

it('misses the work center in fractions I and IV for a person without one', function (): void {
    hiredWith(null);
    $this->person->update(['work_center_id' => null]);

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contract.fractions.0.missing', 'el centro de trabajo')
            ->where('contract.fractions.3.missing', 'el centro de trabajo')
            ->where('contract.closing', 'Leído el contrato, las partes lo firman por duplicado en el ____ de ______________ de ______.')->etc());
});

/** A file whose documents are accepted and whose contract the person acknowledged: complete. Returns the phone. */
function completedFile(object $test): SoftAuthenticator
{
    $terms = contractTerms();
    resolve(FillContract::class)->handle($test->file, new ContractTerms(payDay: $terms['pay_day'], payPlace: $terms['pay_place']));
    OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $test->a->id, 'onboarding_file_id' => $test->file->id, 'name' => 'INE']);
    $phone = signingPerson($test);
    acknowledge($test, $phone)->assertOk();
    expect($test->file->refresh()->status)->toBe(FileStatus::Complete);

    return $phone;
}

it('keeps the text the person acknowledged, encrypted', function (): void {
    completedFile($this);
    $text = resolve(ContractSheet::class)->for($this->file)->text();

    expect($this->contract->refresh()->acknowledged_text)->toBe($text)
        ->and((string) Illuminate\Support\Facades\DB::table('employment_contracts')->where('id', $this->contract->id)->value('acknowledged_text'))->not->toContain('Gerardo');
});

it('reopens «Mi ingreso» when RH changes the terms of a completed file, for a new acknowledgement', function (): void {
    completedFile($this);
    $this->get(route('portal.onboarding.show', 'acme'))->assertNotFound();

    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms(['schedule' => 'Nocturna de 42 horas a la semana.']))->assertSessionHasNoErrors();

    expect($this->file->refresh()->status)->toBe(FileStatus::Collecting)->and($this->file->completed_at)->toBeNull();
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement.state', 'outdated')->etc());
    resolve(WorkerSessionStore::class)->prove();
    $this->get(route('portal.onboarding.show', 'acme'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.acknowledged', false)
            ->where('contractSheet.contract.fractions.4.body', 'Nocturna de 42 horas a la semana.')->etc());
});

it('leaves the acknowledgement standing when RH saves the same terms again', function (): void {
    completedFile($this);

    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms())->assertSessionHasNoErrors();

    expect($this->file->refresh()->status)->toBe(FileStatus::Complete);
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement.state', 'signed')->etc());
});

it('does not outdate the acknowledgement when the center address or the job title change elsewhere', function (): void {
    completedFile($this);

    $this->center->update(['street' => 'Avenida Sendero']);
    $this->person->update(['job_title' => 'Jefe de mantenimiento']);

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement.state', 'signed')->etc());
    expect($this->file->refresh()->status)->toBe(FileStatus::Complete);
});

it('does not reopen a completed file when the person already has another one open, and RH sees the acknowledgement pending', function (): void {
    completedFile($this);
    $other = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);

    $this->put(route('tenant.onboarding.contract.update', [$this->a, $this->file->id]), contractTerms(['schedule' => 'Nocturna de 42 horas a la semana.']))->assertSessionHasNoErrors();

    expect($this->file->refresh()->status)->toBe(FileStatus::Complete)
        ->and($other->refresh()->status)->toBe(FileStatus::Collecting);
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('acknowledgement.state', 'outdated')->etc());
});

it('has the key sign the exact text shown: a signature over another hash is refused', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    $phone = signingPerson($this);
    $shown = resolve(ContractSheet::class)->for($this->file)->sha256();

    acknowledge($this, $phone, signedSha256: str_repeat('b', 64))->assertUnprocessable();
    expect($this->contract->refresh()->acknowledged_at)->toBeNull();

    $this->postJson(PortalSigning::urls('acme', 'onboarding.contract', 'no-es-un-expediente')['options'], ['stroke' => PortalSigning::STROKE])->assertNotFound();

    acknowledge($this, $phone)->assertOk();
    expect($this->contract->refresh()->acknowledged_sha256)->toBe($shown);
});

it('points a person without a key to create one, since the acknowledgement needs it', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    enteredAs($this->person->id);
    resolve(WorkerSessionStore::class)->prove();

    $this->get(route('portal.onboarding.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.hasKey', false)->where('contractSheet.keyUrl', route('worker.key.show', 'acme'))->etc());

    signingPerson($this);
    $this->get(route('portal.onboarding.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.hasKey', true)->etc());
});

it('points a person who only has the phone of the app to create a key: the portal cannot sign with the phone', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    enteredAs($this->person->id);
    resolve(WorkerSessionStore::class)->prove();

    $this->get(route('portal.onboarding.show', 'acme'))
        ->assertInertia(fn (Assert $page) => $page->where('contractSheet.hasKey', false)->where('contractSheet.keyUrl', route('worker.key.show', 'acme'))->etc());
});

it('asks the person for the acknowledgement in their portal, by email in usted with their company', function (): void {
    Illuminate\Support\Facades\Notification::fake();
    $this->person->update(['email' => 'gerardo@example.com']);
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    Log::spy();

    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('requestUrl', route('tenant.onboarding.contract.request', [$this->a, $this->file->id]))->etc());
    $this->post(route('tenant.onboarding.contract.request', [$this->a, $this->file->id]))->assertSessionHasNoErrors()
        ->assertRedirect(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]));

    Illuminate\Support\Facades\Notification::assertSentOnDemand(ContractAcknowledgementRequested::class, function (ContractAcknowledgementRequested $mail, array $channels, Illuminate\Notifications\AnonymousNotifiable $notifiable): bool {
        $html = (string) $mail->toMail($notifiable)->render();

        return $notifiable->routes['mail'] === 'gerardo@example.com'
            && str_contains($html, 'Hola, Gerardo Treviño Flores')
            && str_contains($html, 'Aceros del Norte le pide que lea su contrato')
            && str_contains($html, 'no sustituye su firma en papel')
            && str_contains($html, route('portal.onboarding.show', 'acme'));
    });
    Log::shouldHaveReceived('info')->withArgs(fn (string $event, array $context): bool => $event === 'onboarding.acknowledgement_requested' && $context === ['file_id' => $this->file->id])->once();
});

it('sends the request with the tries of an email job, and nothing to someone without an email', function (): void {
    $job = new SendContractAcknowledgementRequest($this->a->id, $this->file->id);
    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300]);

    Illuminate\Support\Facades\Notification::fake();
    $this->person->update(['email' => null]);
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    $this->post(route('tenant.onboarding.contract.request', [$this->a, $this->file->id]))->assertSessionHasNoErrors();

    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('asks for nothing when there is nothing to acknowledge', function (Closure $state): void {
    Illuminate\Support\Facades\Notification::fake();
    $state($this);

    $this->post(route('tenant.onboarding.contract.request', [$this->a, $this->file->id]))->assertSessionHasErrors('acknowledgement');
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))->assertInertia(fn (Assert $page) => $page->where('requestUrl', null)->etc());
    Illuminate\Support\Facades\Notification::assertNothingSent();
})->with([
    'a fraction missing' => [fn () => null],
    'already acknowledged' => [function (object $test): void {
        resolve(FillContract::class)->handle($test->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
        acknowledge($test, signingPerson($test))->assertOk();
    }],
]);

it('lets only whoever reviews the documents ask, and only in their company', function (): void {
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    Illuminate\Support\Facades\Notification::fake();

    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    $this->post(route('tenant.onboarding.contract.request', [$this->a, $this->file->id]))->assertForbidden();

    $b = Tenant::factory()->create(['slug' => 'bravo']);
    $this->actingAs(memberOf($b, TenantRole::Owner));
    workIn($b);
    $this->post(route('tenant.onboarding.contract.request', [$b, $this->file->id]))->assertNotFound();

    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('opening the contract leaves it in the audit trail, as opening a document of the file does: it shows CURP, RFC and address', function (): void {
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))->assertOk();

    expect(App\Models\AuditEntry::query()->where('event', 'onboarding.contract_viewed')->sole()->only(['subject_id', 'metadata']))
        ->toBe(['subject_id' => $this->file->id, 'metadata' => []]);
});
