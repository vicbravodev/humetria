<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\DecideOvertime;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OvertimeVerdict;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Http\Controllers\WeekController;
use App\Modules\Attendance\Listeners\ForgetReaders;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\TeamWeek;
use App\Modules\Attendance\Support\WeekDigest;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Leave\Models\LeaveHoliday;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Actions\RevokeCredential;
use App\Modules\WorkerAccess\Contracts\WorkerSignIn;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\WebAuthnCeremony;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\MarkReviewFactory;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\OfflineDeliveries;
use Tests\Support\SoftAuthenticator;

mutates(WeekController::class, PersonWeek::class, ForgetReaders::class);

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over, the one of the 9th is not.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    // Eight hours Monday to Friday, weekends off.
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->phone = new SoftAuthenticator;
    $this->device = weekDevice($this->phone, $this->ana);
});

/** The phone's key, linked to `$person` in their company. */
function weekDevice(SoftAuthenticator $phone, Employee $person): WorkerCredential
{
    workIn(Tenant::query()->findOrFail($person->tenant_id));
    $ceremony = resolve(WebAuthnCeremony::class);
    $credential = $ceremony->verifyRegistration($person->id, $phone->create($ceremony->registrationOptions($person->id, 'Ana')));

    return WorkerCredential::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id,
        'credential_id' => $credential->credentialId, 'public_key' => $credential->publicKey,
    ]);
}

/** A mark of `$person` at a local time of Mexico City, taken on site with a position. */
function weekPunch(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
        'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
        'latitude' => '19.432712', 'longitude' => '-99.133298', 'accuracy_m' => 12.5, 'distance_m' => 11.25,
    ]);
}

/** The session the page of Mi semana opens. */
function weekSession(string $slug = 'acme'): string
{
    return test()->get(route('attendance.device.week.show', $slug))->assertOk()->getCookie(config()->string('session.cookie'))?->getValue()
        ?? throw new LogicException('The page opened no session.');
}

/**
 * The phone signs a challenge of the week's options for its session and sends it to `$url` with `$body`. A reading whose
 * signature verifies opens the person's session with a new id: like the browser, `$session` then follows the cookie the answer sets.
 *
 * @param  array<string, mixed>  $body
 */
function weekSigned(SoftAuthenticator $phone, string $userHandle, string $url, array $body = [], ?string &$session = null, string $slug = 'acme'): TestResponse
{
    $cookie = config()->string('session.cookie');
    $session ??= weekSession($slug);
    $options = test()->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.options', $slug))->assertOk()->json();
    $response = test()->withCredentials()->withCookie($cookie, $session)->postJson($url, ['credential' => $phone->get($options, $userHandle), ...$body]);
    $session = $response->getCookie($cookie)?->getValue() ?? $session;

    return $response;
}

/**
 * Ana asks for a week with her phone.
 *
 * @param  array<string, mixed>  $body
 */
function anaReadsWeek(array $body = []): TestResponse
{
    return weekSigned(test()->phone, test()->ana->id, route('attendance.device.week.read', 'acme'), $body);
}

/** The digest of Ana's week as the server counts it now: what the page she read carries. */
function anaDigest(string $start = '2026-11-02'): string
{
    return WeekDigest::of(test()->ana->id, WeekPeriod::ofDate(CarbonImmutable::parse($start), 'America/Mexico_City'));
}

/**
 * Ana answers a week with her phone, sending the digest of the week as it is now unless the body says otherwise: she reads
 * her week with her key, the acta of her answer is begun for her, and her key signs it. The refusal of the beginning, when
 * there is one.
 *
 * @param  array<string, mixed>  $body
 */
function anaAnswers(string $answer, string $start = '2026-11-02', array $body = []): TestResponse
{
    $cookie = config()->string('session.cookie');
    $session = weekSession();
    // She reads the week she answers: only its answer may be begun here.
    weekSigned(test()->phone, test()->ana->id, route('attendance.device.week.read', 'acme'), ['start' => $start], $session);
    $begun = anaBegins($answer, $start, $body, $session);

    return $begun->json('pending') === null ? $begun : test()->withCredentials()->withCookie($cookie, $session)
        ->postJson(route("attendance.device.week.{$answer}", ['acme', $start]), ['pending' => $begun->json('pending'), 'credential' => test()->phone->get($begun->json('options'), test()->ana->id)]);
}

/**
 * The acta of Ana's answer begun in `$session`, with the digest of the week as it is now unless the body says otherwise.
 *
 * @param  array<string, mixed>  $body
 */
function anaBegins(string $answer, string $start, array $body, string $session): TestResponse
{
    return test()->withCredentials()->withCookie(config()->string('session.cookie'), $session)
        ->postJson(route("attendance.device.week.{$answer}", ['acme', $start]), [...(array_key_exists('digest', $body) ? [] : ['digest' => anaDigest($start)]), ...$body]);
}

/** Last week: Monday with a break and an hour over, Tuesday of 14 hours, and a Sunday night on her rest day that ends on Monday. */
function anaWorkedLastWeek(): void
{
    $ana = test()->ana;
    weekPunch($ana, MarkType::Start, '2026-11-02 09:00');
    weekPunch($ana, MarkType::BreakStart, '2026-11-02 14:00');
    weekPunch($ana, MarkType::BreakEnd, '2026-11-02 15:00');
    weekPunch($ana, MarkType::End, '2026-11-02 19:00');
    weekPunch($ana, MarkType::Start, '2026-11-03 07:00');
    weekPunch($ana, MarkType::End, '2026-11-03 21:00');
    weekPunch($ana, MarkType::Start, '2026-11-08 22:00');
    weekPunch($ana, MarkType::End, '2026-11-09 06:00');
}

/** Ana with no schedule: no day is asked of her (criterio 5.2), so her marks alone decide whether the week can be confirmed. */
function anaWithoutSchedule(): void
{
    AttendanceSchedule::query()->delete();
}

