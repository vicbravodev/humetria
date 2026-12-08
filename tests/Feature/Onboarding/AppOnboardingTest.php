<?php

declare(strict_types=1);

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Http\Controllers\AppOnboardingController;
use App\Modules\Onboarding\Http\Requests\AppDataRequest;
use App\Modules\Onboarding\Http\Requests\AppDocumentRequest;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingDocumentFactory;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppOnboardingController::class, AppDataRequest::class, AppDocumentRequest::class);

// «Mi ingreso» in the app (contract docs/api/jornada.md §5): the person just hired hands in their documents and their data from
// the app, behind a recent proof, while their file is not complete.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 18:00:00', 'UTC'));
    Notification::fake();
    Storage::fake(config()->string('filesystems.onboarding_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    workIn($this->a);
    $this->person = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Gerardo Treviño Flores', 'hired_on' => '2026-12-01', 'gender' => null, 'work_center_id' => null]);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id]);
    $this->pending = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'Cuenta para nómina', 'position' => 0]);
    $this->accepted = OnboardingDocumentFactory::new()->accepted()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'name' => 'CURP', 'position' => 1]);
    $key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->a->id, 'employee_id' => $this->person->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
    $this->token = AppSessions::open($key)['token'];
});

/** @return array<string, string> */
function appOnboardingHeaders(): array
{
    return ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token];
}

/** @param  array<string, mixed>  $body */
function appOnboarding(string $method, string $path = '', array $body = []): TestResponse
{
    return test()->json($method, '/api/worker/v1/companies/acme/onboarding'.$path, $body, appOnboardingHeaders());
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function appOnboardingData(array $overrides = []): array
{
    return [
        'curp' => 'GODE561231HDFRRN00', 'rfc' => 'HEGG560427AB1', 'nss' => '12345678903', 'gender_confirmed' => 'yes',
        'marital_status' => 'single', 'nationality' => 'Mexicana', 'address' => 'Río Bravo 214, Apodaca, N.L.',
        'beneficiaries' => [['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 100]],
        ...$overrides,
    ];
}

it('reads the person\'s file in progress: their documents, their data and whether the contract may be acknowledged', function (): void {
    $file = appOnboarding('GET')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect($file->json('progress'))->toBe(['ready' => 1, 'total' => 2])
        ->and($file->json('documents.0'))->toMatchArray(['id' => $this->pending->id, 'name' => 'Cuenta para nómina', 'status' => 'pending'])
        ->and($file->json('identity'))->toBe(['curp' => null, 'rfc' => null, 'nss' => null])
        ->and($file->json('contractSheet'))->toMatchArray(['printable' => false, 'acknowledged' => false, 'sign' => null])
        ->and($file->json())->not->toHaveKeys(['slug', 'company']);
});

it('takes a document of the person\'s own file, and never one already accepted', function (): void {
    $this->post('/api/worker/v1/companies/acme/onboarding/documents/'.$this->pending->id, ['file' => UploadedFile::fake()->image('cuenta.jpg', 40, 40)], appOnboardingHeaders())
        ->assertCreated()->assertExactJson(['document' => ['id' => $this->pending->id, 'status' => 'uploaded']]);

    $this->post('/api/worker/v1/companies/acme/onboarding/documents/'.$this->accepted->id, ['file' => UploadedFile::fake()->image('curp.jpg', 40, 40)], appOnboardingHeaders())
        ->assertUnprocessable()->assertExactJson(['code' => 'onboarding_refused', 'fields' => ['file' => 'Este documento ya fue aceptado.']]);

    expect($this->pending->refresh()->status)->toBe(DocumentStatus::Uploaded)->and($this->accepted->refresh()->status)->toBe(DocumentStatus::Accepted);
});

it('does not find a document of somebody else\'s file', function (): void {
    $other = Employee::factory()->create(['tenant_id' => $this->a->id]);
    $theirs = OnboardingDocumentFactory::new()->createOne(['tenant_id' => $this->a->id, 'onboarding_file_id' => OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $other->id])->id]);

    $this->post('/api/worker/v1/companies/acme/onboarding/documents/'.$theirs->id, ['file' => UploadedFile::fake()->image('x.jpg', 40, 40)], appOnboardingHeaders())->assertNotFound();
});

it('saves the person\'s data for their contract', function (): void {
    appOnboarding('PUT', '/data', appOnboardingData())->assertOk()->assertExactJson(['saved' => true]);

    expect(EmploymentContract::query()->sole()->nationality)->toBe('Mexicana')
        ->and(appOnboarding('GET')->json('identity.curp'))->toBe('GODE561231HDFRRN00');
});

it('says on its field what the module refuses, in the portal\'s words', function (): void {
    $other = Employee::factory()->create(['tenant_id' => $this->a->id]);
    resolve(IdentityDocuments::class)->record($other->id, new IdentityDocumentsData('GODE561231HDFRRN00', null, null));

    appOnboarding('PUT', '/data', appOnboardingData())->assertUnprocessable()
        ->assertExactJson(['code' => 'onboarding_refused', 'fields' => ['curp' => 'Esta CURP ya está registrada en tu empresa']]);

    expect(EmploymentContract::query()->exists())->toBeFalse();
});

it('refuses beneficiaries that do not add up to 100', function (): void {
    appOnboarding('PUT', '/data', appOnboardingData(['beneficiaries' => [['name' => 'María', 'relationship' => 'Madre', 'percent' => 60]]]))
        ->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
});

it('asks for a recent proof', function (): void {
    $this->travel(6)->minutes();

    appOnboarding('GET')->assertForbidden()->assertExactJson(['code' => 'proof_required']);
    appOnboarding('PUT', '/data', appOnboardingData())->assertForbidden();
    expect(EmploymentContract::query()->exists())->toBeFalse();
});

it('is not there once the file is complete', function (): void {
    $this->file->update(['status' => 'complete', 'completed_at' => now()]);

    appOnboarding('GET')->assertNotFound();
});
