<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Http\Controllers\AppCorrectionController;
use App\Modules\Attendance\Http\Requests\AppCorrectionRequest;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Testing\TestResponse;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\SoftDeviceKey;

mutates(AppCorrectionController::class, AppCorrectionRequest::class);

/* The person asks RH to correct their record from the app, signed by the phone of the session (contract docs/api/jornada.md §2). */
beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López']);
    $this->start = appCorrectionMark($this->ana, MarkType::Start, '2026-11-10 09:20');
    $this->phone = new SoftDeviceKey;
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $this->phone->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

function appCorrectionMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
        'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
    ]);
}

/** @param  array<string, mixed>  $body */
function appCorrectionPost(string $path, array $body = []): TestResponse
{
    return test()->postJson("/api/worker/v1/companies/acme/{$path}", $body, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

/**
 * Asks for `$changes` signed by `$phone` (the session's by default) as `$prefix`.
 *
 * @param  list<array<string, mixed>>  $changes
 * @param  array<string, mixed>  $extra
 */
function appAsksCorrection(array $changes, array $extra = [], ?SoftDeviceKey $phone = null, string $prefix = 'correction:'): TestResponse
{
    $challenge = appCorrectionPost('corrections/challenge')->assertOk()->json('challenge');

    return appCorrectionPost('corrections', [
        'challenge' => $challenge,
        'signature' => ($phone ?? test()->phone)->sign($prefix.Base64UrlSafe::decodeNoPadding($challenge)),
        'changes' => $changes,
        'reason' => 'Llegué a las 9, el QR no cargaba.',
        ...$extra,
    ]);
}

it('gives a challenge for corrections, good for a minute', function (): void {
    $challenge = appCorrectionPost('corrections/challenge')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect(array_keys($challenge->json()))->toBe(['challenge', 'challengeExpiresAt'])
        ->and(strlen(Base64UrlSafe::decodeNoPadding($challenge->json('challenge'))))->toBe(32)
        ->and($challenge->json('challengeExpiresAt'))->toBe('2026-11-11T18:01:00Z');
});

it('keeps the request with the key of the phone, and gives back the week with it', function (): void {
    $asked = appAsksCorrection([['markId' => $this->start->id, 'type' => 'start', 'proposedAt' => '2026-11-10 09:00']])->assertCreated();

    expect(CorrectionRequest::query()->sole())
        ->status->toBe(CorrectionStatus::Pending)
        ->mark_id->toBe($this->start->id)
        ->credential_id->toBe($this->key->id)
        ->reason->toBe('Llegué a las 9, el QR no cargaba.')
        ->and(CorrectionRequest::query()->sole()->proposed_at->toIso8601String())->toBe('2026-11-10T15:00:00+00:00')
        ->and($asked->json('week.week.start'))->toBe('2026-11-09')
        ->and($asked->json('week.requests.0.time'))->toBe('09:00')
        ->and($asked->json('week.requests.0.status'))->toBe('pending');
});

it('asks for a mark the person forgot, read at their center\'s clock, and gives back the week asked for', function (): void {
    $asked = appAsksCorrection([['markId' => null, 'type' => 'end', 'proposedAt' => '2026-11-10 18:00']], ['start' => '2026-11-04'])->assertCreated();

    expect(CorrectionRequest::query()->sole())->mark_id->toBeNull()->type->toBe(MarkType::End)
        ->and(CorrectionRequest::query()->sole()->proposed_at->toIso8601String())->toBe('2026-11-11T00:00:00+00:00')
        ->and($asked->json('week.week.start'))->toBe('2026-11-02');
});

it('refuses what the portal refuses, with its reason', function (): void {
    appAsksCorrection([['markId' => $this->start->id, 'type' => 'start', 'proposedAt' => '2026-11-12 09:00']])
        ->assertUnprocessable()->assertExactJson(['code' => 'correction_rejected', 'reason' => 'future_time']);

    expect(CorrectionRequest::query()->count())->toBe(0);
});

it('does not find a mark of somebody else', function (): void {
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->ana->work_center_id]);
    $his = appCorrectionMark($bruno, MarkType::Start, '2026-11-10 08:00');

    appAsksCorrection([['markId' => $his->id, 'type' => 'start', 'proposedAt' => '2026-11-10 09:00']])->assertNotFound();

    expect(CorrectionRequest::query()->count())->toBe(0);
});

it('keeps nothing without the phone\'s signature for corrections', function (?SoftDeviceKey $phone, string $prefix): void {
    appAsksCorrection([['markId' => $this->start->id, 'type' => 'start', 'proposedAt' => '2026-11-10 09:00']], phone: $phone, prefix: $prefix)
        ->assertUnprocessable()->assertExactJson(['code' => 'signature_invalid']);

    expect(CorrectionRequest::query()->count())->toBe(0);
})->with([
    'another phone' => [fn () => new SoftDeviceKey, 'correction:'],
    'a signature made to mark' => [null, 'mark:'],
]);

it('takes a challenge once, and only one given for corrections', function (): void {
    $challenge = appCorrectionPost('corrections/challenge')->json('challenge');
    $body = ['challenge' => $challenge, 'signature' => $this->phone->sign('correction:'.Base64UrlSafe::decodeNoPadding($challenge)), 'changes' => [['markId' => $this->start->id, 'type' => 'start', 'proposedAt' => '2026-11-10 09:00']], 'reason' => 'Llegué a las 9, el QR no cargaba.'];
    appCorrectionPost('corrections', $body)->assertCreated();

    appCorrectionPost('corrections', $body)->assertUnprocessable()->assertExactJson(['code' => 'challenge_expired']);

    $toMark = appCorrectionPost('punch/challenge')->json('challenge');
    appCorrectionPost('corrections', [...$body, 'challenge' => $toMark, 'signature' => $this->phone->sign('correction:'.Base64UrlSafe::decodeNoPadding($toMark))])
        ->assertUnprocessable()->assertExactJson(['code' => 'challenge_expired']);
});

it('rejects a body that is not one', function (array $body): void {
    appCorrectionPost('corrections', ['challenge' => 'abc', 'signature' => 'abc', 'reason' => 'Llegué a las 9, el QR no cargaba.', ...$body])
        ->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
})->with([
    'no changes' => [['changes' => []]],
    'eleven changes' => [['changes' => array_fill(0, 11, ['markId' => null, 'type' => 'start', 'proposedAt' => '2026-11-10 09:00'])]],
    'a type that is not one' => [['changes' => [['markId' => null, 'type' => 'lunch', 'proposedAt' => '2026-11-10 09:00']]]],
    'a time that is not one' => [['changes' => [['markId' => null, 'type' => 'start', 'proposedAt' => '2026-11-10T09:00']]]],
    'a mark that is not an id' => [['changes' => [['markId' => '12', 'type' => 'start', 'proposedAt' => '2026-11-10 09:00']]]],
    'a reason too short' => [['changes' => [['markId' => null, 'type' => 'start', 'proposedAt' => '2026-11-10 09:00']], 'reason' => 'Mal']],
    'a reason too long' => [['changes' => [['markId' => null, 'type' => 'start', 'proposedAt' => '2026-11-10 09:00']], 'reason' => str_repeat('a', 501)]],
    'no signature' => [['changes' => [['markId' => null, 'type' => 'start', 'proposedAt' => '2026-11-10 09:00']], 'signature' => null]],
]);