it('counts a night shift entered after midnight on the night it belongs to, in «Mi semana» and in the panel alike', function (): void {
    AttendanceSchedule::query()->update([
        'shift_type' => ShiftType::Night,
        'minutes_by_weekday' => [1 => 420, 2 => 420, 3 => 420, 4 => 420, 5 => 420, 6 => 420, 7 => 0],
        'starts_by_weekday' => [1 => 1380, 2 => 1380, 3 => 1380, 4 => 1380, 5 => 1380, 6 => 1380, 7 => null],
    ]);
    weekPunch($this->ana, MarkType::Start, '2026-11-03 00:10');
    weekPunch($this->ana, MarkType::End, '2026-11-03 07:00');
    $week = WeekPeriod::ofDate(CarbonImmutable::parse('2026-11-02'), 'America/Mexico_City');

    expect(array_map(fn (array $day): int => count($day['marks']), PersonWeek::of($this->ana->id, 'Ana López', $week, 'acme')['days']))->toBe([2, 0, 0, 0, 0, 0, 0])
        ->and(TeamWeek::withDays([$this->ana->id], $week)[1][$this->ana->id])->toBe([410, 0, 0, 0, 0, 0, 0]);
});

describe('the page', function (): void {
    it('opens with nothing of anybody without a session opened with a key', function (): void {
        $this->get(route('attendance.device.week.show', 'acme'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('attendance/week')
                ->where('company', 'Acme')
                ->where('start', null)
                ->where('optionsUrl', route('attendance.device.week.options', 'acme'))
                ->where('weekUrl', route('attendance.device.week.read', 'acme'))
                ->where('punchUrl', route('attendance.device.punch.show', 'acme'))
                // The company's segment and where the phone delivers its queue: the page counts and delivers the person's marks.
                ->where('slug', 'acme')
                ->where('deliverUrl', route('attendance.device.punch.offline', 'acme'))
                ->where('week', null)
                ->missing('days'));
    });

    it('opens on the week asked for', function (): void {
        $this->get(route('attendance.device.week.show', ['acme', '2026-11-05']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('start', '2026-11-05'));
    });

    it('answers 404 to a date that does not exist and to a company that does not exist', function (): void {
        $this->get('/me/acme/week/2026-02-30')->assertNotFound();
        $this->get('/me/acme/week/ayer')->assertNotFound();
        $this->get(route('attendance.device.week.show', 'nadie'))->assertNotFound();
        $this->postJson(route('attendance.device.week.options', 'nadie'))->assertNotFound();
    });

    it('lives under /me/{slug}: the old addresses under /a/ answer 404 (no customers, no redirect)', function (): void {
        expect(route('attendance.device.week.show', 'acme', absolute: false))->toBe('/me/acme/week');

        $this->get('/a/acme/week')->assertNotFound();
        $this->postJson('/a/acme/week/options')->assertNotFound();
    });

    it('is linked from the screen of Marcar', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('weekUrl', route('attendance.device.week.show', 'acme')));
    });
});

