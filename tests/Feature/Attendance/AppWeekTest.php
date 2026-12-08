<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Http\Controllers\AppWeekController;
use App\Modules\Attendance\Http\Requests\AppWeekAnswerRequest;
use App\Modules\Attendance\Http\Requests\AppWeekRequest;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\WeekDigest;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Testing\TestResponse;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\SoftDeviceKey;

mutates(AppWeekController::class, AppWeekAnswerRequest::class, AppWeekRequest::class);

/*
 * «Mi semana» from the app (contract docs/api/jornada.md §1): the session reads the person's weeks, and each answer leaves its
 * acta signed by the phone of the session, as the agreement does.
 */
beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over, the one of the 9th is not.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    Tenant::factory()->create(['slug' => 'otra']);
    workIn($this->tenant);
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'name' => 'Ana López']);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    foreach (range(2, 6) as $day) {
        appWeekMark($this->ana, MarkType::Start, "2026-11-0{$day} 09:00");
        appWeekMark($this->ana, MarkType::End, "2026-11-0{$day} 17:00");
    }
    $this->phone = new SoftDeviceKey;
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $this->phone->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

function appWeekMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
        'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
    ]);
}

function appWeekDigest(Employee $person, string $monday = '2026-11-02'): string
{
    return WeekDigest::of($person->id, WeekPeriod::ofDate(CarbonImmutable::parse($monday), 'America/Mexico_City'));
}

/** @return array<string, string> */
function appWeekHeaders(): array
{
    return ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token];
}

/** @param  array<string, mixed>  $body */
function appWeekPost(string $path, array $body, string $slug = 'acme'): TestResponse
{
    return test()->postJson("/api/worker/v1/companies/{$slug}/{$path}", $body, appWeekHeaders());
}

/**
 * Begins the acta of `$answer` for the week of `$start` and signs it with `$phone`.
 *
 * @param  array<string, mixed>  $answer
 */
function appWeekAnswers(array $answer, string $start = '2026-11-02', ?SoftDeviceKey $phone = null): TestResponse
{
    $begun = appWeekPost("week/{$start}/answer/challenge", $answer)->assertOk();

    return appWeekPost("week/{$start}/answer", [
        'pending' => $begun->json('pending'),
        'signature' => ($phone ?? test()->phone)->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge'))),
    ]);
}

it('reads the last week that is over, with what may be done with it and the weeks around it', function (): void {
    $week = $this->getJson('/api/worker/v1/companies/acme/week', appWeekHeaders())->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect($week->json('week'))->toBe(['start' => '2026-11-02', 'end' => '2026-11-08'])
        ->and($week->json('name'))->toBe('Ana López')
        ->and($week->json('status'))->toBe('pending')
        ->and($week->json('digest'))->toBe(appWeekDigest($this->ana))
        ->and($week->json('mayConfirm'))->toBeTrue()
        ->and($week->json('mayDispute'))->toBeTrue()
        ->and($week->json('previous'))->toBe('2026-10-26')
        ->and($week->json('next'))->toBe('2026-11-09')
        ->and($week->json('days'))->toHaveCount(7)
        ->and($week->json('days.0.workedMinutes'))->toBe(480)
        ->and($week->json())->not->toHaveKeys(['disputed', 'confirmUrl', 'disputeUrl', 'previousUrl', 'nextUrl']);
});

it('reads the week of any date of it, and the current one may be neither answered nor followed', function (): void {
    $week = $this->getJson('/api/worker/v1/companies/acme/week?start=2026-11-11', appWeekHeaders())->assertOk();

    expect($week->json('week.start'))->toBe('2026-11-09')
        ->and($week->json('status'))->toBe('open')
        ->and($week->json('mayConfirm'))->toBeFalse()
        ->and($week->json('mayDispute'))->toBeFalse()
        ->and($week->json('next'))->toBeNull();
});

