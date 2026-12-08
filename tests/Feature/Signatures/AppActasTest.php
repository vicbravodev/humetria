<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Http\Controllers\AppActasController;
use App\Modules\Signatures\Http\Requests\AppActasRequest;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppActasController::class, AppActasRequest::class);

/* «Mis firmas» in the app (contract docs/api/firmas.md §2): the person's own actas, newest first, and each one's printed sheet. */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    $phone = new SoftDeviceKey;
    $key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $phone->publicKey()]);
    $this->token = AppSessions::open($key)['token'];
});

function actasApi(string $path = ''): TestResponse
{
    return test()->getJson('/api/worker/v1/companies/acme/signatures'.$path, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

/** @param  array<string, mixed>  $attributes */
function anasActa(array $attributes = []): Signature
{
    return Signature::factory()->create(['tenant_id' => test()->tenant->id, 'signer_employee_id' => test()->ana->id, ...$attributes]);
}

it('lists the person\'s actas newest first, with their folio and how they were signed, never their text nor stroke', function (): void {
    $agreement = anasActa(['kind' => 'attendance.agreement', 'title' => 'Acuerdo de registro de jornada', 'method' => SignatureMethod::AppKey, 'key_rp_id' => null, 'key_origin' => null, 'signed_at' => CarbonImmutable::parse('2026-12-07 15:01:00', 'UTC')]);
    $policy = anasActa(['stroke' => null, 'signed_at' => CarbonImmutable::parse('2026-11-20 16:00:00', 'UTC')]);

    $listed = actasApi()->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect($listed->json())->toBe([
        'actas' => [
            ['id' => $agreement->id, 'kind' => 'attendance.agreement', 'kindLabel' => 'Acuerdo de registro de jornada', 'title' => 'Acuerdo de registro de jornada',
                'folio' => SignatureFolio::of($agreement), 'signedAt' => '2026-12-07T15:01:00Z', 'method' => 'app_key', 'traced' => true, 'verificationCode' => $agreement->verification_code],
            ['id' => $policy->id, 'kind' => 'disclosure.policy', 'kindLabel' => 'Acuse de política', 'title' => 'Política de prevención de riesgos psicosociales',
                'folio' => SignatureFolio::of($policy), 'signedAt' => '2026-11-20T16:00:00Z', 'method' => 'worker_key', 'traced' => false, 'verificationCode' => $policy->verification_code],
        ],
        'nextPage' => null,
    ]);
});

it('lists no acta of anybody else, of an account, nor of another company', function (): void {
    anasActa();
    Signature::factory()->create(['tenant_id' => $this->tenant->id]);
    Signature::factory()->account()->create(['tenant_id' => $this->tenant->id]);
    Signature::factory()->create(['signer_employee_id' => $this->ana->id]);

    expect(actasApi()->assertOk()->json('actas'))->toHaveCount(1);
});

it('gives 20 actas a page and says which page follows', function (int $count, ?int $next): void {
    foreach (range(1, $count) as $minute) {
        anasActa(['signed_at' => CarbonImmutable::parse('2026-12-01 12:00:00', 'UTC')->addMinutes($minute)]);
    }

    $first = actasApi()->assertOk();
    expect($first->json('actas'))->toHaveCount(min($count, 20))->and($first->json('nextPage'))->toBe($next)
        ->and($first->json('actas.0.signedAt'))->toBe(CarbonImmutable::parse('2026-12-01 12:00:00', 'UTC')->addMinutes($count)->toIso8601ZuluString());

    if ($next !== null) {
        expect(actasApi('?page=2')->assertOk()->json())->toMatchArray(['nextPage' => null])
            ->and(actasApi('?page=2')->json('actas'))->toHaveCount($count - 20);
    }
})->with([
    'exactly a page' => [20, null],
    'one more' => [21, 2],
]);

it('reads in one query a page of actas', function (): void {
    foreach (range(1, 3) as $minute) {
        anasActa(['signed_at' => now()->subMinutes($minute)]);
    }
    DB::enableQueryLog();

    actasApi()->assertOk();

    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'signatures'))->count())->toBe(1);
});

it('refuses a page that is not one', function (string $page): void {
    actasApi('?page='.$page)->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
})->with(['zero' => ['0'], 'a word' => ['dos'], 'too far' => ['1001']]);

it('prints the person\'s acta as the portal does, audited, behind a recent proof', function (): void {
    $acta = anasActa(['kind' => 'attendance.agreement', 'title' => 'Acuerdo de registro de jornada']);

    $printed = actasApi("/{$acta->id}/print")->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $printed->assertSee('Acta de firma')->assertSee(SignatureFolio::of($acta))->assertSee('Acuerdo de registro de jornada')->assertSee($acta->verification_code);
    expect(AuditEntry::query()->where('event', 'signatures.printed')->sole()->subject_id)->toBe($acta->id);

    $this->travel(6)->minutes();
    actasApi("/{$acta->id}/print")->assertForbidden()->assertJsonPath('code', 'proof_required');
});

it('prints no acta of anybody else, nor one that is not', function (): void {
    $bruno = Signature::factory()->create(['tenant_id' => $this->tenant->id]);

    actasApi("/{$bruno->id}/print")->assertNotFound();
    actasApi('/0f6e6c2a-6d0b-4a8c-9a49-3d2d6f0d2c11/print')->assertNotFound();
    actasApi('/no-es-uuid/print')->assertNotFound();
});

it('asks for the app\'s session', function (): void {
    $this->token = 'otro';

    actasApi()->assertUnauthorized();
});
