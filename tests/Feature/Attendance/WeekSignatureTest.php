<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\ConfirmWeek;
use App\Modules\Attendance\Actions\ResolveDispute;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Http\Requests\ConfirmRequest;
use App\Modules\Attendance\Http\Requests\DisputeRequest;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\PendingSignatures;
use App\Modules\Attendance\Support\PersonPages;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\WeekAnswerText;
use App\Modules\Attendance\Support\WeekDigest;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Attendance\Support\WeekSignableSource;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\PortalSigning;
use Tests\Support\SoftAuthenticator;

mutates(PersonPages::class, WeekSignableSource::class, WeekAnswerText::class, PendingSignatures::class, ConfirmRequest::class, DisputeRequest::class);

/*
 * Every answer to a week leaves its acta (spec «Firma por documento» §8; criterio 5.2): the person signs it with their key,
 * without a stroke, from «Mi semana»; the acta freezes the week they read and what they answered, the reason of a dispute
 * included. The earlier actas of the same week are kept; the row names the last one. Never on the tablet.
 */
beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $this->phone = PortalSigning::phone($this->ana);
    actaMark($this->ana, MarkType::Start, '2026-11-02 09:00');
    actaMark($this->ana, MarkType::End, '2026-11-02 17:30');
});

function actaMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
        'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
    ]);
}

function actaDigest(Employee $person): string
{
    return WeekDigest::of($person->id, WeekPeriod::ofDate(CarbonImmutable::parse('2026-11-02'), 'America/Mexico_City'));
}

function weekSource(): WeekSignableSource
{
    return resolve(WeekSignableSource::class);
}

/** Ana's session of «Mi semana», with her week read with her key: whom the acta of an answer is begun for. */
function anaReadHerWeek(SoftAuthenticator $phone, Employee $person): string
{
    $cookie = config()->string('session.cookie');
    $session = test()->get(route('attendance.device.week.show', 'acme'))->getCookie($cookie)?->getValue() ?? throw new LogicException;
    $options = test()->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.options', 'acme'))->json();
    test()->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.read', 'acme'), ['credential' => $phone->get($options, $person->id)])->assertOk();

    return $session;
}

/**
 * Begins the acta of an answer in `$session` and signs it with `$phone` as `$handle`.
 *
 * @param  array<string, mixed>  $body
 */
function signWeekAnswer(string $session, string $answer, array $body, SoftAuthenticator $phone, string $handle): TestResponse
{
    $cookie = config()->string('session.cookie');
    $url = route("attendance.device.week.{$answer}", ['acme', '2026-11-02']);
    $begun = test()->withCredentials()->withCookie($cookie, $session)->postJson($url, $body)->assertOk()->json();

    return test()->withCredentials()->withCookie($cookie, $session)->postJson($url, ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $handle)]);
}

it('begins an answer only for the week read with the key here: any other week is a 404 that shows nothing of it', function (string $case): void {
    $session = anaReadHerWeek($this->phone, $this->ana);
    $cookie = config()->string('session.cookie');
    // An older week of Ana's, never read in this browser: with marks, and confirmed when the case says so.
    actaMark($this->ana, MarkType::Start, '2026-10-26 09:00');
    actaMark($this->ana, MarkType::End, '2026-10-26 17:00');
    if ($case === 'a confirmed week') {
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-10-26', 'credential_id' => WorkerCredential::query()->sole()->id, 'digest' => str_repeat('b', 64)]);
    }

    $response = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-10-26']), ['digest' => str_repeat('a', 64)]);

    $response->assertNotFound();
    expect($response->json())->not->toHaveKey('week')->not->toHaveKey('days')
        ->and(Signature::query()->count())->toBe(0);
    // The week read is still answered.
    signWeekAnswer($session, 'confirm', ['digest' => actaDigest($this->ana)], $this->phone, $this->ana->id)->assertOk()->assertJsonPath('status', 'confirmed');
})->with(['a wrong digest' => ['a wrong digest'], 'a confirmed week' => ['a confirmed week']]);