it('confirms the week with an acta signed by the phone of the session, and gives the week back confirmed', function (): void {
    $answered = appWeekAnswers(['answer' => 'confirm', 'digest' => appWeekDigest($this->ana)])->assertCreated();

    $acta = Signature::query()->sole();
    expect($answered->json('week.status'))->toBe('confirmed')
        ->and($answered->json('week.mayConfirm'))->toBeFalse()
        ->and($answered->json('week.mayDispute'))->toBeTrue()
        ->and($acta->method)->toBe(SignatureMethod::AppKey)
        ->and($acta->key_credential_id)->toBe($this->key->id)
        ->and(WeeklyConfirmation::query()->sole())->status->toBe(WeekStatus::Confirmed)->signature_id->toBe($acta->id);
});

it('disputes the week with the person\'s reason in its acta', function (): void {
    $answered = appWeekAnswers(['answer' => 'dispute', 'digest' => appWeekDigest($this->ana), 'reason' => 'El martes salí a las 19:00.'])->assertCreated();

    expect($answered->json('week.status'))->toBe('disputed')
        ->and($answered->json('week.disputeReason'))->toBe('El martes salí a las 19:00.')
        ->and(WeeklyConfirmation::query()->sole())->status->toBe(WeekStatus::Disputed)->reason->toBe('El martes salí a las 19:00.');
});

