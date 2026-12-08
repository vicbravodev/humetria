<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Enums\LinkKind;
use App\Modules\WorkerAccess\Http\Controllers\Api\RegistrationController;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppPerson;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\SoftDeviceKey;

mutates(RegistrationController::class, AppSessions::class, AppPerson::class);

/* The invitation registers the phone and opens a session, all or nothing (contract §2.2). */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 15:00:00', 'UTC'));
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Aceros del Norte', 'slug' => 'aceros']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ing. Mariana Ríos', 'email' => 'mariana@acme.mx']);
    $this->phone = new SoftDeviceKey;
    $this->link = WorkerAccessLink::factory()->withToken('invitation-token')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'kind' => LinkKind::Issued, 'expires_at' => now()->addHours(48)]);
});

function appPost(string $path, array $body): TestResponse
{
    return test()->postJson("/api/worker/v1/{$path}", $body, ['X-App-Version' => '1.0.0']);
}

function registrationChallenge(string $token = 'invitation-token'): string
{
    return appPost('invitations/preview', ['token' => $token])->assertOk()->json('challenge');
}

/** What the app sends: it signs `register:` and the 32 bytes of the challenge. */
function registration(SoftDeviceKey $phone, ?string $challenge = null, array $override = [], string $prefix = 'register:'): array
{
    $challenge ??= registrationChallenge();

    return [
        'token' => 'invitation-token',
        'challenge' => $challenge,
        'deviceKeyId' => '0b8f1f6e-7c1a-4f0e-9a52-3d0c9b1a2e11',
        'publicKey' => $phone->publicKey(),
        'signature' => $phone->sign($prefix.Base64UrlSafe::decodeNoPadding($challenge)),
        'device' => ['platform' => 'ios', 'label' => 'iPhone de Mariana (2)'],
        ...$override,
    ];
}

function stillPending(object $test): void
{
    workIn($test->tenant);
    expect($test->link->refresh()->used_at)->toBeNull()->and(WorkerCredential::query()->count())->toBe(0)->and(PersonalAccessToken::query()->count())->toBe(0);
}

it('registers the phone with the invitation and opens a session', function (): void {
    $response = appPost('registrations', registration($this->phone))->assertCreated();

    $response->assertExactJson([
        'company' => ['slug' => 'aceros', 'name' => 'Aceros del Norte', 'initials' => 'AN', 'logo' => null, 'logoDark' => null, 'colors' => null],
        'person' => ['firstName' => 'Mariana', 'fullName' => 'Ing. Mariana Ríos'],
        'deviceKeyId' => '0b8f1f6e-7c1a-4f0e-9a52-3d0c9b1a2e11',
        'session' => ['token' => $response->json('session.token'), 'idleMinutes' => 30, 'expiresAt' => '2026-12-04T23:00:00Z'],
    ]);
    workIn($this->tenant);
    $key = WorkerCredential::query()->sole();
    $token = PersonalAccessToken::findToken((string) $response->json('session.token'));
    expect($key)->credential_id->toBe('device:0b8f1f6e-7c1a-4f0e-9a52-3d0c9b1a2e11')->public_key->toBe($this->phone->publicKey())->label->toBe('iPhone de Mariana (2)')
        ->and($this->link->refresh()->used_at)->not->toBeNull()
        ->and($token?->tokenable?->is($key))->toBeTrue()
        ->and($token?->expires_at?->toIso8601String())->toBe('2026-12-04T23:00:00+00:00');
});

it('lets an app that lost the answer enter with the id it chose, and refuses to spend the invitation twice', function (): void {
    $sent = registration($this->phone);
    appPost('registrations', $sent)->assertCreated();

    appPost('registrations', $sent)->assertStatus(410)->assertExactJson(['code' => 'invitation_unusable']);
    $challenge = appPost('companies/aceros/sessions/challenge', ['deviceKeyId' => $sent['deviceKeyId']])->assertOk()->json('challenge');
    appPost('companies/aceros/sessions', ['deviceKeyId' => $sent['deviceKeyId'], 'challenge' => $challenge, 'signature' => $this->phone->sign('session:'.Base64UrlSafe::decodeNoPadding($challenge))])->assertCreated();

    workIn($this->tenant);
    expect(WorkerCredential::query()->count())->toBe(1)->and(PersonalAccessToken::query()->count())->toBe(1);
});

it('keeps the id of the phone in lower case, however the app writes it', function (): void {
    appPost('registrations', registration($this->phone, override: ['deviceKeyId' => '0B8F1F6E-7C1A-4F0E-9A52-3D0C9B1A2E11']))->assertCreated();

    workIn($this->tenant);
    expect(WorkerCredential::query()->sole()->credential_id)->toBe('device:0b8f1f6e-7c1a-4f0e-9a52-3d0c9b1a2e11');
});

it('refuses a signature that is not of this registration, and leaves the invitation pending', function (Closure $body): void {
    appPost('registrations', $body($this->phone))->assertStatus(422)->assertExactJson(['code' => 'signature_invalid']);

    stillPending($this);
})->with([
    'without the purpose' => [fn (SoftDeviceKey $phone) => registration($phone, prefix: '')],
    'made to enter' => [fn (SoftDeviceKey $phone) => registration($phone, prefix: 'session:')],
    'of another key' => [fn (SoftDeviceKey $phone) => registration($phone, override: ['publicKey' => (new SoftDeviceKey)->publicKey()])],
]);