it('forgets who read their week here with «¿No es usted?», as it forgets who marked', function (): void {
    $session = anaReadHerWeek($this->phone, $this->ana);
    $cookie = config()->string('session.cookie');

    $this->withCredentials()->withCookie($cookie, $session)->post(route('attendance.device.punch.forget', 'acme'))->assertRedirect();

    $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['digest' => actaDigest($this->ana)])->assertNotFound();
});

it('gives back the week the acta was begun for, whatever week the completion names', function (): void {
    $session = anaReadHerWeek($this->phone, $this->ana);
    $cookie = config()->string('session.cookie');
    $begun = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['digest' => actaDigest($this->ana)])->assertOk()->json();

    $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-10-26']), ['pending' => $begun['pending'], 'credential' => $this->phone->get($begun['options'], $this->ana->id)])
        ->assertOk()->assertJsonPath('week.start', '2026-11-02')->assertJsonPath('status', 'confirmed');
});

it('says why a signed answer kept nothing, as the action refused it, not only that the week changed', function (string $case): void {
    $session = anaReadHerWeek($this->phone, $this->ana);
    $cookie = config()->string('session.cookie');
    $url = route('attendance.device.week.confirm', ['acme', '2026-11-02']);
    $begun = $this->withCredentials()->withCookie($cookie, $session)->postJson($url, ['digest' => actaDigest($this->ana)])->assertOk()->json();
    $complete = fn () => $this->withCredentials()->withCookie($cookie, $session)->postJson($url, ['pending' => $begun['pending'], 'credential' => $this->phone->get($begun['options'], $this->ana->id)]);

    if ($case === 'a day left open') {
        actaMark($this->ana, MarkType::Start, '2026-11-03 09:00');
        $complete()->assertUnprocessable()->assertJsonPath('reason', 'day_open');
        expect(WeeklyConfirmation::query()->count())->toBe(0);

        return;
    }

    // Confirmed meanwhile, at the tablet: the week comes back confirmed, as when it is begun after, and this acta keeps nothing.
    resolve(ConfirmWeek::class)->handle($this->ana->id, CarbonImmutable::parse('2026-11-02'), WorkerCredential::query()->sole()->id, actaDigest($this->ana));
    $complete()->assertOk()->assertJsonPath('status', 'confirmed');
    expect(WeeklyConfirmation::query()->sole()->signature_id)->toBeNull();
})->with(['a day left open', 'confirmed meanwhile']);

it('each week answer leaves its own acta, the earlier one is kept', function (): void {
    $session = anaReadHerWeek($this->phone, $this->ana);
    signWeekAnswer($session, 'dispute', ['digest' => actaDigest($this->ana), 'reason' => 'El lunes salí a las 18:00.'], $this->phone, $this->ana->id)->assertOk()->assertJsonPath('status', 'disputed');
    $first = Signature::query()->sole();
    resolve(ResolveDispute::class)->handle(WeeklyConfirmation::query()->sole()->id, memberOf($this->tenant, TenantRole::Hr)->id, 'Revisamos la cámara: salió a las 17:30.');

    signWeekAnswer($session, 'confirm', ['digest' => actaDigest($this->ana)], $this->phone, $this->ana->id)->assertOk()->assertJsonPath('status', 'confirmed');

    $actas = Signature::query()->orderBy('signed_at')->orderBy('id')->get();
    $last = $actas->firstWhere('id', '!=', $first->id);
    expect($actas)->toHaveCount(2)
        ->and($actas->pluck('kind')->unique()->all())->toBe(['attendance.week'])
        ->and($actas->pluck('reference')->unique()->all())->toBe(['2026-11-02'])
        ->and($first->refresh()->text)->toContain('Objeto el registro de mi jornada de esa semana.')
        ->and($last?->text)->toEndWith('Confirmo que este es el registro de mi jornada de esa semana.')
        ->and(WeeklyConfirmation::query()->sole())->status->toBe(WeekStatus::Confirmed)->signature_id->toBe($last?->id)->credential_id->toBeNull();
});

