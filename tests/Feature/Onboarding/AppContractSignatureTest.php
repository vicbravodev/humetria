<?php

declare(strict_types=1);

use App\Modules\Onboarding\Actions\FillContract;
use App\Modules\Onboarding\Data\ContractTerms;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Data\HiredOfferData;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Http\Controllers\AppSignController;
use App\Modules\Signatures\Http\Requests\AppSignRequest;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Testing\TestResponse;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\SoftDeviceKey;

mutates(AppSignController::class, AppSignRequest::class);

/*
 * The acknowledgement of the contract from the app (contract docs/api/jornada.md §5.3): the person reads it, draws their signature
 * or says «No puedo trazar», and the phone of the session signs the acta's hash. The paper contract is still the one that binds.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 18:00:00', 'UTC'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte', 'legal_name' => 'Aceros del Norte, S.A. de C.V.', 'rfc' => 'ANO050311KJ2']);
    workIn($this->a);
    $center = WorkCenter::factory()->for($this->a)->create(['name' => 'CEDIS Escobedo']);
    $this->person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'name' => 'Gerardo Treviño Flores', 'hired_on' => '2026-12-01']);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    resolve(IdentityDocuments::class)->record($this->person->id, new IdentityDocumentsData('GODE561231HDFRRN00', 'HEGG560427AB1', '12345678903'));
    EmploymentContract::query()->create(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'marital_status' => 'single', 'nationality' => 'Mexicana',
        'address' => 'Río Bravo 214, Apodaca, N.L.', 'beneficiaries' => [['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 100]]]);
    app()->instance(HiredOffers::class, new readonly class(new HiredOfferData(jobTitle: 'Técnico de mantenimiento', workCenterId: $center->id, salaryCents: 2_000_000, salaryUnit: 'MONTH', startOn: CarbonImmutable::parse('2026-12-01'), contractType: 'indefinite', probationDays: 30, conditions: null, managementOrSpecialist: false, schedule: 'Diurna de 48 horas a la semana.', description: 'Mantenimiento de montacargas.', workMode: 'onsite')) implements HiredOffers
    {
        public function __construct(private HiredOfferData $offer) {}

        public function forEmployee(string $employeeId): HiredOfferData
        {
            return $this->offer;
        }
    });
    resolve(FillContract::class)->handle($this->file, new ContractTerms(payDay: 'Por quincena', payPlace: 'por transferencia'));
    $this->phone = new SoftDeviceKey;
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id, 'public_key' => $this->phone->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

/** @return array<string, string> */
function appSignHeaders(): array
{
    return ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token];
}

/** @param  array<string, mixed>  $body */
function appSignPost(string $path, array $body): TestResponse
{
    return test()->postJson('/api/worker/v1/companies/acme/sign'.$path, $body, appSignHeaders());
}

/**
 * Begins the acknowledgement with `$stroke` and signs its hash with `$phone`.
 *
 * @param  array<string, mixed>|null  $stroke
 */
function appSignsContract(?array $stroke = null, ?SoftDeviceKey $phone = null): TestResponse
{
    $begun = appSignPost('/challenge', ['kind' => 'onboarding.contract', 'reference' => test()->file->id, 'stroke' => $stroke])->assertOk();

    return appSignPost('', ['pending' => $begun->json('pending'), 'signature' => ($phone ?? test()->phone)->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge')))]);
}

it('reads the contract to sign, signed with a stroke', function (): void {
    $read = $this->getJson('/api/worker/v1/companies/acme/sign?kind=onboarding.contract&reference='.$this->file->id, appSignHeaders())->assertOk();

    expect($read->json('document.title'))->toBe('Contrato individual de trabajo por tiempo indeterminado')
        ->and($read->json('document.withStroke'))->toBeTrue()
        ->and($read->json('document.text'))->toContain('Gerardo Treviño Flores')
        ->and($read->json('signed'))->toBeNull()
        ->and(appSignPost('/challenge', ['kind' => 'onboarding.contract', 'reference' => $this->file->id])->json('pending'))->toBeString();
});

it('acknowledges the contract with an acta of the phone, with the stroke drawn, and says so after', function (): void {
    $signed = appSignsContract(['w' => 1000, 'h' => 400, 'strokes' => [[[10, 20], [300, 200]]]])->assertCreated();

    $acta = Signature::query()->sole();
    expect($signed->json())->toBe(['acta' => $acta->id, 'folio' => SignatureFolio::of($acta)])
        ->and($acta->method)->toBe(SignatureMethod::AppKey)
        ->and($acta->key_credential_id)->toBe($this->key->id)
        ->and($acta->stroke)->not->toBeNull()
        ->and(EmploymentContract::query()->sole()->acknowledged_signature_id)->toBe($acta->id);

    $this->getJson('/api/worker/v1/companies/acme/sign?kind=onboarding.contract&reference='.$this->file->id, appSignHeaders())
        ->assertOk()->assertJsonPath('document', null)->assertJsonPath('signed.acta', $acta->id)->assertJsonPath('signed.folio', SignatureFolio::of($acta));
});

it('acknowledges it without a stroke when the person cannot draw', function (): void {
    appSignsContract()->assertCreated();

    expect(Signature::query()->sole()->stroke)->toBeNull();
});

it('keeps nothing for a signature the phone did not make', function (): void {
    appSignsContract(phone: new SoftDeviceKey)->assertUnprocessable()->assertExactJson(['code' => 'signature_invalid']);

    expect(Signature::query()->count())->toBe(0);
});

it('signs only the kinds of the app, and nothing that is not asked of the person', function (): void {
    $this->getJson('/api/worker/v1/companies/acme/sign?kind=attendance.week&reference=2026-11-02', appSignHeaders())->assertNotFound();
    appSignPost('/challenge', ['kind' => 'attendance.agreement', 'reference' => '1'])->assertNotFound();
    appSignPost('/challenge', ['kind' => 'onboarding.contract', 'reference' => '0f6e6c2a-6d0b-4a8c-9a49-3d2d6f0d2c11'])->assertNotFound();
});

it('rejects a body that is not one', function (array $body): void {
    appSignPost('/challenge', $body)->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
})->with([
    'no kind' => [['reference' => 'abc']],
    'a kind that is not one' => [['kind' => 'Contrato', 'reference' => 'abc']],
    'a stroke it cannot read' => [['kind' => 'onboarding.contract', 'reference' => 'abc', 'stroke' => ['w' => 1]]],
]);
