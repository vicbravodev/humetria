<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\EnterWithAppPhone;
use App\Modules\WorkerAccess\Actions\RemoveAppPhone;
use App\Modules\WorkerAccess\Http\Controllers\Api\DeviceController;
use App\Modules\WorkerAccess\Http\Controllers\Api\SessionController;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppProof;
use App\Modules\WorkerAccess\Http\Middleware\RequireAppSession;
use App\Modules\WorkerAccess\Models\WorkerAccessState;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSession;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\SoftDeviceKey;

mutates(EnterWithAppPhone::class, RemoveAppPhone::class, SessionController::class, DeviceController::class, RequireAppSession::class, RequireAppProof::class, AppSession::class, AppSessions::class);

const APP_PHONE_ID = '0b8f1f6e-7c1a-4f0e-9a52-3d0c9b1a2e11';

/* The app enters by signing a challenge with the key of the phone; its session obeys the rules of every person's (contract §3). */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Aceros del Norte', 'slug' => 'aceros']);
    $this->other = Tenant::factory()->create(['slug' => 'otra']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Mariana Ríos']);
    $this->phone = new SoftDeviceKey;
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'credential_id' => 'device:'.APP_PHONE_ID, 'public_key' => $this->phone->publicKey()]);
});

function api(string $method, string $path, array $body = [], ?string $token = null): TestResponse
{
    $headers = ['X-App-Version' => '1.0.0', ...($token === null ? [] : ['Authorization' => "Bearer {$token}"])];

    return test()->json($method, "/api/worker/v1/{$path}", $body, $headers);
}

function entryChallenge(string $slug = 'aceros', string $id = APP_PHONE_ID): string
{
    return api('POST', "companies/{$slug}/sessions/challenge", ['deviceKeyId' => $id])->assertOk()->json('challenge');
}

/** @return array<string, string> what the app sends: it signs `session:` and the 32 bytes of the challenge */
function entry(SoftDeviceKey $phone, ?string $challenge = null, string $slug = 'aceros', string $id = APP_PHONE_ID, string $prefix = 'session:'): array
{
    $challenge ??= entryChallenge($slug, $id);

    return ['deviceKeyId' => $id, 'challenge' => $challenge, 'signature' => $phone->sign($prefix.Base64UrlSafe::decodeNoPadding($challenge))];
}

function enter(object $test): string
{
    return api('POST', 'companies/aceros/sessions', entry($test->phone))->assertCreated()->json('session.token');
}

/** A request that only a live session passes, and that changes nothing but its last use. */
function probe(string $token, string $slug = 'aceros'): TestResponse
{
    Route::prefix('api/worker/v1')->middleware([App\Modules\WorkerAccess\Http\Middleware\ResolveWorkerTenant::class, RequireAppSession::class])
        ->get('companies/{tenant:slug}/probe', fn (Illuminate\Http\Request $request): array => ['employee' => AppSession::of($request)->identity->employeeId, 'user' => $request->user()?->getAuthIdentifier()])
        ->name('worker.api.test.probe');

    return api('GET', "companies/{$slug}/probe", token: $token);
}

it('enters with the signature of the phone, and opens a session', function (): void {
    $response = api('POST', 'companies/aceros/sessions', entry($this->phone))->assertCreated();

    $response->assertExactJson([
        'session' => ['token' => $response->json('session.token'), 'idleMinutes' => 30, 'expiresAt' => '2026-12-04T23:00:00Z'],
        'person' => ['firstName' => 'Mariana', 'fullName' => 'Mariana Ríos'],
    ]);
    workIn($this->tenant);
    expect($this->key->refresh()->last_used_at?->toIso8601String())->toBe('2026-12-04T15:00:00+00:00');
    probe($response->json('session.token'))->assertOk()->assertExactJson(['employee' => $this->ana->id, 'user' => null]);
});

it('gives a challenge of 60 seconds the same way whether the phone exists or not', function (string $id): void {
    $response = api('POST', 'companies/aceros/sessions/challenge', ['deviceKeyId' => $id])->assertOk();

    $response->assertExactJson(['challenge' => $response->json('challenge'), 'challengeExpiresAt' => '2026-12-04T15:01:00Z']);
})->with(['its own' => [APP_PHONE_ID], 'unknown' => ['5d1a2c9e-0000-4000-8000-000000000000']]);