describe('with a session opened with the key', function (): void {
    beforeEach(function (): void {
        anaWithoutSchedule();
        anaWorkedLastWeek();
    });

    it('shows the week asked for with no signature, and keeps who read it to begin its answer', function (): void {
        enteredAs($this->ana->id, EntryVia::Key, $this->device->id);

        $this->get(route('attendance.device.week.show', ['acme', '2026-11-04']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('week', PersonWeek::of($this->ana->id, 'Ana López', WeekPeriod::ofDate(CarbonImmutable::parse('2026-11-02'), 'America/Mexico_City'), 'acme')));

        expect(session('attendance.week.person'))->toMatchArray(['id' => $this->ana->id, 'week' => '2026-11-02']);
    });

    it('is never kept by the browser nor a proxy when it carries the week', function (): void {
        enteredAs($this->ana->id, EntryVia::Key, $this->device->id);

        $this->get(route('attendance.device.week.show', ['acme', '2026-11-02']))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        // A visit of Inertia from another week too.
        $this->get(route('attendance.device.week.show', ['acme', '2026-11-02']), ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia\Inertia::getVersion()])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    });

    it('shows the last week that is over when none is asked for', function (): void {
        enteredAs($this->ana->id, EntryVia::Key, $this->device->id);

        $this->get(route('attendance.device.week.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('week.week.start', '2026-11-02')->where('week.name', 'Ana López'));
    });

    it('still asks for the key to confirm a week it showed: the answer is begun, and only her signature completes it', function (): void {
        enteredAs($this->ana->id, EntryVia::Key, $this->device->id);
        $this->get(route('attendance.device.week.show', ['acme', '2026-11-02']))->assertOk();
        $url = route('attendance.device.week.confirm', ['acme', '2026-11-02']);

        $begun = $this->postJson($url, ['digest' => anaDigest()])->assertOk()->assertJsonStructure(['pending', 'options'])->json();
        expect(WeeklyConfirmation::query()->count())->toBe(0);

        $this->postJson($url, ['pending' => $begun['pending'], 'credential' => $this->phone->get($begun['options'], $this->ana->id)])->assertOk()
            ->assertJsonPath('status', 'confirmed');
    });

    it('begins nothing of the week Ana saw once another person enters in her browser, with a key or a link', function (EntryVia $via): void {
        enteredAs($this->ana->id, EntryVia::Key, $this->device->id);
        $this->get(route('attendance.device.week.show', ['acme', '2026-11-02']))->assertOk();
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

        enteredAs($bob->id, $via, $via === EntryVia::Key ? weekDevice(new SoftAuthenticator, $bob)->id : null);

        $this->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['digest' => anaDigest()])->assertNotFound();
        $this->postJson(route('attendance.device.week.dispute', ['acme', '2026-11-02']), ['digest' => anaDigest(), 'reason' => 'El lunes salí a las 18:00.'])->assertNotFound();
        expect(Signature::query()->count())->toBe(0);
    })->with([EntryVia::Key, EntryVia::RequestedLink]);

    it('begins nothing of the week Ana saw once she leaves with «Salir»', function (): void {
        enteredAs($this->ana->id, EntryVia::Key, $this->device->id);
        $this->get(route('attendance.device.week.show', ['acme', '2026-11-02']))->assertOk();

        $this->post(route('worker.leave', 'acme'))->assertRedirect();

        $this->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['digest' => anaDigest()])->assertNotFound();
        $this->postJson(route('attendance.device.week.dispute', ['acme', '2026-11-02']), ['digest' => anaDigest(), 'reason' => 'El lunes salí a las 18:00.'])->assertNotFound();
        expect(Signature::query()->count())->toBe(0);
    });

    it('shows nothing with a session opened with a link, nor in another company', function (string $case): void {
        $globex = Tenant::factory()->create(['slug' => 'globex']);
        $case === 'link' ? enteredAs($this->ana->id, EntryVia::RequestedLink) : enteredAs($this->ana->id, EntryVia::Key, $this->device->id);

        $this->get(route('attendance.device.week.show', [$case === 'link' ? 'acme' : $globex->slug, '2026-11-02']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('week', null));

        expect(session()->has('attendance.week.person'))->toBeFalse();
    })->with(['link', 'another company']);
});

describe('reading the week', function (): void {
    it('gives the person whose key signed their marks, hours, flags and answer: never a position', function (): void {
        anaWorkedLastWeek();
        $ids = AttendanceMark::query()->orderBy('marked_at')->pluck('id')->all();

        $response = anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('name', 'Ana López')
            ->assertJsonPath('week', ['start' => '2026-11-02', 'end' => '2026-11-08'])
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('answeredAt', null)
            ->assertJsonPath('disputeReason', null)
            ->assertJsonCount(7, 'days')
            ->assertJsonPath('days.0', [
                'date' => '2026-11-02',
                'marks' => [
                    ['id' => $ids[0], 'type' => 'start', 'time' => '09:00', 'clock' => null, 'away' => false, 'nextDay' => false, 'corrected' => false, 'reason' => null, 'evidence' => 'strong', 'offline' => false, 'review' => null, 'reviewNote' => null],
                    ['id' => $ids[1], 'type' => 'break_start', 'time' => '14:00', 'clock' => null, 'away' => false, 'nextDay' => false, 'corrected' => false, 'reason' => null, 'evidence' => 'strong', 'offline' => false, 'review' => null, 'reviewNote' => null],
                    ['id' => $ids[2], 'type' => 'break_end', 'time' => '15:00', 'clock' => null, 'away' => false, 'nextDay' => false, 'corrected' => false, 'reason' => null, 'evidence' => 'strong', 'offline' => false, 'review' => null, 'reviewNote' => null],
                    ['id' => $ids[3], 'type' => 'end', 'time' => '19:00', 'clock' => null, 'away' => false, 'nextDay' => false, 'corrected' => false, 'reason' => null, 'evidence' => 'strong', 'offline' => false, 'review' => null, 'reviewNote' => null],
                ],
                'workedMinutes' => 540, 'scheduledMinutes' => 480, 'restDay' => false, 'lateMinutes' => null, 'missingEnd' => false, 'absence' => null, 'holiday' => false,
                'required' => true, 'uncovered' => false, 'overtimeMinutes' => 60, 'overtimeApproval' => null,
            ])
            ->assertJsonPath('days.1.workedMinutes', 840)
            ->assertJsonPath('days.1.overtimeMinutes', 360)
            // The day on the person's rest day is all worked, none of it overtime (it is paid apart).
            ->assertJsonPath('days.6.overtimeMinutes', 0)
            ->assertJsonPath('days.2', ['date' => '2026-11-04', 'marks' => [], 'workedMinutes' => 0, 'scheduledMinutes' => 480, 'restDay' => false, 'lateMinutes' => null, 'missingEnd' => false, 'absence' => null, 'holiday' => false, 'required' => true, 'uncovered' => true, 'overtimeMinutes' => 0, 'overtimeApproval' => null])
            ->assertJsonPath('days.6.marks.1', ['id' => $ids[7], 'type' => 'end', 'time' => '06:00', 'clock' => null, 'away' => false, 'nextDay' => true, 'corrected' => false, 'reason' => null, 'evidence' => 'strong', 'offline' => false, 'review' => null, 'reviewNote' => null])
            ->assertJsonPath('days.6.restDay', true)
            ->assertJsonPath('summary', [
                'ordinaryMinutes' => 960, 'overtimeMinutes' => 420, 'doubleMinutes' => 420, 'tripleMinutes' => 0, 'restDayMinutes' => 480,
                'flags' => ['day_over_12_hours', 'daily_overtime_over_4'],
            ])
            ->assertJsonPath('digest', anaDigest())
            ->assertJsonPath('days.6.required', false)
            ->assertJsonPath('uncoveredDays', ['2026-11-04', '2026-11-05', '2026-11-06'])
            // Wednesday to Friday are working days of the schedule with no marks: the week cannot be confirmed yet.
            ->assertJsonPath('blocked', 'uncovered_days')
            ->assertJsonPath('confirmUrl', null)
            ->assertJsonPath('disputeUrl', route('attendance.device.week.dispute', ['acme', '2026-11-02']))
            ->assertJsonPath('previousUrl', route('attendance.device.week.show', ['acme', '2026-10-26']))
            ->assertJsonPath('nextUrl', route('attendance.device.week.show', ['acme', '2026-11-09']))
            ->assertHeader('Cache-Control', 'no-store, private');

        expect($response->getContent())->not->toContain('19.4327')->not->toContain('99.1332')->not->toContain('latitude')
            ->not->toContain('accuracy')->not->toContain('zone')->not->toContain('distance')->not->toContain($this->device->id);
    });

    it('still lists the days without cover when the block is off, and then offers the confirmation', function (): void {
        config(['attendance.week.block_uncovered_days' => false]);
        anaWorkedLastWeek();

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('uncoveredDays', ['2026-11-04', '2026-11-05', '2026-11-06'])
            ->assertJsonPath('days.2.uncovered', true)
            ->assertJsonPath('blocked', null)
            ->assertJsonPath('confirmUrl', route('attendance.device.week.confirm', ['acme', '2026-11-02']));
    });

    it('asks nothing of the days without cover when the company has no Vacaciones y permisos: no list, no flag, no block', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
        anaWorkedLastWeek();

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('uncoveredDays', [])
            ->assertJsonPath('days.2.uncovered', false)
            ->assertJsonPath('blocked', null)
            ->assertJsonPath('confirmUrl', route('attendance.device.week.confirm', ['acme', '2026-11-02']));
    });

    it('still blocks the days without cover when the company has Vacaciones y permisos', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance', 'vacations'], CarbonImmutable::now(config('app.display_timezone')));
        anaWorkedLastWeek();

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('uncoveredDays', ['2026-11-04', '2026-11-05', '2026-11-06'])
            ->assertJsonPath('blocked', 'uncovered_days')
            ->assertJsonPath('confirmUrl', null);
    });

    it('covers a holiday and approved vacations, and asks nothing of a person with no schedule', function (): void {
        anaWorkedLastWeek();
        LeaveHoliday::factory()->create(['tenant_id' => $this->tenant->id, 'date' => '2026-11-04']);
        LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => '2026-11-05', 'ends_on' => '2026-11-05', 'working_days' => 1]);

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('uncoveredDays', ['2026-11-06'])
            ->assertJsonPath('days.2.required', false)
            ->assertJsonPath('days.2.uncovered', false)
            ->assertJsonPath('days.3.uncovered', false)
            ->assertJsonPath('blocked', 'uncovered_days');
        anaWithoutSchedule();
        anaReadsWeek(['start' => '2026-11-02'])->assertOk()->assertJsonPath('uncoveredDays', [])->assertJsonPath('days.2.required', false)->assertJsonPath('blocked', null);
    });

    it('marks the holidays of the law always and, with Vacaciones y permisos, also the company\'s (Victor, 2026-12-11)', function (): void {
        // Monday 2 February 2026 is a holiday of the law (LFT art. 74); the company set Wednesday the 4th as one of its own.
        LeaveHoliday::factory()->create(['tenant_id' => $this->tenant->id, 'date' => '2026-02-04']);

        expect(array_column(anaReadsWeek(['start' => '2026-02-02'])->assertOk()->json('days'), 'holiday'))->toBe([true, false, true, false, false, false, false]);

        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

        expect(array_column(anaReadsWeek(['start' => '2026-02-02'])->assertOk()->json('days'), 'holiday'))->toBe([true, false, false, false, false, false, false]);
    });

    it('shows the lateness of the days that have a start time, without touching the hours', function (): void {
        // Monday 9:00 and Tuesday 8:30 against a 10-minute tolerance; the rest of the week has no start time.
        AttendanceSchedule::query()->update(['starts_by_weekday' => [1 => 540, 2 => 540, 3 => 540, 4 => null, 5 => null, 6 => null, 7 => null]]);
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'late_tolerance_minutes' => 10]);
        weekPunch($this->ana, MarkType::Start, '2026-11-02 09:20');
        weekPunch($this->ana, MarkType::End, '2026-11-02 17:20');
        weekPunch($this->ana, MarkType::Start, '2026-11-03 09:10');
        weekPunch($this->ana, MarkType::End, '2026-11-03 17:00');
        weekPunch($this->ana, MarkType::Start, '2026-11-05 11:00');
        weekPunch($this->ana, MarkType::End, '2026-11-05 19:00');

        $late = anaReadsWeek(['start' => '2026-11-02'])->assertOk();
        expect(array_column($late->json('days'), 'lateMinutes'))->toBe([20, 0, null, null, null, null, null])
            ->and(array_column($late->json('days'), 'workedMinutes'))->toBe([480, 470, 0, 480, 0, 0, 0])
            ->and(array_column($late->json('days'), 'scheduledMinutes'))->toBe([480, 480, 480, 480, 480, 0, 0]);
    });

    it('reads the lateness with the tolerance of the person\'s base center, also on a visit to a center with none (criterio 4.1)', function (): void {
        AttendanceSchedule::query()->update(['starts_by_weekday' => [1 => 540, 2 => 540, 3 => null, 4 => null, 5 => null, 6 => null, 7 => null]]);
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'late_tolerance_minutes' => 10, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 20]);
        $visited = WorkCenter::factory()->for($this->tenant)->create();
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $visited->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 0]);
        // Monday 15 minutes late at the base; Tuesday 15 minutes late on a visit, same clock.
        weekPunch($this->ana, MarkType::Start, '2026-11-02 09:15');
        weekPunch($this->ana, MarkType::End, '2026-11-02 17:15');
        foreach ([[MarkType::Start, '2026-11-03 09:15'], [MarkType::End, '2026-11-03 17:15']] as [$type, $local]) {
            AttendanceMark::factory()->create([
                'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'visit_center_id' => $visited->id,
                'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
            ]);
        }

        expect(array_column(anaReadsWeek(['start' => '2026-11-02'])->json('days'), 'lateMinutes'))->toBe([0, 0, null, null, null, null, null]);
    });

    it('never tells the person of the company\'s internal cap of overtime: it is RH\'s, and only warns (criterio 2.3)', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'internal_overtime_cap_hours' => 1]);
        // Monday from 8 to 19: 3 h of overtime, past the cap.
        weekPunch($this->ana, MarkType::Start, '2026-11-02 08:00');
        weekPunch($this->ana, MarkType::End, '2026-11-02 19:00');

        $week = anaReadsWeek(['start' => '2026-11-02']);

        expect($week->json('summary.overtimeMinutes'))->toBe(180)
            ->and($week->getContent())->not->toContain('overInternalCap')->not->toContain('InternalCap')->not->toContain('tope');
    });

    it('holds a rest day to no lateness, whatever start time its weekday has', function (): void {
        AttendanceSchedule::query()->update(['starts_by_weekday' => [1 => 540, 2 => 540, 3 => 540, 4 => 540, 5 => 540, 6 => 540, 7 => 540]]);
        weekPunch($this->ana, MarkType::Start, '2026-11-07 12:00');
        weekPunch($this->ana, MarkType::End, '2026-11-07 14:00');

        $days = anaReadsWeek(['start' => '2026-11-02'])->json('days');

        expect($days[5]['restDay'])->toBeTrue()->and($days[5]['lateMinutes'])->toBeNull();
    });

    it('opens on the last week that is over when none is asked for', function (): void {
        anaReadsWeek()->assertOk()->assertJsonPath('week.start', '2026-11-02');
    });

    it('shows the current week as still open, with nothing to answer and no week after it', function (): void {
        weekPunch($this->ana, MarkType::Start, '2026-11-11 09:00');

        anaReadsWeek(['start' => '2026-11-12'])->assertOk()
            ->assertJsonPath('week.start', '2026-11-09')
            ->assertJsonPath('status', 'open')
            ->assertJsonPath('confirmUrl', null)
            ->assertJsonPath('disputeUrl', null)
            ->assertJsonPath('nextUrl', null)
            // Today's day is still open: not flagged.
            ->assertJsonPath('days.2.missingEnd', false);
    });

    it('flags a past day with no end, and marks a correction as such', function (): void {
        $start = weekPunch($this->ana, MarkType::Start, '2026-11-03 09:20');
        $correction = AttendanceMark::factory()->correcting($start)->create(['marked_at' => CarbonImmutable::parse('2026-11-03 09:00', 'America/Mexico_City')->utc()]);
        weekPunch($this->ana, MarkType::Start, '2026-11-05 09:00');
        weekPunch($this->ana, MarkType::End, '2026-11-05 17:00');

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('days.1.marks', [['id' => $correction->id, 'type' => 'start', 'time' => '09:00', 'clock' => null, 'away' => false, 'nextDay' => false, 'corrected' => true, 'reason' => 'La persona olvidó marcar a tiempo.', 'evidence' => 'corrected', 'offline' => false, 'review' => null, 'reviewNote' => null]])
            ->assertJsonPath('days.1.missingEnd', true)
            ->assertJsonPath('days.3.missingEnd', false);
    });

    it('tells a mark made without a connection and where its review stands, with or without a QR', function (bool $qr): void {
        $pending = OfflineDeliveries::accepted($this->ana, '2026-11-02 09:00', qr: $qr);
        $verified = OfflineDeliveries::accepted($this->ana, '2026-11-03 09:00', qr: $qr);
        MarkReviewFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $verified->mark_id]);
        $incorrect = OfflineDeliveries::accepted($this->ana, '2026-11-04 09:00', qr: $qr);
        MarkReviewFactory::new()->incorrect('Entró a las 9:20.')->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $incorrect->mark_id]);
        $online = weekPunch($this->ana, MarkType::Start, '2026-11-05 09:00');

        $response = anaReadsWeek(['start' => '2026-11-02'])->assertOk();

        $mark = fn (int $day): array => $response->json("days.{$day}.marks.0");
        expect($mark(0))->toMatchArray(['id' => $pending->mark_id, 'offline' => true, 'review' => 'pending', 'reviewNote' => null, 'evidence' => $qr ? 'medium' : 'basic'])
            ->and($mark(1))->toMatchArray(['offline' => true, 'review' => 'verified', 'reviewNote' => null])
            ->and($mark(2))->toMatchArray(['offline' => true, 'review' => 'incorrect', 'reviewNote' => 'Entró a las 9:20.'])
            ->and($mark(3))->toMatchArray(['id' => $online->id, 'offline' => false, 'review' => null, 'reviewNote' => null]);
    })->with(['with a QR' => true, 'without one' => false]);

    it('shows the last decision when RH reviewed a mark twice', function (): void {
        $delivery = OfflineDeliveries::accepted($this->ana, '2026-11-02 09:00');
        MarkReviewFactory::new()->incorrect('Entró a las 9:20.')->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $delivery->mark_id]);
        MarkReviewFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => $delivery->mark_id]);

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()->assertJsonPath('days.0.marks.0.review', 'verified')->assertJsonPath('days.0.marks.0.reviewNote', null);
    });

    it('does not read the reviews of a week with no mark made without a connection', function (): void {
        weekPunch($this->ana, MarkType::Start, '2026-11-02 09:00');
        $reviews = 0;
        DB::listen(function ($query) use (&$reviews): void {
            $reviews += str_contains($query->sql, 'attendance_mark_reviews') ? 1 : 0;
        });

        anaReadsWeek(['start' => '2026-11-02'])->assertOk();

        expect($reviews)->toBe(0);
    });

    it('tells the answer already given, with its moment and the person\'s own reason', function (): void {
        WeeklyConfirmation::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02', 'status' => WeekStatus::Disputed,
            'disputed_at' => CarbonImmutable::parse('2026-11-10 16:30', 'UTC'), 'reason' => 'El martes salí a las 20:00.', 'credential_id' => $this->device->id, 'digest' => anaDigest(),
        ]);

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('status', 'disputed')
            ->assertJsonPath('answeredAt', '2026-11-10 10:30')
            ->assertJsonPath('disputeReason', 'El martes salí a las 20:00.')
            ->assertJsonPath('confirmUrl', null)
            ->assertJsonPath('disputeUrl', null);
    });

    it('refuses a start that is not a date', function (): void {
        anaReadsWeek(['start' => '2026-02-30'])->assertUnprocessable()->assertJsonValidationErrors('start');
    });
});