it('refuses a challenge that is not this invitation\'s, was used or is late', function (Closure $body): void {
    appPost('registrations', $body($this))->assertStatus(422)->assertExactJson(['code' => 'challenge_expired']);

    workIn($this->tenant);
    expect($this->link->refresh()->used_at)->toBeNull();
})->with([
    'of another invitation' => [function (object $test) {
        workIn($test->tenant);
        WorkerAccessLink::factory()->withToken('other-token')->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id, 'kind' => LinkKind::Issued, 'expires_at' => now()->addHour()]);

        return registration($test->phone, registrationChallenge('other-token'));
    }],
    'used by a failed try' => [function (object $test) {
        $challenge = registrationChallenge();
        appPost('registrations', registration($test->phone, $challenge, prefix: ''))->assertStatus(422);

        return registration($test->phone, $challenge);
    }],
    'late' => [function (object $test) {
        $body = registration($test->phone);
        $test->travel(301)->seconds();

        return $body;
    }],
    'made up' => [fn (object $test) => registration($test->phone, Base64UrlSafe::encodeUnpadded(random_bytes(32)))],
]);

it('refuses a key that is not a P-256 one', function (Closure $publicKey): void {
    appPost('registrations', registration($this->phone, override: ['publicKey' => $publicKey()]))->assertStatus(422)->assertExactJson(['code' => 'public_key_invalid']);

    stillPending($this);
})->with([
    'garbage' => [fn () => 'AAAA'],
    'rsa' => [function () {
        $pem = openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]))['key'];

        return Base64UrlSafe::encodeUnpadded(base64_decode(preg_replace('/-----[A-Z ]+-----|\s/', '', $pem), true));
    }],
]);

it('answers 410 to a spent invitation: a lost answer is solved by entering, never by registering again', function (): void {
    $body = registration($this->phone);
    appPost('registrations', $body)->assertCreated();

    appPost('registrations', $body)->assertStatus(410)->assertExactJson(['code' => 'invitation_unusable']);
    workIn($this->tenant);
    expect(WorkerCredential::query()->count())->toBe(1)->and(PersonalAccessToken::query()->count())->toBe(1);
});

it('spends nothing when the session cannot be opened', function (): void {
    PersonalAccessToken::creating(fn () => throw new RuntimeException('no session'));

    appPost('registrations', registration($this->phone))->assertServerError();

    stillPending($this);
    Notification::assertNothingSent();
});

it('answers invalid_request to a field that is missing or out of shape', function (array $override): void {
    appPost('registrations', registration($this->phone, override: $override))->assertStatus(422)->assertExactJson(['code' => 'invalid_request']);

    stillPending($this);
})->with([
    'no token' => [['token' => null]],
    'no challenge' => [['challenge' => null]],
    'an id that is no uuid' => [['deviceKeyId' => 'abc']],
    'a uuid of another version' => [['deviceKeyId' => '0b8f1f6e-7c1a-1f0e-9a52-3d0c9b1a2e11']],
    'a key too long' => [['publicKey' => str_repeat('a', 1001)]],
    'a signature too long' => [['signature' => str_repeat('a', 121)]],
    'another platform' => [['device' => ['platform' => 'web', 'label' => 'x']]],
    'no label' => [['device' => ['platform' => 'ios', 'label' => '']]],
    'a label too long' => [['device' => ['platform' => 'ios', 'label' => str_repeat('a', 61)]]],
    'a link in the label' => [['device' => ['platform' => 'ios', 'label' => 'https://evil.test']]],
]);

it('refuses an id of a phone already saved', function (): void {
    WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id, 'credential_id' => 'device:0b8f1f6e-7c1a-4f0e-9a52-3d0c9b1a2e11']);

    appPost('registrations', registration($this->phone))->assertStatus(422)->assertExactJson(['code' => 'invalid_request']);
    workIn($this->tenant);
    expect($this->link->refresh()->used_at)->toBeNull();
});

it('never logs the invitation, the challenge, the key, the signature nor the session', function (): void {
    $lines = [];
    Log::listen(function (MessageLogged $log) use (&$lines): void {
        $lines[] = json_encode([$log->message, $log->context]);
    });
    $body = registration($this->phone);

    $token = appPost('registrations', $body)->assertCreated()->json('session.token');

    expect(implode('', $lines))->toContain('worker_access.app_phone_registered')
        ->not->toContain('invitation-token')->not->toContain($body['challenge'])->not->toContain($body['publicKey'])
        ->not->toContain($body['signature'])->not->toContain(Str::after((string) $token, '|'));
});

it('greets with the first word that is not a title', function (string $name, string $first): void {
    expect(AppPerson::of($name))->toBe(['firstName' => $first, 'fullName' => $name]);
})->with([
    ['Mariana Ríos', 'Mariana'], ['Ing. Carlos Ruiz', 'Carlos'], ['Lic Ana Paz', 'Ana'], ['DR. Luis Mora', 'Luis'], ['Dra. Eva Sol', 'Eva'],
    ['Mtro. Juan Gil', 'Juan'], ['Mtra. Rosa Vega', 'Rosa'], ['C.P. Marta Luz', 'Marta'], ['Ingrid Soto', 'Ingrid'], ['Ing.', 'Ing.'], ['  Ana   López ', 'Ana'],
]);