it('a dispute\'s reason is in the signed text, with the week read and its version', function (): void {
    $session = anaReadHerWeek($this->phone, $this->ana);
    signWeekAnswer($session, 'dispute', ['digest' => actaDigest($this->ana), 'reason' => '  El lunes salí a las 18:00.  '], $this->phone, $this->ana->id)->assertOk();

    expect(Signature::query()->sole())
        ->title->toBe('Objeción de la semana del 2026-11-02')
        ->stroke->toBeNull()
        ->text->toBe(implode("\n", [
            'Registro de jornada de Ana López',
            'Semana del 2026-11-02 al 2026-11-08',
            '',
            'Lunes 2026-11-02: Entrada 09:00, Salida 17:30',
            'Martes 2026-11-03: sin marcas',
            'Miércoles 2026-11-04: sin marcas',
            'Jueves 2026-11-05: sin marcas',
            'Viernes 2026-11-06: sin marcas',
            'Sábado 2026-11-07: sin marcas',
            'Domingo 2026-11-08: sin marcas',
            '',
            'Horas ordinarias: 8:00. Horas extra: 0:30 (dobles 0:30, triples 0:00). En día de descanso: 0:00.',
            'Versión de la semana: '.actaDigest($this->ana),
            '',
            'Objeto el registro de mi jornada de esa semana. Mi motivo: El lunes salí a las 18:00.',
        ]))
        ->and(WeeklyConfirmation::query()->sole()->reason)->toBe('El lunes salí a las 18:00.');
});

it('writes a corrected mark, the next day, another clock and an absence into the text', function (): void {
    $week = ['name' => 'Ana López', 'week' => ['start' => '2026-11-02', 'end' => '2026-11-08'], 'digest' => str_repeat('a', 64), 'summary' => ['ordinaryMinutes' => 61],
        'days' => [
            ['date' => '2026-11-02', 'marks' => [['type' => 'start', 'time' => '22:00', 'clock' => 'America/Tijuana', 'nextDay' => false, 'corrected' => true], ['type' => 'end', 'time' => '06:00', 'clock' => null, 'nextDay' => true, 'corrected' => false]], 'absence' => null],
            ['date' => '2026-11-03', 'marks' => [['type' => 'break_start', 'time' => '13:00'], ['type' => 'break_end', 'time' => '14:00']], 'absence' => 'leave'],
            ['date' => '2026-11-04', 'marks' => [], 'absence' => 'vacation'],
        ]];

    expect(explode("\n", WeekAnswerText::of($week, ['answer' => 'confirm', 'reason' => null, 'digest' => str_repeat('b', 64)])))
        ->toContain('Lunes 2026-11-02: Entrada 22:00 · hora de America/Tijuana (corregida), Salida 06:00 del día siguiente')
        ->toContain('Martes 2026-11-03: Salida a comer 13:00, Regreso de comer 14:00 · permiso')
        ->toContain('Miércoles 2026-11-04: sin marcas · vacaciones')
        ->toContain('Horas ordinarias: 1:01. Horas extra: 0:00 (dobles 0:00, triples 0:00). En día de descanso: 0:00.')
        ->toContain('Versión de la semana: '.str_repeat('b', 64));
});