/** Ana's days of last week by `[start, end]` local times of each date; a null end leaves the day with no end. */
function weekWorked(array $days): void
{
    foreach ($days as $date => [$start, $end]) {
        weekPunch(test()->ana, MarkType::Start, "{$date} {$start}");
        if ($end !== null) {
            weekPunch(test()->ana, MarkType::End, "{$date} {$end}");
        }
    }
}

/** A decision of RH on a day of Ana, with the minutes it decided. */
function weekDecided(string $date, int $minutes, OvertimeVerdict $verdict, string $reason): void
{
    OvertimeDecisionFactory::new()->create([
        'tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'date' => $date, 'minutes' => $minutes,
        'decision' => $verdict, 'reason' => $reason, 'decided_by' => memberOf(test()->tenant, TenantRole::Hr)->id,
    ]);
}

describe('the authorization of overtime (criterio 2.10)', function (): void {
    it('tells on each day with overtime where its authorization stands and the reason of RH\'s decision, nothing on the rest', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
        // Monday 3 h of overtime, Tuesday 1 h, Wednesday with no end, Thursday the agreed 8 h, Saturday a rest day worked.
        weekWorked(['2026-11-02' => ['08:00', '19:00'], '2026-11-03' => ['08:00', '17:00'], '2026-11-04' => ['08:00', null], '2026-11-05' => ['08:00', '16:00'], '2026-11-07' => ['10:00', '14:00']]);
        weekDecided('2026-11-02', 180, OvertimeVerdict::NotAuthorized, 'No había pedido de trabajo después de las 18:00.');
        // Decided at minutes the day no longer has: it waits again.
        weekDecided('2026-11-03', 90, OvertimeVerdict::Authorized, 'Cierre de inventario.');

        $days = anaReadsWeek(['start' => '2026-11-02'])->assertOk()->json('days');

        expect(array_column($days, 'overtimeApproval'))->toBe([
            ['status' => 'not_authorized', 'reason' => 'No había pedido de trabajo después de las 18:00.'],
            ['status' => 'pending', 'reason' => null],
            null, null, null, null, null,
        ])->and(array_column($days, 'overtimeMinutes'))->toBe([180, 60, 0, 0, 0, 0, 0]);
    });

    it('tells the authorization only when the person\'s base center asks it', function (bool $company, ?bool $center, bool $asked): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => $company, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'overtime_requires_authorization' => $center]);
        weekWorked(['2026-11-02' => ['08:00', '19:00']]);

        $monday = anaReadsWeek(['start' => '2026-11-02'])->json('days.0');

        expect($monday)->toHaveKey('overtimeApproval')
            ->and($monday['overtimeApproval'])->toBe($asked ? ['status' => 'pending', 'reason' => null] : null);
    })->with([
        'the company asks it' => [true, null, true],
        'the company asks it but not her center' => [true, false, false],
        'her center asks it' => [false, true, true],
        'nobody asks it' => [false, null, false],
    ]);

    it('has nothing to decide of the day still open, however long it already is', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
        // This week: Monday 3 h of overtime; today, Wednesday, 9 h 30 from 00:30 and open again since 11:00.
        weekWorked(['2026-11-09' => ['08:00', '19:00'], '2026-11-11' => ['00:30', '10:00']]);
        weekPunch($this->ana, MarkType::Start, '2026-11-11 11:00');

        $days = anaReadsWeek(['start' => '2026-11-09'])->assertOk()->json('days');

        expect($days[0]['overtimeApproval'])->toBe(['status' => 'pending', 'reason' => null])
            ->and($days[2]['overtimeMinutes'])->toBeGreaterThan(0)
            ->and($days[2]['overtimeApproval'])->toBeNull();
    });

    it('does not reopen a confirmed week nor change its version when RH decides: the authorization is not of what was marked', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
        weekWorked(['2026-11-02' => ['08:00', '19:00'], '2026-11-03' => ['08:00', '16:00'], '2026-11-04' => ['08:00', '16:00'], '2026-11-05' => ['08:00', '16:00'], '2026-11-06' => ['08:00', '16:00']]);
        anaAnswers('confirm')->assertOk()->assertJsonPath('status', 'confirmed');
        $digest = anaDigest();

        resolve(DecideOvertime::class)->handle([['employee_id' => $this->ana->id, 'date' => '2026-11-02', 'minutes' => 180]], OvertimeVerdict::NotAuthorized, 'No se pidió.', memberOf($this->tenant, TenantRole::Hr)->id);

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('digest', $digest)
            ->assertJsonPath('days.0.overtimeApproval', ['status' => 'not_authorized', 'reason' => 'No se pidió.']);
        expect(WeeklyConfirmation::query()->sole()->status)->toBe(WeekStatus::Confirmed);
    });
});