it('takes a challenge once, within 60 seconds and for its phone', function (Closure $body): void {
    api('POST', 'companies/aceros/sessions', $body($this))->assertStatus(422)->assertExactJson(['code' => 'challenge_expired']);
})->with([
    'used' => [function (object $test) {
        $body = entry($test->phone);
        api('POST', 'companies/aceros/sessions', $body)->assertCreated();

        return $body;
    }],
    'late' => [function (object $test) {
        $body = entry($test->phone);
        $test->travel(61)->seconds();

        return $body;
    }],
    'of another phone' => [fn (object $test) => [...entry($test->phone, entryChallenge(id: '5d1a2c9e-0000-4000-8000-000000000000'))]],
]);

it('answers signature_invalid to what does not verify, whether or not the key still works', function (Closure $body, bool $revoked): void {
    if ($revoked) {
        $this->key->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);
    }

    api('POST', 'companies/aceros/sessions', $body($this))->assertStatus(422)->assertExactJson(['code' => 'signature_invalid']);
})->with([
    'another key' => [fn (object $test) => entry(new SoftDeviceKey)],
    'made to register' => [fn (object $test) => entry($test->phone, prefix: 'register:')],
    'an unknown id' => [fn (object $test) => entry($test->phone, id: '5d1a2c9e-0000-4000-8000-000000000000')],
])->with(['in use' => false, 'revoked' => true]);

it('does not know the phone of another company', function (): void {
    api('POST', 'companies/otra/sessions', entry($this->phone, slug: 'otra'))->assertStatus(422)->assertExactJson(['code' => 'signature_invalid']);
});