it('finds only an answer the person may give now on a week they may answer, written as the page sends it', function (string $case): void {
    $reference = '2026-11-02';
    $signer = Signer::person($this->ana->id);
    $answer = ['answer' => 'confirm', 'digest' => actaDigest($this->ana)];

    match ($case) {
        'another kind' => null,
        'an account' => $signer = Signer::account(1),
        'a person who left' => $this->ana->update(['deactivated_at' => now()]),
        'a person of another company' => $signer = Signer::person(Employee::factory()->create()->id),
        'a company without Asistencia' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'not a Monday' => $reference = '2026-11-03',
        'not a date' => $reference = '2026-02-30',
        'the week not over' => $reference = '2026-11-09',
        'another digest' => $answer['digest'] = str_repeat('a', 64),
        'a digest that is not one' => $answer['digest'] = 'abc',
        'another answer' => $answer['answer'] = 'maybe',
        'a reason with a confirmation' => $answer['reason'] = 'El lunes salí a las 18:00.',
        'a dispute with no reason' => $answer['answer'] = 'dispute',
        'a reason too short' => $answer = ['answer' => 'dispute', 'reason' => 'No es así', 'digest' => $answer['digest']],
        'a reason not trimmed' => $answer = ['answer' => 'dispute', 'reason' => ' El lunes salí a las 18:00.', 'digest' => $answer['digest']],
        'a reason too long' => $answer = ['answer' => 'dispute', 'reason' => str_repeat('a', 1001), 'digest' => $answer['digest']],
        'already confirmed' => resolve(ConfirmWeek::class)->handle($this->ana->id, CarbonImmutable::parse('2026-11-02'), WorkerCredential::query()->sole()->id, actaDigest($this->ana)),
    };

    expect(weekSource()->find($case === 'another kind' ? 'attendance.agreement' : 'attendance.week', $reference, $signer, $answer))->toBeNull();
})->with(['another kind', 'an account', 'a person who left', 'a person of another company', 'a company without Asistencia', 'not a Monday', 'not a date', 'the week not over', 'another digest', 'a digest that is not one', 'another answer', 'a reason with a confirmation', 'a dispute with no reason', 'a reason too short', 'a reason not trimmed', 'a reason too long', 'already confirmed']);

it('says why an answer may not be given, as the actions say it', function (): void {
    $confirm = ['answer' => 'confirm', 'digest' => actaDigest($this->ana)];

    expect(weekSource()->refusalOf($this->ana->id, '2026-11-02', $confirm))->toBeNull()
        ->and(weekSource()->refusalOf($this->ana->id, '2026-11-09', $confirm))->toBe('week_not_over')
        ->and(weekSource()->refusalOf($this->ana->id, '2026-11-02', [...$confirm, 'digest' => str_repeat('a', 64)]))->toBe('week_changed')
        ->and(weekSource()->refusalOf($this->ana->id, '2026-11-03', $confirm))->toBeNull()
        ->and(weekSource()->refusalOf($this->ana->id, '2026-11-02', ['answer' => 'maybe']))->toBeNull()
        ->and(weekSource()->refusalOf(Employee::factory()->create()->id, '2026-11-02', $confirm))->toBeNull();
    resolve(ConfirmWeek::class)->handle($this->ana->id, CarbonImmutable::parse('2026-11-02'), WorkerCredential::query()->sole()->id, actaDigest($this->ana));
    expect(weekSource()->refusalOf($this->ana->id, '2026-11-02', $confirm))->toBe('already_confirmed');
});

it('keeps nothing when the week changed after it was found, or was answered meanwhile, and says why', function (string $case, ?string $why): void {
    $document = weekSource()->find('attendance.week', '2026-11-02', Signer::person($this->ana->id), ['answer' => 'confirm', 'digest' => actaDigest($this->ana)]);
    expect($document)->not->toBeNull();

    match ($case) {
        'a mark added' => actaMark($this->ana, MarkType::Start, '2026-11-03 09:00'),
        'confirmed meanwhile' => resolve(ConfirmWeek::class)->handle($this->ana->id, CarbonImmutable::parse('2026-11-02'), WorkerCredential::query()->sole()->id, actaDigest($this->ana)),
    };

    expect(weekSource()->signed($document, Signer::person($this->ana->id), fake()->uuid()))->toBeFalse()
        ->and(weekSource()->signed($document, Signer::account(1), fake()->uuid()))->toBeFalse()
        ->and(WeeklyConfirmation::query()->whereNotNull('signature_id')->count())->toBe(0);
    $source = weekSource();
    $source->signed($document, Signer::person($this->ana->id), fake()->uuid());
    expect($source->refusal())->toBe($why);
})->with(['a mark added' => ['a mark added', 'day_open'], 'confirmed meanwhile' => ['confirmed meanwhile', null]]);