describe('tickets', function (): void {
    it('brings tickets and context with the week read, with a refusal and with an answer, and none with a signature that does not verify', function (): void {
        $shape = ['tickets' => [['ticket', 'issuedAt']], 'context' => ['tenantId', 'employeeId', 'centerId', 'agreementVersion', 'rpId', 'offline', 'qrTypes']];
        anaWorkedLastWeek();

        anaReadsWeek()->assertOk()->assertJsonStructure($shape);
        // A refusal after her key signed: the week changed between beginning the acta and signing it.
        $session = weekSession();
        weekSigned($this->phone, $this->ana->id, route('attendance.device.week.read', 'acme'), [], $session);
        $begun = anaBegins('dispute', '2026-11-02', ['reason' => 'Los otros días también trabajé.'], $session)->assertOk();
        weekPunch($this->ana, MarkType::Start, '2026-11-04 09:00');
        $this->withCredentials()->withCookie(config()->string('session.cookie'), $session)->postJson(route('attendance.device.week.dispute', ['acme', '2026-11-02']), ['pending' => $begun->json('pending'), 'credential' => $this->phone->get($begun->json('options'), $this->ana->id)])
            ->assertUnprocessable()->assertJsonPath('reason', 'week_changed')->assertJsonStructure($shape);
        anaAnswers('dispute', body: ['reason' => 'Los otros días también trabajé.'])->assertOk()->assertJsonStructure($shape);
        // The beginning of an acta carries none: no key signed it.
        expect(anaBegins('confirm', '2026-11-02', [], $session)->json())->not->toHaveKey('tickets');
        $notTheSession = 'not-the-session';
        expect(weekSigned($this->phone, $this->ana->id, route('attendance.device.week.read', 'acme'), [], $notTheSession)->json())->not->toHaveKey('tickets');
    });
});