it('answers on the week the acta was begun for, whatever date the completion names', function (): void {
    $begun = appWeekPost('week/2026-11-02/answer/challenge', ['answer' => 'confirm', 'digest' => appWeekDigest($this->ana)])->assertOk();

    appWeekPost('week/2026-10-26/answer', ['pending' => $begun->json('pending'), 'signature' => $this->phone->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge')))])
        ->assertCreated()->assertJsonPath('week.week.start', '2026-11-02')->assertJsonPath('week.status', 'confirmed');
});

it('gives the hash of the acta to sign for the signatures\' minute, from any date of the week', function (): void {
    $begun = appWeekPost('week/2026-11-04/answer/challenge', ['answer' => 'confirm', 'digest' => appWeekDigest($this->ana)])->assertOk();

    expect(array_keys($begun->json()))->toBe(['pending', 'challenge', 'challengeExpiresAt'])
        ->and(strlen(Base64UrlSafe::decodeNoPadding($begun->json('challenge'))))->toBe(32)
        ->and($begun->json('challengeExpiresAt'))->toBe('2026-11-11T18:01:00Z');
});

it('gives the week back, beginning nothing, when it was already confirmed', function (): void {
    appWeekAnswers(['answer' => 'confirm', 'digest' => appWeekDigest($this->ana)])->assertCreated();

    appWeekPost('week/2026-11-02/answer/challenge', ['answer' => 'confirm', 'digest' => appWeekDigest($this->ana)])
        ->assertOk()->assertJsonPath('week.status', 'confirmed');
    expect(array_keys(appWeekPost('week/2026-11-02/answer/challenge', ['answer' => 'confirm', 'digest' => appWeekDigest($this->ana)])->json()))->toBe(['week'])
        ->and(Signature::query()->count())->toBe(1);
});

it('refuses a week that changed since it was read, with the week as it is now', function (): void {
    $read = appWeekDigest($this->ana);
    appWeekMark($this->ana, MarkType::Start, '2026-11-07 09:00');
    appWeekMark($this->ana, MarkType::End, '2026-11-07 11:00');

    $refused = appWeekPost('week/2026-11-02/answer/challenge', ['answer' => 'confirm', 'digest' => $read])->assertUnprocessable();

    expect($refused->json('code'))->toBe('week_rejected')
        ->and($refused->json('reason'))->toBe('week_changed')
        ->and($refused->json('week.digest'))->toBe(appWeekDigest($this->ana))
        ->and(Signature::query()->count())->toBe(0);
});

it('refuses an answer whose week changed between reading and signing, keeping no acta', function (): void {
    $begun = appWeekPost('week/2026-11-02/answer/challenge', ['answer' => 'dispute', 'digest' => appWeekDigest($this->ana), 'reason' => 'Falta una hora el lunes.'])->assertOk();
    appWeekMark($this->ana, MarkType::Start, '2026-11-08 09:00');
    appWeekMark($this->ana, MarkType::End, '2026-11-08 10:00');

    $refused = appWeekPost('week/2026-11-02/answer', ['pending' => $begun->json('pending'), 'signature' => $this->phone->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge')))])
        ->assertUnprocessable();

    expect($refused->json('code'))->toBe('week_rejected')
        ->and($refused->json('reason'))->toBe('week_changed')
        ->and($refused->json('week.digest'))->toBe(appWeekDigest($this->ana))
        ->and(Signature::query()->count())->toBe(0)
        ->and(WeeklyConfirmation::query()->count())->toBe(0);
});

it('refuses a week that is not over yet', function (): void {
    appWeekPost('week/2026-11-09/answer/challenge', ['answer' => 'confirm', 'digest' => appWeekDigest($this->ana, '2026-11-09')])
        ->assertUnprocessable()->assertExactJson(['code' => 'week_rejected', 'reason' => 'week_not_over']);
});

it('keeps nothing for a signature the phone did not make', function (): void {
    appWeekAnswers(['answer' => 'confirm', 'digest' => appWeekDigest($this->ana)], phone: new SoftDeviceKey)
        ->assertUnprocessable()->assertExactJson(['code' => 'signature_invalid']);

    expect(Signature::query()->count())->toBe(0)->and(WeeklyConfirmation::query()->count())->toBe(0);
});

it('does not complete an answer someone else began', function (): void {
    $begun = appWeekPost('week/2026-11-02/answer/challenge', ['answer' => 'confirm', 'digest' => appWeekDigest($this->ana)])->assertOk();
    $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $brunoPhone = new SoftDeviceKey;
    $this->token = AppSessions::open(WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bruno->id, 'public_key' => $brunoPhone->publicKey()]))['token'];

    appWeekPost('week/2026-11-02/answer', ['pending' => $begun->json('pending'), 'signature' => $brunoPhone->sign('sign:'.Base64UrlSafe::decodeNoPadding($begun->json('challenge')))])
        ->assertUnprocessable()->assertExactJson(['code' => 'signature_invalid']);

    expect(WeeklyConfirmation::query()->count())->toBe(0);
});

it('rejects a body that is not one', function (string $path, array $body): void {
    appWeekPost($path, $body)->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
})->with([
    'no answer' => ['week/2026-11-02/answer/challenge', ['digest' => str_repeat('a', 64)]],
    'another answer' => ['week/2026-11-02/answer/challenge', ['answer' => 'maybe', 'digest' => str_repeat('a', 64)]],
    'a digest that is not one' => ['week/2026-11-02/answer/challenge', ['answer' => 'confirm', 'digest' => 'abc']],
    'a dispute without its reason' => ['week/2026-11-02/answer/challenge', ['answer' => 'dispute', 'digest' => str_repeat('a', 64)]],
    'a reason too short' => ['week/2026-11-02/answer/challenge', ['answer' => 'dispute', 'digest' => str_repeat('a', 64), 'reason' => 'Mal']],
    'a reason too long' => ['week/2026-11-02/answer/challenge', ['answer' => 'dispute', 'digest' => str_repeat('a', 64), 'reason' => str_repeat('a', 1001)]],
    'no pending' => ['week/2026-11-02/answer', ['signature' => 'abc']],
    'a pending that is not one' => ['week/2026-11-02/answer', ['pending' => 'abc', 'signature' => 'abc']],
    'no signature' => ['week/2026-11-02/answer', ['pending' => '0f6e6c2a-6d0b-4a8c-9a49-3d2d6f0d2c11']],
]);

it('rejects a week asked with a date that is not one', function (): void {
    $this->getJson('/api/worker/v1/companies/acme/week?start=2026-13-01', appWeekHeaders())->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
    appWeekPost('week/2026-02-30/answer/challenge', ['answer' => 'confirm', 'digest' => str_repeat('a', 64)])->assertNotFound();
});

it('reads nothing without a session, nor from another company', function (): void {
    $this->getJson('/api/worker/v1/companies/acme/week', ['X-App-Version' => '1.0.0'])->assertUnauthorized();
    $this->getJson('/api/worker/v1/companies/otra/week', appWeekHeaders())->assertNotFound();
});