it('refuses the key of anybody else than who read the week here, and an acta begun in another browser', function (): void {
    $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $bobPhone = PortalSigning::phone($bob);
    $cookie = config()->string('session.cookie');
    $session = anaReadHerWeek($this->phone, $this->ana);
    $url = route('attendance.device.week.confirm', ['acme', '2026-11-02']);
    $begun = $this->withCredentials()->withCookie($cookie, $session)->postJson($url, ['digest' => actaDigest($this->ana)])->assertOk()->json();

    $this->withCredentials()->withCookie($cookie, $session)->postJson($url, ['pending' => $begun['pending'], 'credential' => $bobPhone->get($begun['options'], $bob->id)])->assertNotFound();
    $again = $this->withCredentials()->withCookie($cookie, $session)->postJson($url, ['digest' => actaDigest($this->ana)])->assertOk()->json();
    $this->flushSession();
    $this->withCredentials()->withCookie($cookie, 'another-browser')->postJson($url, ['pending' => $again['pending'], 'credential' => $this->phone->get($again['options'], $this->ana->id)])->assertNotFound();
    // Nobody read a week in this browser: nothing is begun.
    $this->withCredentials()->withCookie($cookie, 'another-browser')->postJson($url, ['digest' => actaDigest($this->ana)])->assertNotFound();

    expect(Signature::query()->count())->toBe(0)->and(WeeklyConfirmation::query()->count())->toBe(0);
});

it('forgets who read the week after the minutes it is kept', function (): void {
    // Reading opens a session by key, which keeps its reader while it lasts: it ends first, so only the memory of the reading answers.
    config(['worker_access.session.idle_minutes' => config()->integer('attendance.punch.remember_minutes') - 1]);
    $session = anaReadHerWeek($this->phone, $this->ana);
    $this->travel(config()->integer('attendance.punch.remember_minutes'))->minutes();

    $this->withCredentials()->withCookie(config()->string('session.cookie'), $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['digest' => actaDigest($this->ana)])->assertNotFound();
});

it('gives a confirmation given before back as it was, with no acta', function (): void {
    resolve(ConfirmWeek::class)->handle($this->ana->id, CarbonImmutable::parse('2026-11-02'), WorkerCredential::query()->sole()->id, actaDigest($this->ana));
    $session = anaReadHerWeek($this->phone, $this->ana);

    $this->withCredentials()->withCookie(config()->string('session.cookie'), $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['digest' => actaDigest($this->ana)])
        ->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonMissingPath('pending');
    expect(Signature::query()->count())->toBe(0);
});

it('is never on the tablet nor waits in a list, and prints only for whoever manages the registro', function (): void {
    $session = anaReadHerWeek($this->phone, $this->ana);
    signWeekAnswer($session, 'dispute', ['digest' => actaDigest($this->ana), 'reason' => 'El lunes salí a las 18:00.'], $this->phone, $this->ana->id)->assertOk();
    $acta = Signature::query()->sole();
    $hr = memberOf($this->tenant, TenantRole::Hr);

    expect(weekSource()->kinds())->toBe(['attendance.week'])
        ->and(weekSource()->pendingFor(Signer::person($this->ana->id)))->toBe([])
        ->and(weekSource()->pendingCount())->toBe(0)
        ->and(weekSource()->ability())->toBe('manage-attendance')
        ->and(weekSource()->mayPrint('attendance.week', '2026-11-02', $hr->id))->toBeTrue()
        ->and(weekSource()->mayPrint('attendance.week', '2026-11-09', $hr->id))->toBeFalse()
        ->and(weekSource()->mayPrint('attendance.week', '2026-02-30', $hr->id))->toBeFalse()
        ->and(weekSource()->mayPrint('attendance.agreement', '2026-11-02', $hr->id))->toBeFalse();

    $this->actingAs($hr)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk()->assertSee('El lunes salí a las 18:00.');
    // Whoever only reads the registro never reads the words of a dispute (criterio v0.12, M4).
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertForbidden();

    $other = Tenant::factory()->create(['slug' => 'otra']);
    workIn($other);
    expect(weekSource()->mayPrint('attendance.week', '2026-11-02', $hr->id))->toBeFalse();
});