describe('answering', function (): void {
    it('confirms the week with its own signature and gives the week back confirmed', function (): void {
        anaWithoutSchedule();
        anaWorkedLastWeek();

        anaAnswers('confirm')->assertOk()
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('answeredAt', '2026-11-11 12:00')
            ->assertJsonPath('confirmUrl', null)
            ->assertJsonPath('disputeUrl', route('attendance.device.week.dispute', ['acme', '2026-11-02']));

        // Signed with her key, the answer is its acta (spec «Firma por documento» §8): the row names the acta, not the key.
        $acta = Signature::query()->sole();
        expect(WeeklyConfirmation::query()->sole())->status->toBe(WeekStatus::Confirmed)->credential_id->toBeNull()->signature_id->toBe($acta->id)->digest->toBe(anaDigest())
            ->and($acta)->kind->toBe('attendance.week')->reference->toBe('2026-11-02')->signer_employee_id->toBe($this->ana->id)->stroke->toBeNull();
    });

    it('disputes the week with a reason', function (): void {
        anaAnswers('dispute', body: ['reason' => 'El martes salí a las 20:00.'])->assertOk()
            ->assertJsonPath('status', 'disputed')
            ->assertJsonPath('disputeReason', 'El martes salí a las 20:00.');
    });

    it('asks for the reason of a dispute, in Spanish', function (array $body): void {
        anaAnswers('dispute', body: $body)->assertJsonValidationErrors(['reason' => 'motivo']);
        expect(WeeklyConfirmation::query()->count())->toBe(0);
    })->with(['none' => [[]], 'too short' => [['reason' => 'No es así']], 'too long' => [['reason' => str_repeat('a', 1001)]]]);

    it('rejects the current week', function (string $answer): void {
        anaAnswers($answer, '2026-11-09', ['reason' => 'El martes salí a las 20:00.'])->assertUnprocessable()->assertExactJson(['reason' => 'week_not_over']);
        expect(WeeklyConfirmation::query()->count())->toBe(0);
    })->with(['confirm', 'dispute']);

    it('offers no confirmation, and rejects one, while the last night of the week is still open', function (): void {
        anaWithoutSchedule();
        weekPunch($this->ana, MarkType::Start, '2026-11-08 22:00');
        $this->travelTo(CarbonImmutable::parse('2026-11-09 00:30', 'America/Mexico_City'));

        anaReadsWeek(['start' => '2026-11-02'])->assertOk()
            ->assertJsonPath('blocked', 'day_open')
            ->assertJsonPath('confirmUrl', null)
            ->assertJsonPath('disputeUrl', route('attendance.device.week.dispute', ['acme', '2026-11-02']));
        anaAnswers('confirm')->assertUnprocessable()->assertExactJson(['reason' => 'day_open']);

        weekPunch($this->ana, MarkType::End, '2026-11-09 06:00');
        $this->travelTo(CarbonImmutable::parse('2026-11-09 06:05', 'America/Mexico_City'));
        anaAnswers('confirm')->assertOk()->assertJsonPath('status', 'confirmed');
    });

    it('offers no confirmation of a week with days without cover, rejects one with the week as it is, and lets the person dispute it', function (): void {
        anaWorkedLastWeek();

        anaAnswers('confirm')->assertUnprocessable()
            ->assertJsonPath('reason', 'uncovered_days')
            ->assertJsonPath('week.uncoveredDays', ['2026-11-04', '2026-11-05', '2026-11-06'])
            ->assertJsonPath('week.blocked', 'uncovered_days')
            ->assertJsonPath('week.days.2.uncovered', true);
        anaAnswers('dispute', body: ['reason' => 'Los otros días también trabajé.'])->assertOk()->assertJsonPath('status', 'disputed');
        expect(WeeklyConfirmation::query()->sole()->status)->toBe(WeekStatus::Disputed);
    });

    it('confirms a week with days without cover when the company has no Vacaciones y permisos', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));
        anaWorkedLastWeek();

        anaAnswers('confirm')->assertOk()->assertJsonPath('status', 'confirmed');
    });

    it('offers no confirmation of a week with no marks, and rejects one, while letting the person dispute it', function (): void {
        anaReadsWeek()->assertOk()->assertJsonPath('blocked', 'no_marks')->assertJsonPath('confirmUrl', null);
        anaAnswers('confirm')->assertUnprocessable()->assertExactJson(['reason' => 'no_marks']);
        anaAnswers('dispute', body: ['reason' => 'Faltan mis marcas del lunes y del martes.'])->assertOk()->assertJsonPath('status', 'disputed');
    });

    it('rejects an answer on a version of the week that changed since it was read, giving the week as it is now', function (string $answer): void {
        anaWithoutSchedule();
        anaWorkedLastWeek();
        $seen = anaDigest();
        $end = AttendanceMark::query()->where('type', MarkType::End)->orderBy('marked_at')->firstOrFail();
        $correction = AttendanceMark::factory()->correcting($end)->create(['marked_at' => CarbonImmutable::parse('2026-11-02 18:00', 'America/Mexico_City')->utc()]);

        anaAnswers($answer, body: ['digest' => $seen, 'reason' => 'El martes salí a las 20:00.'])->assertUnprocessable()
            ->assertJsonPath('reason', 'week_changed')
            ->assertJsonPath('week.digest', anaDigest())
            ->assertJsonPath('week.days.0.marks.3', ['id' => $correction->id, 'type' => 'end', 'time' => '18:00', 'clock' => null, 'away' => false, 'nextDay' => false, 'corrected' => true, 'reason' => 'La persona olvidó marcar a tiempo.', 'evidence' => 'corrected', 'offline' => false, 'review' => null, 'reviewNote' => null]);

        expect(WeeklyConfirmation::query()->count())->toBe(0);
    })->with(['confirm', 'dispute']);

    it('asks for the digest of the week read with every answer, in Spanish', function (string $answer): void {
        anaAnswers($answer, body: ['digest' => null, 'reason' => 'El martes salí a las 20:00.'])->assertJsonValidationErrors(['digest' => 'versión de la semana']);
        anaAnswers($answer, body: ['digest' => 'abc', 'reason' => 'El martes salí a las 20:00.'])->assertJsonValidationErrors('digest');
    })->with(['confirm', 'dispute']);

    it('rejects confirming over a dispute', function (): void {
        anaAnswers('dispute', body: ['reason' => 'El martes salí a las 20:00.'])->assertOk();

        anaAnswers('confirm')->assertUnprocessable()->assertExactJson(['reason' => 'week_disputed']);
    });

    it('answers 404 to a signature replayed, and confirms once', function (): void {
        anaWithoutSchedule();
        anaWorkedLastWeek();
        $cookie = config()->string('session.cookie');
        $session = weekSession();
        $options = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.options', 'acme'))->json();
        $credential = $this->phone->get($options, $this->ana->id);

        $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.read', 'acme'), ['credential' => $credential])->assertOk();
        $begun = anaBegins('confirm', '2026-11-02', [], $session)->assertOk();
        $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['pending' => $begun->json('pending'), 'credential' => $credential])->assertNotFound();

        expect(WeeklyConfirmation::query()->count())->toBe(0);
    });

    it('answers 404 to a signature of a challenge given to mark, not to the week', function (): void {
        anaWithoutSchedule();
        anaWorkedLastWeek();
        $cookie = config()->string('session.cookie');
        $session = weekSession();
        weekSigned($this->phone, $this->ana->id, route('attendance.device.week.read', 'acme'), [], $session);
        $begun = anaBegins('confirm', '2026-11-02', [], $session)->assertOk();
        $options = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.punch.options', 'acme'))->json();

        $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['pending' => $begun->json('pending'), 'credential' => $this->phone->get($options, $this->ana->id)])
            ->assertNotFound();
        expect(WeeklyConfirmation::query()->count())->toBe(0);
    });

    it('answers 404 to a week that is not a date', function (): void {
        anaAnswers('confirm', '2026-13-01', ['digest' => str_repeat('a', 64)])->assertNotFound();
    });
});