it('tells who holds the private key that it no longer works', function (Closure $end): void {
    $end($this);

    api('POST', 'companies/aceros/sessions', entry($this->phone))->assertStatus(401)->assertExactJson(['code' => 'key_unusable']);
    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'revoked' => [fn (object $test) => $test->key->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr'])],
    'person who left' => [fn (object $test) => $test->ana->update(['deactivated_at' => now()])],
]);

it('keeps one session per phone: entering again closes the one before', function (): void {
    $first = enter($this);
    $second = enter($this);

    probe($first)->assertStatus(401)->assertExactJson(['code' => 'session_expired']);
    probe($second)->assertOk();
});

it('lasts 30 minutes without use and not a second more', function (): void {
    $token = enter($this);
    $this->travel(30)->minutes();
    probe($token)->assertOk();
    $this->travel(30)->minutes();
    probe($token)->assertOk();
    $this->travel(30 * 60 + 1)->seconds();

    probe($token)->assertStatus(401)->assertExactJson(['code' => 'session_expired']);
    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('lasts 8 hours whatever the use', function (): void {
    $token = enter($this);
    foreach (range(1, 16) as $half) {
        $this->travel(30)->minutes();
        probe($token)->assertOk();
    }
    $this->travel(1)->seconds();

    probe($token)->assertStatus(401);
});

it('ends with the key, with an access revoked since it opened, and with the departure', function (Closure $end): void {
    $token = enter($this);
    $end($this);

    probe($token)->assertStatus(401)->assertExactJson(['code' => 'session_expired']);
    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'key revoked' => [fn (object $test) => $test->key->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr'])],
    'access revoked in the same second' => [fn (object $test) => WorkerAccessState::moveValidAfter($test->tenant->id, $test->ana->id)],
    'person who left' => [fn (object $test) => $test->ana->update(['deactivated_at' => now()])],
]);

it('answers session_expired to what is no token', function (?string $token): void {
    api('DELETE', 'companies/aceros/session', token: $token)->assertStatus(401)->assertExactJson(['code' => 'session_expired']);
})->with(['none' => [null], 'unknown' => ['999|abcdef'], 'not a number' => ['abc|def'], 'a number too long' => ['99999999999999999999|a'], 'without id' => ['abcdef']]);

it('takes no web session for a session of the app', function (): void {
    enteredAs($this->ana->id);

    api('DELETE', 'companies/aceros/session')->assertStatus(401);
});

it('answers 404 to a session of another company, changing nothing', function (): void {
    $token = enter($this);

    api('DELETE', 'companies/otra/session', token: $token)->assertNotFound()->assertExactJson(['code' => 'not_found']);
    api('DELETE', 'companies/otra/device', token: $token)->assertNotFound();

    workIn($this->tenant);
    expect($this->key->refresh()->revoked_at)->toBeNull()->and(PersonalAccessToken::query()->count())->toBe(1);
});

it('answers the same 404 to a company that does not exist and to a blocked one', function (): void {
    $token = enter($this);
    api('DELETE', 'companies/nadie/session', token: $token)->assertNotFound()->assertExactJson(['code' => 'not_found']);

    $this->tenant->forceFill(['restriction' => TenantRestriction::Suspended, 'restriction_reason' => 'Suspendida', 'restricted_at' => now()])->save();
    api('DELETE', 'companies/aceros/session', token: $token)->assertNotFound()->assertExactJson(['code' => 'not_found']);
    api('POST', 'companies/aceros/sessions/challenge', ['deviceKeyId' => APP_PHONE_ID])->assertNotFound();
});

it('leaves with «Salir», and the key still enters', function (): void {
    $token = enter($this);

    api('DELETE', 'companies/aceros/session', token: $token)->assertNoContent();

    probe($token)->assertStatus(401);
    enter($this);
});

it('removes the phone with a proof less than 5 minutes old, to the audit trail and the log', function (): void {
    $token = enter($this);
    $this->travel(5 * 60 - 1)->seconds();
    Log::spy();

    api('DELETE', 'companies/aceros/device', token: $token)->assertNoContent();

    workIn($this->tenant);
    expect($this->key->refresh())->revoked_reason->toBe('removed')->revoked_at->not->toBeNull()
        ->and(PersonalAccessToken::query()->count())->toBe(0)
        ->and(AuditEntry::query()->where('event', 'worker_access.app_phone_removed')->sole()->metadata)->toBe(['employee_id' => $this->ana->id]);
    Log::shouldHaveReceived('info')->with('worker_access.app_phone_removed', ['key_id' => $this->key->id, 'employee_id' => $this->ana->id])->once();
    api('POST', 'companies/aceros/sessions', entry($this->phone))->assertStatus(401)->assertExactJson(['code' => 'key_unusable']);
});

it('asks to prove again from the fifth minute on, and entering again is the proof', function (): void {
    $token = enter($this);
    $this->travel(5)->minutes();

    api('DELETE', 'companies/aceros/device', token: $token)->assertStatus(403)->assertExactJson(['code' => 'proof_required']);
    workIn($this->tenant);
    expect($this->key->refresh()->revoked_at)->toBeNull();

    api('DELETE', 'companies/aceros/device', token: enter($this))->assertNoContent();
});

it('removes a phone once: again changes nothing', function (): void {
    resolve(RemoveAppPhone::class)->handle($this->key->id);
    $first = $this->key->refresh()->revoked_at;
    $this->travel(1)->hours();

    resolve(RemoveAppPhone::class)->handle($this->key->id);

    expect($this->key->refresh()->revoked_at?->equalTo($first))->toBeTrue()
        ->and(AuditEntry::query()->where('event', 'worker_access.app_phone_removed')->count())->toBe(1);
});

it('answers invalid_request to a field out of shape', function (string $path, array $body): void {
    api('POST', "companies/aceros/{$path}", $body)->assertStatus(422)->assertExactJson(['code' => 'invalid_request']);
})->with([
    'challenge without id' => ['sessions/challenge', []],
    'challenge with an id that is no uuid' => ['sessions/challenge', ['deviceKeyId' => 'x']],
    'entry without signature' => ['sessions', ['deviceKeyId' => APP_PHONE_ID, 'challenge' => 'x']],
    'entry without challenge' => ['sessions', ['deviceKeyId' => APP_PHONE_ID, 'signature' => 'x']],
]);

it('enters with the id however the app writes it', function (): void {
    api('POST', 'companies/aceros/sessions', entry($this->phone, id: Str::upper(APP_PHONE_ID)))->assertCreated();
});

it('stops the 13th request of one phone to enter in a minute', function (): void {
    foreach (range(1, 12) as $try) {
        entryChallenge();
    }

    api('POST', 'companies/aceros/sessions/challenge', ['deviceKeyId' => APP_PHONE_ID])->assertStatus(429)->assertExactJson(['code' => 'too_many_requests']);
});

it('stops the 61st request of one session in a minute', function (): void {
    $token = enter($this);
    foreach (range(1, 60) as $try) {
        api('DELETE', 'companies/aceros/device', token: 'x'.$token);
    }

    api('DELETE', 'companies/aceros/device', token: 'x'.$token)->assertStatus(429);
});

it('never logs the challenge, the signature nor the session', function (): void {
    $lines = [];
    Log::listen(function (MessageLogged $log) use (&$lines): void {
        $lines[] = json_encode([$log->message, $log->context]);
    });
    $body = entry($this->phone);

    $token = api('POST', 'companies/aceros/sessions', $body)->assertCreated()->json('session.token');
    api('DELETE', 'companies/aceros/session', token: $token)->assertNoContent();

    expect(implode('', $lines))->toContain('worker_access.app_entered')->toContain('worker_access.app_left')
        ->not->toContain($body['challenge'])->not->toContain($body['signature'])->not->toContain(Str::after((string) $token, '|'));
});