it('reads the week it freezes as PersonWeek gives it to the person', function (): void {
    $week = PersonWeek::view($this->ana->id, 'Ana López', WeekPeriod::ofDate(CarbonImmutable::parse('2026-11-02'), 'America/Mexico_City'));
    $document = weekSource()->find('attendance.week', '2026-11-02', Signer::person($this->ana->id), ['answer' => 'confirm', 'digest' => actaDigest($this->ana)]);

    expect($document)->not->toBeNull()
        ->text->toBe(WeekAnswerText::of($week, ['answer' => 'confirm', 'reason' => null, 'digest' => actaDigest($this->ana)]))
        ->withStroke->toBeFalse()->onTablet->toBeFalse()->unsignedUrl->toBeNull()
        ->title->toBe('Confirmación de la semana del 2026-11-02')
        ->returnUrl->toBe(route('attendance.device.week.show', ['acme', '2026-11-02']));
});

it('gives RH the level and folio of the acta of the week\'s answer, its link only to whoever manages the registro', function (): void {
    $session = anaReadHerWeek($this->phone, $this->ana);
    signWeekAnswer($session, 'dispute', ['digest' => actaDigest($this->ana), 'reason' => 'El lunes salí a las 18:00.'], $this->phone, $this->ana->id)->assertOk();
    $acta = Signature::query()->sole();
    $label = 'Firmado con su llave · folio '.SignatureFolio::of($acta);
    $page = fn (TenantRole $role) => $this->actingAs(memberOf($this->tenant, $role))->get(route('tenant.attendance.people.show', ['acme', $this->ana->id, 'week' => '2026-11-02']));

    $page(TenantRole::Hr)->assertInertia(fn (AssertableInertia $inertia) => $inertia
        ->where('week.answerActa', ['label' => $label, 'url' => route('tenant.signatures.print', ['acme', $acta->id])])
        ->missing('week.signatureId'));
    $page(TenantRole::Viewer)->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('week.answerActa', ['label' => $label, 'url' => null]));

    $this->get(route('attendance.device.week.show', 'acme'));
    expect(anaReadsHerWeekJson($this->phone, $this->ana))->not->toHaveKey('signatureId')->not->toHaveKey('answerActa');
});

it('gives RH no acta for a week answered before the actas, or at the tablet', function (): void {
    resolve(ConfirmWeek::class)->handle($this->ana->id, CarbonImmutable::parse('2026-11-02'), WorkerCredential::query()->sole()->id, actaDigest($this->ana));

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.attendance.people.show', ['acme', $this->ana->id, 'week' => '2026-11-02']))
        ->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('week.status', 'confirmed')->where('week.answerActa', null));
});

/** @return array<string, mixed> */
function anaReadsHerWeekJson(SoftAuthenticator $phone, Employee $person): array
{
    $cookie = config()->string('session.cookie');
    $session = test()->get(route('attendance.device.week.show', 'acme'))->getCookie($cookie)?->getValue() ?? throw new LogicException;
    $options = test()->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.options', 'acme'))->json();

    return test()->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.read', 'acme'), ['credential' => $phone->get($options, $person->id), 'start' => '2026-11-02'])->assertOk()->json();
}