describe('who reads and answers', function (): void {
    it('answers the same 404 to a revoked device and to a person who left', function (string $how): void {
        $how === 'revoked' ? resolve(RevokeCredential::class)->handle($this->device->id) : $this->ana->update(['deactivated_at' => now()]);

        anaReadsWeek()->assertNotFound();
        anaAnswers('confirm')->assertNotFound();
        expect(WeeklyConfirmation::query()->count())->toBe(0);
    })->with(['revoked', 'left']);

    it('answers the same 404 to a key nobody linked', function (): void {
        weekSigned(new SoftAuthenticator, $this->ana->id, route('attendance.device.week.read', 'acme'))->assertNotFound();
    });

    it('answers 404 to a key of another company: B cannot read or confirm its week through A, nor A through B', function (): void {
        $globex = Tenant::factory()->create(['slug' => 'globex']);
        $bob = EmployeeFactory::new()->create(['tenant_id' => $globex->id]);
        $bobPhone = new SoftAuthenticator;
        weekDevice($bobPhone, $bob);
        workIn($this->tenant);

        $session = weekSession();
        weekSigned($bobPhone, $bob->id, route('attendance.device.week.read', 'acme'), [], $session)->assertNotFound();
        $this->withCredentials()->withCookie(config()->string('session.cookie'), $session)->postJson(route('attendance.device.week.confirm', ['acme', '2026-11-02']), ['digest' => anaDigest()])->assertNotFound();
        $elsewhere = weekSession('globex');
        weekSigned($this->phone, $this->ana->id, route('attendance.device.week.read', 'globex'), [], $elsewhere, 'globex')->assertNotFound();
        $this->withCredentials()->withCookie(config()->string('session.cookie'), $elsewhere)->postJson(route('attendance.device.week.confirm', ['globex', '2026-11-02']), ['digest' => anaDigest()])->assertNotFound();

        expect(WeeklyConfirmation::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('logs a signature that did not verify with the company and the request only', function (): void {
        Log::spy();
        resolve(RevokeCredential::class)->handle($this->device->id);

        anaAnswers('confirm')->assertNotFound();

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $event, array $context): bool => $event === 'attendance.week_unverified'
            && array_keys($context) === ['tenant_id', 'request_id'] && $context['tenant_id'] === $this->tenant->id);
    });

    it('gives options bound to nobody and never cached', function (): void {
        $response = $this->postJson(route('attendance.device.week.options', 'acme'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        expect($response->json('userVerification'))->toBe('required')->and($response->json('allowCredentials') ?? [])->toBe([]);
    });
});

describe('throttling', function (): void {
    it('has its own limiter: generous per address and per key', function (): void {
        $request = Request::create(route('attendance.device.week.read', 'acme'), 'POST', ['credential' => ['id' => 'abc']]);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        $limits = RateLimiter::limiter('attendance-week')?->__invoke($request);

        expect(Route::getRoutes()->getByName('attendance.device.week.read')?->gatherMiddleware())->toContain('throttle:attendance-week')
            ->and($limits)->toHaveCount(2)
            ->and($limits[0])->maxAttempts->toBe(300)->key->toBe('attendance-week-ip:'.$request->ip())
            ->and($limits[1])->maxAttempts->toBe(30)->key->toBe('attendance-week-key:'.hash('sha256', 'abc'));
    });
});

it('opens the person\'s session by key when they read their week with it, and logs it', function (): void {
    Log::spy();

    anaReadsWeek()->assertOk();

    expect(resolve(WorkerSignIn::class)->withKey()?->employeeId)->toBe($this->ana->id);
    Log::shouldHaveReceived('info')->with('worker_access.entered', ['employee_id' => $this->ana->id, 'via' => 'key', 'key_id' => $this->device->id]);
});

it('begins the acta of the week read for whoever has a session by key, past the minutes the reading alone is kept', function (): void {
    anaWithoutSchedule();
    anaWorkedLastWeek();
    $session = weekSession();
    weekSigned($this->phone, $this->ana->id, route('attendance.device.week.read', 'acme'), ['start' => '2026-11-02'], $session)->assertOk();

    $this->travel(config()->integer('attendance.punch.remember_minutes') + 1)->minutes();

    $url = route('attendance.device.week.confirm', ['acme', '2026-11-02']);
    $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $bobPhone = new SoftAuthenticator;
    weekDevice($bobPhone, $bob);
    // Only her key completes it: another person's key is a 404 that keeps nothing.
    $begun = anaBegins('confirm', '2026-11-02', [], $session)->assertOk()->assertJsonStructure(['pending', 'options'])->json();
    $this->withCredentials()->withCookie(config()->string('session.cookie'), $session)->postJson($url, ['pending' => $begun['pending'], 'credential' => $bobPhone->get($begun['options'], $bob->id)])->assertNotFound();
    expect(WeeklyConfirmation::query()->count())->toBe(0);
    $begun = anaBegins('confirm', '2026-11-02', [], $session)->assertOk()->json();
    $this->withCredentials()->withCookie(config()->string('session.cookie'), $session)->postJson($url, ['pending' => $begun['pending'], 'credential' => $this->phone->get($begun['options'], $this->ana->id)])
        ->assertOk()->assertJsonPath('status', 'confirmed');
    // Only the week read: any other is a 404, session or not.
    anaBegins('confirm', '2026-10-26', ['digest' => anaDigest('2026-10-26')], $session)->assertNotFound();
});

it('begins nothing once the session by key ended and the minutes the reading is kept are over', function (): void {
    anaWithoutSchedule();
    anaWorkedLastWeek();
    $session = weekSession();
    weekSigned($this->phone, $this->ana->id, route('attendance.device.week.read', 'acme'), ['start' => '2026-11-02'], $session)->assertOk();

    $this->travel(max(config()->integer('worker_access.session.idle_minutes'), config()->integer('attendance.punch.remember_minutes')) + 1)->minutes();

    anaBegins('confirm', '2026-11-02', [], $session)->assertNotFound();
    expect(Signature::query()->count())->toBe(0);
});

it('opens no session for a reading whose signature does not verify', function (): void {
    weekSigned(new SoftAuthenticator, $this->ana->id, route('attendance.device.week.read', 'acme'))->assertNotFound();

    expect(session()->has('worker'))->toBeFalse();
});

describe('the portal\'s bar on Mi semana', function (): void {
    it('gives the person of the session the bar with what waits in their tools', function (EntryVia $via): void {
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-10-26']);
        enteredAs($this->ana->id, $via, $via === EntryVia::Key ? $this->device->id : null);

        $this->get(route('attendance.device.week.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('frame.links.weekUrl', route('attendance.device.week.show', 'acme'))
            ->where('frame.links.homeUrl', route('attendance.device.punch.show', 'acme'))
            // Ana has not signed the agreement here: it waits too.
            ->where('frame.sections.0.key', 'agreement')
            ->where('frame.sections.1.key', 'attendance')
            ->where('frame.pending', 2));
    })->with([EntryVia::Key, EntryVia::IssuedLink]);

    it('gives a phone that only remembers the person the addresses of the bar, and one that knows nobody none', function (): void {
        $this->get(route('attendance.device.week.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('frame', null));

        $known = anaReadsWeek()->assertOk()->getCookie(App\Modules\WorkerAccess\Support\KnownPerson::COOKIE)?->getValue() ?? throw new LogicException;
        $this->travel(31)->minutes();
        $this->flushSession();

        $this->withCookie(App\Modules\WorkerAccess\Support\KnownPerson::COOKIE, $known)->get(route('attendance.device.week.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('frame', ['links' => [
                'homeUrl' => route('attendance.device.punch.show', 'acme'),
                'weekUrl' => route('attendance.device.week.show', 'acme'),
                'pendingUrl' => route('worker.pending', 'acme'),
                'accountUrl' => route('worker.account', 'acme'),
            ]]));
    });
});
