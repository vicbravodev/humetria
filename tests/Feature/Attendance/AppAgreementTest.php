<?php

declare(strict_types=1);

use App\Modules\Attendance\Http\Controllers\AppAgreementController;
use App\Modules\Attendance\Http\Requests\AppAgreementRequest;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Testing\TestResponse;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\SoftDeviceKey;

mutates(AppAgreementController::class, AppAgreementRequest::class);

/* The person signs the agreement from the app with the phone's key, before their first mark (contract docs/api/marcar.md §3). */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    Tenant::factory()->create(['slug' => 'otra']);
    workIn($this->tenant);
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López']);
    $this->phone = new SoftDeviceKey;
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $this->phone->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
    $this->version = resolve(CurrentAgreement::class)->get()->version;
});

/** @param  array<string, mixed>  $body */
function appAgreementApi(string $path, array $body, string $slug = 'acme'): TestResponse
{
    return test()->postJson("/api/worker/v1/companies/{$slug}/{$path}", $body, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

/** The app reads `$version`, its phone signs `sign:` and the hash, and sends it. */
function appAccepts(?int $version = null, ?SoftDeviceKey $phone = null): TestResponse
{
    $begun = appAgreementApi('agreement/challenge', ['version' => $version ?? test()->version])->assertOk();

    return appAgreementApi('agreement', [
        'pending' => $begun->json('pending'),
        'signature' => ($phone ?? test()->phone)->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge'))),
    ]);
}

it('gives the hash of the acta to sign, for the signatures\' minute', function (): void {
    $begun = appAgreementApi('agreement/challenge', ['version' => $this->version])->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect(array_keys($begun->json()))->toBe(['pending', 'challenge', 'challengeExpiresAt'])
        ->and(strlen(Base64UrlSafe::decodeNoPadding($begun->json('challenge'))))->toBe(32)
        ->and($begun->json('challengeExpiresAt'))->toBe('2026-11-09T15:01:00Z');
});

it('accepts the agreement with an acta signed by the phone of the session, and the person may mark', function (): void {
    $accepted = appAccepts()->assertCreated();

    $acta = Signature::query()->sole();
    $accepted->assertExactJson(['accepted' => true, 'acta' => ['id' => $acta->id, 'folio' => SignatureFolio::of($acta)]]);
    expect(SignatureFolio::of($acta))->toStartWith('ACT-2026-')
        ->and(resolve(AgreementStatus::class)->accepted($this->ana->id))->toBeTrue()
        ->and($acta->method)->toBe(SignatureMethod::AppKey)
        ->and($acta->key_credential_id)->toBe($this->key->id)
        ->and($acta->stroke)->toBeNull()
        ->and(AgreementAcceptance::query()->sole()->signature_id)->toBe($acta->id);
});

it('keeps the person\'s stroke in the acta when they drew one', function (): void {
    $stroke = ['w' => 1000, 'h' => 400, 'strokes' => [[[10, 20], [300, 200], [600, 120]]]];
    $begun = appAgreementApi('agreement/challenge', ['version' => $this->version, 'stroke' => $stroke])->assertOk();

    appAgreementApi('agreement', ['pending' => $begun->json('pending'), 'signature' => $this->phone->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge')))])->assertCreated();

    expect(Signature::query()->sole()->stroke)->not->toBeNull();
});

it('says there is no acta of its own when another signature accepted it first', function (): void {
    $first = appAgreementApi('agreement/challenge', ['version' => $this->version])->assertOk();
    $second = appAgreementApi('agreement/challenge', ['version' => $this->version])->assertOk();
    $sign = fn (TestResponse $begun): TestResponse => appAgreementApi('agreement', ['pending' => $begun->json('pending'), 'signature' => $this->phone->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge')))]);

    $sign($first)->assertCreated()->assertJsonPath('acta.id', Signature::query()->sole()->id);
    $sign($second)->assertCreated()->assertExactJson(['accepted' => true, 'acta' => null]);

    expect(Signature::query()->count())->toBe(1);
});

it('refuses a stroke it cannot read', function (): void {
    appAgreementApi('agreement/challenge', ['version' => $this->version, 'stroke' => ['w' => 10, 'h' => 10, 'strokes' => []]])
        ->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
});

it('answers that it is already accepted, beginning nothing', function (): void {
    appAccepts()->assertCreated();

    appAgreementApi('agreement/challenge', ['version' => $this->version])->assertOk()->assertExactJson(['accepted' => true]);
});

it('gives the current text to read first for a version that is not the current one', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 24]);
    $current = resolve(CurrentAgreement::class)->get();

    appAgreementApi('agreement/challenge', ['version' => $this->version])->assertConflict()->assertExactJson([
        'code' => 'agreement_outdated',
        'agreement' => ['version' => $current->version, 'body' => AgreementSignableSource::text($current->body)],
    ]);
});

it('keeps no acta when the text changed between reading and signing', function (): void {
    $begun = appAgreementApi('agreement/challenge', ['version' => $this->version])->assertOk();
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 24]);

    appAgreementApi('agreement', ['pending' => $begun->json('pending'), 'signature' => $this->phone->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge')))])
        ->assertConflict()->assertJsonPath('code', 'agreement_outdated');

    expect(Signature::query()->count())->toBe(0)->and(resolve(AgreementStatus::class)->accepted($this->ana->id))->toBeFalse();
});

it('keeps nothing for a signature the phone did not make', function (): void {
    appAccepts(phone: new SoftDeviceKey)->assertUnprocessable()->assertExactJson(['code' => 'signature_invalid']);

    expect(Signature::query()->count())->toBe(0);
});

it('does not complete a signature someone else began', function (): void {
    $begun = appAgreementApi('agreement/challenge', ['version' => $this->version])->assertOk();
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $brunoPhone = new SoftDeviceKey;
    $this->token = AppSessions::open(WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bruno->id, 'public_key' => $brunoPhone->publicKey()]))['token'];

    appAgreementApi('agreement', ['pending' => $begun->json('pending'), 'signature' => $brunoPhone->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge')))])
        ->assertUnprocessable()->assertExactJson(['code' => 'signature_invalid']);

    expect(Signature::query()->count())->toBe(0);
});

it('rejects a body that is not one', function (string $path, array $body): void {
    appAgreementApi($path, $body)->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
})->with([
    'no version' => ['agreement/challenge', []],
    'a version that is not one' => ['agreement/challenge', ['version' => 0]],
    'a pending that is not one' => ['agreement', ['pending' => 'nothing', 'signature' => 'AA']],
    'no signature' => ['agreement', ['pending' => '0b8f1f6e-7c1a-4f0e-9a52-3d0c9b1a2e11']],
]);

it('takes no session without a token, and does not exist in another company', function (): void {
    appAgreementApi('agreement/challenge', ['version' => $this->version], 'otra')->assertNotFound();

    $this->token = 'nothing';

    appAgreementApi('agreement/challenge', ['version' => $this->version])->assertUnauthorized()->assertExactJson(['code' => 'session_expired']);
});
