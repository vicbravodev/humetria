<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Http\Controllers\MarkController;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\MarkTaking;
use App\Modules\Attendance\Support\PunchDay;
use App\Modules\Attendance\Support\PunchWorkerDay;
use App\Modules\Attendance\Support\QrToken;
use App\Modules\Organization\Enums\StaffGroup;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Actions\RevokeCredential;
use App\Modules\WorkerAccess\Contracts\WorkerSignIn;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Enums\EntryVia;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\KnownPerson;
use App\Modules\WorkerAccess\Support\WebAuthnCeremony;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\OfflineTickets;
use Tests\Support\PortalSigning;
use Tests\Support\SoftAuthenticator;

mutates(MarkController::class, MarkTaking::class, PunchDay::class);

/** Inside the plant's 50 m zone (about 11 m north of its center), and about 111 m north of it, outside. */
const PUNCH_INSIDE = ['lat' => 19.4327, 'lng' => -99.1332, 'accuracy' => 12];
const PUNCH_OUTSIDE = ['lat' => 19.4336, 'lng' => -99.1332, 'accuracy' => 12];

/** Inside the 50 m zone of the offices in Tijuana that a person may also mark in. */
const VISIT_INSIDE = ['lat' => 32.5150, 'lng' => -117.0382, 'accuracy' => 12];

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    // Monday 9 November 2026, 09:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-09 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->zone = AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $this->phone = new SoftAuthenticator;
    $this->device = punchDevice($this->phone, $this->ana);
});

/** The phone's key, linked to `$person` in their company, who accepted the current agreement with it unless told otherwise. */
function punchDevice(SoftAuthenticator $phone, Employee $person, bool $accepted = true): WorkerCredential
{
    workIn(Tenant::query()->findOrFail($person->tenant_id));
    $ceremony = resolve(WebAuthnCeremony::class);
    $credential = $ceremony->verifyRegistration($person->id, $phone->create($ceremony->registrationOptions($person->id, 'Ana')));

    $device = WorkerCredential::factory()->create([
        'tenant_id' => $person->tenant_id,
        'employee_id' => $person->id,
        'credential_id' => $credential->credentialId,
        'public_key' => $credential->publicKey,
    ]);

    if ($accepted) {
        agreementAccepted($person->id, $device->id);
    }

    return $device;
}

/** The session the page of Marcar opens, as the browser keeps it in its cookie. */
function punchSession(string $slug = 'acme'): string
{
    return test()->get(route('attendance.device.punch.show', $slug))->assertOk()->getCookie(config()->string('session.cookie'))?->getValue()
        ?? throw new LogicException('The page opened no session.');
}

/** The center's code on screen right now. */
function punchQr(string $tenantId, string $workCenterId): string
{
    return QrToken::issue($tenantId, $workCenterId, CarbonImmutable::now());
}

/**
 * The phone marks as the page does: options for its session, the key signs (with `$userHandle`), and the mark is sent
 * with `$body`. A mark whose signature verifies opens the person's session with a new id: like the browser, `$session` then
 * follows the cookie the answer sets.
 *
 * @param  array<string, mixed>  $body
 */
function punchWith(SoftAuthenticator $phone, string $userHandle, array $body, ?string &$session = null, string $slug = 'acme'): TestResponse
{
    $cookie = config()->string('session.cookie');
    $session ??= punchSession($slug);
    $options = test()->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.punch.options', $slug))->assertOk()->json();

    $response = test()->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.punch.store', $slug), [
        'mark_type' => 'start',
        'credential' => $phone->get($options, $userHandle),
        ...$body,
    ]);
    $session = $response->getCookie($cookie)?->getValue() ?? $session;

    return $response;
}

/**
 * Begins signing `$version` of the agreement as the page does, in a session where Marcar remembers the person: the stroke and
 * the version read.
 */
function beginAgreement(int $version, string $session): TestResponse
{
    return test()->withCredentials()->withCookie(config()->string('session.cookie'), $session)
        ->postJson(route('attendance.device.agreement.options', 'acme'), ['stroke' => PortalSigning::STROKE, 'version' => $version]);
}

/**
 * The phone signs `$version` of the agreement apart, as the page does: Marcar remembers the person in `$session` (one mark
 * refused, by default), the stroke begins it, and the key signs the acta's challenge (with `$userHandle`).
 */
function acceptWith(SoftAuthenticator $phone, string $userHandle, int $version, ?string $session = null): TestResponse
{
    $cookie = config()->string('session.cookie');

    if ($session === null) {
        $session = punchSession();
        punchWith($phone, $userHandle, ['q' => punchQr(test()->tenant->id, test()->plant->id), ...PUNCH_INSIDE], $session);
    }

    $begun = beginAgreement($version, $session)->assertHeader('Cache-Control', 'no-store, private');

    // Already accepted, or a version that is not the current one: the answer of the first step.
    if (! is_array($begun->json('options'))) {
        return $begun;
    }

    return test()->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.agreement.accept', 'acme'), [
        'pending' => $begun->json('pending'),
        'credential' => $phone->get($begun->json('options'), $userHandle),
    ]);
}

/**
 * Ana marks on site with the plant's code, inside the zone, unless told otherwise.
 *
 * @param  array<string, mixed>  $body
 */
function anaPunches(array $body = [], ?string &$session = null): TestResponse
{
    return punchWith(test()->phone, test()->ana->id, ['q' => punchQr(test()->tenant->id, test()->plant->id), ...PUNCH_INSIDE, ...$body], $session);
}

describe('the page', function (): void {
    it('lives under /me/{slug}, with no screen of its own at /a/{slug}', function (): void {
        expect(route('attendance.device.punch.show', 'acme', absolute: false))->toBe('/me/acme/punch')
            ->and(route('attendance.device.punch.options', 'acme', absolute: false))->toBe('/me/acme/punch/options')
            ->and(Route::has('attendance.device.punch.home'))->toBeFalse();

        $this->get('/a/acme')->assertNotFound();
        $this->get('/a/acme/punch')->assertNotFound();
        $this->postJson('/a/acme/punch/options')->assertNotFound();
    });

    it('gives the screen where to accept the agreement', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('attendance/punch')
                ->where('agreementOptionsUrl', route('attendance.device.agreement.options', 'acme'))
                ->where('agreementUrl', route('attendance.device.agreement.accept', 'acme')));
    });

    it('gives the page its slug and the tickets url', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('attendance/punch')
                ->where('slug', 'acme')
                ->where('ticketsUrl', route('attendance.device.tickets', 'acme')));
    });

    it('gives the page the delivery url', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('attendance/punch')
                ->where('deliverUrl', route('attendance.device.punch.offline', 'acme')));
    });

    it('brings tickets and context with a mark and with a refusal, and none with a signature that does not verify', function (): void {
        $shape = ['tickets' => [['ticket', 'issuedAt']], 'context' => ['tenantId', 'employeeId', 'centerId', 'agreementVersion', 'rpId', 'offline', 'qrTypes']];

        $marked = anaPunches()->assertOk()->assertJsonStructure($shape);
        $refused = anaPunches(PUNCH_OUTSIDE)->assertUnprocessable()->assertJsonStructure($shape);
        $stranger = punchWith(new SoftAuthenticator, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE])->assertNotFound();

        expect($marked->json('tickets'))->toHaveCount(8)
            ->and($marked->json('context'))->toMatchArray(['tenantId' => $this->tenant->id, 'employeeId' => $this->ana->id, 'centerId' => $this->plant->id, 'agreementVersion' => 1])
            ->and($refused->json('reason'))->toBe('outside_zone')
            ->and($refused->json('context.employeeId'))->toBe($this->ana->id)
            ->and($stranger->json())->not->toHaveKey('tickets');
    });

    it('accepts the QR code in its new format: the window and the HMAC', function (): void {
        $code = punchQr($this->tenant->id, $this->plant->id);

        expect($code)->toMatch('/^\d+\.[0-9a-f]{64}$/');
        $this->get(route('attendance.device.punch.show', ['acme', 'q' => $code]))->assertInertia(fn (AssertableInertia $page) => $page->where('qr', $code));
        anaPunches(['q' => $code])->assertOk();
        expect(AttendanceMark::query()->sole()->method)->toBe(MarkMethod::QrAndGeofence);
    });

    it('opens for a device that has not marked here yet, asking for the location only when marking', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('attendance/punch')
                ->where('company', 'Acme')
                ->where('qr', null)
                ->where('person', null)
                ->missing('askLocation')
                ->where('optionsUrl', route('attendance.device.punch.options', 'acme'))
                ->where('punchUrl', route('attendance.device.punch.store', 'acme'))
                ->where('forgetUrl', route('attendance.device.punch.forget', 'acme')));
    });

    it('tells a person without a key where to add one: their entrance, with a session; the first comes from RH', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('enterUrl', route('worker.home', 'acme')));
    });

    it('offers a phone that knows nobody to identify with today\'s entrance with the key, and nobody else\'s data (spec 4)', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', null)
                ->where('today', null)
                ->where('frame', null)
                ->where('identify', ['optionsUrl' => route('worker.enter.options', 'acme'), 'enterUrl' => route('worker.enter', 'acme')]));
    });

    it('offers no identifying to a phone that knows the person', function (): void {
        $session = punchSession();
        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertOk();

        $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person.name', 'Ana López')->where('identify', null));
    });

    it('greets the person who identifies after «¿No es usted?», with the code the page opened with', function (): void {
        $cookie = config()->string('session.cookie');
        $session = punchSession();
        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertOk();
        $this->withCookie($cookie, $session)->post(route('attendance.device.punch.forget', 'acme'));
        $session = $this->withCookie($cookie, $session)->get(route('attendance.device.punch.show', 'acme'))->getCookie($cookie)?->getValue() ?? $session;

        $options = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('worker.enter.options', 'acme'))->assertOk()->json();
        $entered = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('worker.enter', 'acme'), ['credential' => $this->phone->get($options, $this->ana->id)])->assertOk();
        $session = $entered->getCookie($cookie)?->getValue() ?? $session;
        $code = punchQr($this->tenant->id, $this->plant->id);

        $this->withCookie($cookie, $session)->get(route('attendance.device.punch.show', ['acme', 'q' => $code]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person.name', 'Ana López')->where('qr', $code)->where('identify', null));
    });

    it('opens from the QR of the center\'s screen carrying its code', function (): void {
        $this->get(route('attendance.device.punch.show', ['acme', 'q' => 'abc123']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('attendance/punch')->where('qr', 'abc123'));
    });

    it('drops a code that cannot be one', function (): void {
        $this->get(route('attendance.device.punch.show', ['acme', 'q' => str_repeat('a', 200)]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('qr', null));
        $this->get('/me/acme/punch?q[]=x')->assertInertia(fn (AssertableInertia $page) => $page->where('qr', null));
    });

    it('lets the person\'s pages read the camera and the position, from their own origin only (Permissions-Policy)', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self), payment=(), usb=()');
        $this->get(route('attendance.device.punch.show', ['acme', 'q' => 'abc']))
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self), payment=(), usb=()');
        $this->get(route('login'))->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    });

    it('says how the person who marked here works: remote asks for no code nor zone, on site as it was, nobody known says nothing', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('mode', null));

        $session = punchSession();
        anaPunches([], $session)->assertOk();
        $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'onsite'));

        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote]);
        $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'remote'));
    });

    it('says which marks ask for the code, so the page offers the reader only where it is needed (criterios 4.2.1)', function (): void {
        $show = fn (string $session) => $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'));
        // Nobody known: the company's policy, taking that its center has zones (a center without them asks the server's `qr_required`).
        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', ['start', 'end']));

        $session = punchSession();
        anaPunches([], $session)->assertOk();
        $show($session)->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', ['start', 'end']));

        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'require_qr_breaks' => true]);
        $show($session)->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', ['start', 'break_start', 'break_end', 'end']));

        AttendancePolicy::query()->update(['require_qr_breaks' => false, 'require_qr_onsite' => false]);
        $show($session)->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', []));

        $this->ana->update(['work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id]);
        $show($session)->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', ['start', 'break_start', 'break_end', 'end']));

        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote]);
        $show($session)->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', []));
    });

    it('says how the person works from their portal\'s session when nobody marked here yet, in their center\'s zone', function (): void {
        $this->plant->update(['timezone' => 'America/Tijuana']);
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote]);
        enteredAs($this->ana->id);

        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'remote')->where('timezone', 'America/Tijuana')->where('person', ['name' => 'Ana López', 'next' => ['start']]));
    });

    it('greets the person of the portal\'s session with their next step, so an installed app opens on what they do now (never their marks)', function (): void {
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_id' => $this->ana->id, 'type' => MarkType::Start]);
        enteredAs($this->ana->id);

        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('person', ['name' => 'Ana López', 'next' => ['break_start', 'end']])
                ->missing('person.marks'));
    });

    it('greets the person whose end was forgotten 16 hours ago or more with a new start only, and their day with it', function (): void {
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_id' => $this->ana->id, 'type' => MarkType::Start, 'marked_at' => now()->subHours(16)]);
        enteredAs($this->ana->id);

        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', ['name' => 'Ana López', 'next' => ['start']]));
        expect(resolve(PunchWorkerDay::class)->of(new WorkerIdentity($this->tenant->id, $this->ana->id, 'Acme', 'Ana López'))?->next)->toBe(['start'])
            ->and(resolve(PunchWorkerDay::class)->of(new WorkerIdentity($this->tenant->id, $this->ana->id, 'Acme', 'Ana López'))?->marks)->toBe([]);
    });

    it('stops greeting the person of the portal\'s session when they say it is not them, until someone marks in this browser', function (): void {
        enteredAs($this->ana->id);
        $session = punchSession();
        // The mark opens the session with a new id: the page follows it, as the browser does.
        $show = function () use (&$session) {
            return $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'));
        };

        $show()->assertInertia(fn (AssertableInertia $page) => $page->where('person.name', 'Ana López'));

        $this->withCookie(config()->string('session.cookie'), $session)->post(route('attendance.device.punch.forget', 'acme'))->assertRedirect();
        $show()->assertInertia(fn (AssertableInertia $page) => $page->where('person', null));

        anaPunches([], $session)->assertOk();
        $show()->assertInertia(fn (AssertableInertia $page) => $page->where('person.name', 'Ana López'));
    });

    it('gives the server\'s time, for the clock of the page to follow it and not the phone\'s', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('now', CarbonImmutable::now()->getTimestampMs()));
    });

    it('answers 404 for a company that does not exist', function (): void {
        $this->get(route('attendance.device.punch.show', 'nadie'))->assertNotFound();
        $this->postJson(route('attendance.device.punch.options', 'nadie'))->assertNotFound();
    });

    it('remembers for 10 minutes who marked in this browser: their name and next step only, never their marks', function (): void {
        // The session the mark opens greets too: it lasts less here, so only the memory of Marcar is left to answer.
        config(['worker_access.session.idle_minutes' => 5]);
        $session = punchSession();
        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertOk();
        $this->travel(9)->minutes();
        $this->travel(59)->seconds();

        $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('person', ['name' => 'Ana López', 'next' => ['break_start', 'end']])
                ->missing('person.marks')
                ->missing('person.id'));

        $this->travel(1)->seconds();
        $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', null));
    });

    it('forgets who marked once the only key left is the phone of the app: the browser cannot sign with it', function (): void {
        $session = punchSession();
        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertOk();
        workIn($this->tenant);
        WorkerCredential::query()->where('employee_id', $this->ana->id)->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);
        WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

        $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', null));
    });

    it('remembers the person for the minutes of config/attendance.php (10 by default)', function (): void {
        expect(config('attendance.punch.remember_minutes'))->toBe(10);
        config(['attendance.punch.remember_minutes' => 1, 'worker_access.session.idle_minutes' => 0]);
        $session = punchSession();
        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertOk();
        $this->travel(60)->seconds();

        $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', null));
    });

    it('forgets the person at once when they say it is not them («¿No es usted?»)', function (): void {
        $cookie = config()->string('session.cookie');
        $session = punchSession();
        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertOk();

        $this->withCookie($cookie, $session)->from(route('attendance.device.punch.show', ['acme', 'q' => 'abc']))
            ->post(route('attendance.device.punch.forget', 'acme'))
            ->assertRedirect(route('attendance.device.punch.show', ['acme', 'q' => 'abc']));

        $this->withCookie($cookie, $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', null));
    });

    it('answers 404 to forgetting in a company that does not exist', function (): void {
        $this->post(route('attendance.device.punch.forget', 'nadie'))->assertNotFound();
    });

    it('tells who marked and their own steps when two people mark in one browser, and shows the first one nothing of the second', function (): void {
        $cookie = config()->string('session.cookie');
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bob Ruiz']);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob);
        $session = punchSession();

        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)
            ->assertOk()->assertJsonPath('name', 'Ana López');
        // Bob, on the same browser, tries the step offered to Ana: rejected, told it is him and what he may do.
        OfflineTickets::without(punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE, 'mark_type' => 'break_start'], $session)->assertUnprocessable())
            ->assertExactJson(['reason' => 'day_not_open', 'name' => 'Bob Ruiz', 'next' => ['start']]);
        OfflineTickets::without(punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertOk())
            ->assertExactJson(['name' => 'Bob Ruiz', 'marks' => [['type' => 'start', 'time' => '09:00', 'date' => '2026-11-09', 'clock' => null]], 'next' => ['break_start', 'end'], 'flag' => null, 'evidence' => 'strong']);

        $this->withCookie($cookie, $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person.name', 'Bob Ruiz'));
    });

    it('tells who marked and their next steps with a rejection of the policy too', function (): void {
        OfflineTickets::without(anaPunches(PUNCH_OUTSIDE)->assertUnprocessable())->assertExactJson(['reason' => 'outside_zone', 'name' => 'Ana López', 'next' => ['start']]);
    });

    it('forgets the person once their device is revoked or they leave', function (string $how): void {
        $session = punchSession();
        anaPunches()->assertOk();
        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE, 'mark_type' => 'end'], $session)->assertOk();

        if ($how === 'revoked') {
            resolve(RevokeCredential::class)->handle($this->device->id);
        } else {
            $this->ana->update(['deactivated_at' => now()]);
        }

        $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', null));
    })->with(['revoked', 'deactivated']);
});

describe('a verified mark opens the person\'s session', function (): void {
    it('opens a session by key with the key that signed, and logs it', function (): void {
        Log::spy();

        anaPunches()->assertOk();

        expect(resolve(WorkerSignIn::class)->withKey()?->employeeId)->toBe($this->ana->id)
            ->and(resolve(WorkerSessionStore::class)->open()?->credentialId)->toBe($this->device->id);
        Log::shouldHaveReceived('info')->with('worker_access.entered', ['employee_id' => $this->ana->id, 'via' => 'key', 'key_id' => $this->device->id]);
    });

    it('opens it with a new session id, and a second mark in a row keeps it', function (): void {
        $first = anaPunches();
        $cookie = config()->string('session.cookie');
        $id = $first->assertOk()->getCookie($cookie)?->getValue() ?? throw new LogicException;

        punchWith($this->phone, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE, 'mark_type' => 'end'], $id)->assertOk()
            ->assertCookie($cookie, $id);
    });

    it('opens it even when the mark is refused: the signature proved who it is', function (): void {
        anaPunches(PUNCH_OUTSIDE)->assertUnprocessable();

        expect(resolve(WorkerSignIn::class)->withKey()?->employeeId)->toBe($this->ana->id);
    });

    it('turns a session opened with a link into one by key', function (): void {
        enteredAs($this->ana->id, EntryVia::RequestedLink);
        expect(resolve(WorkerSignIn::class)->withKey())->toBeNull();

        anaPunches()->assertOk();

        expect(resolve(WorkerSignIn::class)->withKey()?->employeeId)->toBe($this->ana->id);
    });

    it('replaces the session of another person in the same browser', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        enteredAs($bob->id);

        anaPunches()->assertOk();

        expect(resolve(WorkerSignIn::class)->withKey()?->employeeId)->toBe($this->ana->id);
    });

    it('opens nothing for a signature that does not verify', function (): void {
        punchWith(new SoftAuthenticator, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE])->assertNotFound()
            ->assertCookieMissing(KnownPerson::COOKIE);

        expect(session()->has('worker'))->toBeFalse();
    });

    it('leaves a session opened with a link the person asked for as it was when the signature does not verify', function (): void {
        enteredAs($this->ana->id, EntryVia::RequestedLink);

        punchWith(new SoftAuthenticator, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE])->assertNotFound();

        expect(resolve(WorkerSignIn::class)->withKey())->toBeNull()
            ->and(resolve(WorkerSessionStore::class)->open()?->via)->toBe(EntryVia::RequestedLink);
    });

    it('greets with only the remembered name its name and next step, never the marks', function (): void {
        $known = anaPunches()->assertOk()->getCookie(KnownPerson::COOKIE)?->getValue() ?? throw new LogicException;
        $this->travel(31)->minutes();
        $this->flushSession();

        $this->withCookie(KnownPerson::COOKIE, $known)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', ['name' => 'Ana López', 'next' => ['break_start', 'end']]));
        expect(session()->has('worker'))->toBeFalse();
    });

    it('does not let the remembered name begin the agreement: it only greets', function (): void {
        $known = anaPunches()->assertOk()->getCookie(KnownPerson::COOKIE)?->getValue() ?? throw new LogicException;
        $this->travel(31)->minutes();
        $this->flushSession();

        $this->withCredentials()->withCookie(KnownPerson::COOKIE, $known)
            ->postJson(route('attendance.device.agreement.options', 'acme'), ['stroke' => PortalSigning::STROKE, 'version' => resolve(CurrentAgreement::class)->get()->version])
            ->assertNotFound();
    });

    it('does not greet with the remembered name once its key is revoked', function (): void {
        $known = anaPunches()->assertOk()->getCookie(KnownPerson::COOKIE)?->getValue() ?? throw new LogicException;
        $this->travel(31)->minutes();
        $this->flushSession();
        resolve(RevokeCredential::class)->handle($this->device->id);

        $this->withCookie(KnownPerson::COOKIE, $known)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('person', null));
    });

    it('closes the session and forgets the name at «No soy», logging who left', function (): void {
        anaPunches()->assertOk();
        Log::spy();

        $this->post(route('attendance.device.punch.forget', 'acme'))->assertRedirect()->assertCookieExpired(KnownPerson::COOKIE);

        expect(session()->has('worker'))->toBeFalse();
        Log::shouldHaveReceived('info')->with('worker_access.left', ['employee_id' => $this->ana->id]);
    });
});

describe('Marcar is the Inicio of the portal', function (): void {
    /** The bar's addresses, the same for whoever opens it. */
    function punchBarLinks(): array
    {
        return [
            'homeUrl' => route('attendance.device.punch.show', 'acme'),
            'weekUrl' => route('attendance.device.week.show', 'acme'),
            'pendingUrl' => route('worker.pending', 'acme'),
            'accountUrl' => route('worker.account', 'acme'),
        ];
    }

    it('gives the person of the session the bar, their tools and how many things wait in them', function (): void {
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);
        enteredAs($this->ana->id);

        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('frame.links', punchBarLinks())
            ->where('frame.sections.0.key', 'attendance')
            ->where('frame.pending', 1));
    });

    it('gives a phone that only remembers the person the addresses of the bar: no tools, no count', function (): void {
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);
        $known = anaPunches()->assertOk()->getCookie(KnownPerson::COOKIE)?->getValue() ?? throw new LogicException;
        $this->travel(31)->minutes();
        $this->flushSession();

        $this->withCookie(KnownPerson::COOKIE, $known)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('frame', ['links' => punchBarLinks()]));
    });

    it('gives a phone that knows nobody no bar, nor one where the person said it is not them', function (): void {
        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('frame', null));

        anaPunches()->assertOk();
        $this->post(route('attendance.device.punch.forget', 'acme'))->assertRedirect();

        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('frame', null));
    });

    it('gives the person of the session their tools even where Marcar cannot greet them (a hire not yet placed)', function (): void {
        $hire = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'gender' => null, 'area_id' => null]);
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $hire->id, 'week_start' => '2026-11-02']);
        enteredAs($hire->id);

        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('person', null)
            ->where('frame.links', punchBarLinks())
            ->where('frame.pending', 1));
    });

    it('offers no identifying to the person of the session Marcar cannot greet (a hire not yet placed): they are already identified', function (): void {
        $hire = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'gender' => null, 'area_id' => null]);
        enteredAs($hire->id);

        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('person', null)
            ->where('identify', null)
            ->where('frame.links', punchBarLinks()));
    });

    it('never gives the tools of the session to someone else greeted in this browser', function (): void {
        $beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id, 'week_start' => '2026-11-02']);
        anaPunches()->assertOk();
        enteredAs($beto->id);

        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('person.name', 'Ana López')
            ->where('frame', ['links' => punchBarLinks()]));
    });

    it('sends a person of the session without a key to Cuenta to add one, never to the start that leads back here', function (EntryVia $via): void {
        enteredAs($this->ana->id, $via);

        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('enterUrl', route('worker.account', 'acme')));
    })->with([EntryVia::IssuedLink, EntryVia::Key]);
});

describe('on site', function (): void {
    it('marks with QR and geofence: the zone, the position, its accuracy and the distance, at the server\'s time', function (): void {
        OfflineTickets::without(anaPunches()->assertOk())->assertExactJson([
            'name' => 'Ana López',
            'marks' => [['type' => 'start', 'time' => '09:00', 'date' => '2026-11-09', 'clock' => null]],
            'next' => ['break_start', 'end'],
            'flag' => null,
            'evidence' => 'strong',
        ]);

        $mark = AttendanceMark::query()->sole();
        expect($mark)->employee_id->toBe($this->ana->id)->type->toBe(MarkType::Start)->method->toBe(MarkMethod::QrAndGeofence)
            ->zone_id->toBe($this->zone->id)->credential_id->toBe($this->device->id)->work_center_id->toBe($this->plant->id)
            ->latitude->toBe('19.432700')->longitude->toBe('-99.133200')->accuracy_m->toBe(12.0)
            ->and($mark->distance_m)->toEqualWithDelta(11.1, 0.1)
            ->and($mark->marked_at?->utc()->toDateTimeString())->toBe('2026-11-09 15:00:00');
    });

    it('takes the time from the server even when the body brings another', function (): void {
        anaPunches(['marked_at' => '2020-01-01 08:00:00', 'time' => '08:00'])->assertOk();

        expect(AttendanceMark::query()->sole()->marked_at?->utc()->toDateTimeString())->toBe('2026-11-09 15:00:00');
    });

    it('blocks a mark outside every zone by default, recording nothing', function (): void {
        anaPunches(PUNCH_OUTSIDE)->assertUnprocessable()->assertJsonPath('reason', 'outside_zone');

        expect(AttendanceMark::query()->count())->toBe(0);
    });

    it('records a mark outside every zone with no zone, flagged, when the policy allows it', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'out_of_zone' => OutOfZoneRule::AllowAndFlag]);

        anaPunches(PUNCH_OUTSIDE)->assertOk()->assertJsonPath('flag', 'outside_zone')->assertJsonPath('evidence', 'medium');

        expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::Qr)->zone_id->toBeNull()->latitude->toBe('19.433600');
    });

    it('asks for the location even when the policy allows out of zone and the QR is valid: no mark goes without one', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'out_of_zone' => OutOfZoneRule::AllowAndFlag]);

        anaPunches(['lat' => null, 'lng' => null, 'accuracy' => null])->assertUnprocessable()->assertJsonPath('reason', 'no_location');

        expect(AttendanceMark::query()->count())->toBe(0);
    });

    it('rejects a reading less accurate than the policy allows', function (): void {
        anaPunches(['accuracy' => 101])->assertUnprocessable()->assertJsonPath('reason', 'accuracy_too_low');
        anaPunches(['accuracy' => 100])->assertOk();
    });

    it('asks for the location when the device gave none (permission denied)', function (): void {
        anaPunches(['lat' => null, 'lng' => null, 'accuracy' => null])->assertUnprocessable()->assertJsonPath('reason', 'no_location');
    });

    it('asks for the code of the center\'s screen', function (): void {
        anaPunches(['q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
    });

    it('takes a break with no code by default, by the geofence, but not the start or the end (criterios 4.2.1)', function (): void {
        // A minute apart, as real marks are: the order of the day is by the time of the marks, and a tie has none.
        anaPunches(['mark_type' => 'start'])->assertOk();
        $this->travel(1)->minutes();
        anaPunches(['mark_type' => 'break_start', 'q' => null])->assertOk();
        $this->travel(1)->minutes();
        anaPunches(['mark_type' => 'break_end', 'q' => null])->assertOk();
        $this->travel(1)->minutes();
        anaPunches(['mark_type' => 'end', 'q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');

        expect(AttendanceMark::query()->where('type', MarkType::BreakStart)->sole())->method->toBe(MarkMethod::Geofence);
    });

    it('asks for the code on a break when the policy requires it there', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'require_qr_breaks' => true]);
        anaPunches(['mark_type' => 'start'])->assertOk();
        $this->travel(1)->minutes();

        anaPunches(['mark_type' => 'break_start', 'q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
        anaPunches(['mark_type' => 'break_start'])->assertOk();
    });

    it('rejects a code that is not the center\'s, or a photo of it a minute later', function (): void {
        $code = punchQr($this->tenant->id, $this->plant->id);
        anaPunches(['q' => 'not-a-code'])->assertUnprocessable()->assertJsonPath('reason', 'qr_invalid');

        $this->travel(61)->seconds();
        // Hallazgo 26: the photo of the center's code is told apart, as expired.
        anaPunches(['q' => $code])->assertUnprocessable()->assertJsonPath('reason', 'qr_expired');
        expect(AttendanceMark::query()->count())->toBe(0);
    });

    it('keeps the scan of a code that counted when the page opened for 3 minutes of this browser, to accept and mark (hallazgo 27)', function (): void {
        $code = punchQr($this->tenant->id, $this->plant->id);
        $cookie = config()->string('session.cookie');
        $session = $this->get(route('attendance.device.punch.show', ['acme', 'q' => $code]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('scannedAt', '09:00'))
            ->getCookie($cookie)?->getValue();

        $this->travel(179)->seconds();
        anaPunches(['q' => $code], $session)->assertOk()->assertJsonPath('evidence', 'strong');
        expect(AttendanceMark::query()->sole()->method)->toBe(MarkMethod::QrAndGeofence);

        $this->travel(2)->seconds();
        anaPunches(['q' => $code, 'mark_type' => 'end'], $session)->assertUnprocessable()->assertJsonPath('reason', 'qr_expired');
    });

    it('gives no scan for a code that no longer counts when the page opens, nor to another browser', function (): void {
        $code = punchQr($this->tenant->id, $this->plant->id);
        $this->travel(61)->seconds();
        $this->get(route('attendance.device.punch.show', ['acme', 'q' => $code]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('scannedAt', null));
        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('scannedAt', null));

        $fresh = punchQr($this->tenant->id, $this->plant->id);
        $this->get(route('attendance.device.punch.show', ['acme', 'q' => $fresh]))->assertOk();
        $this->travel(90)->seconds();
        // Another browser's session: the scan was not its own.
        $this->flushSession();
        anaPunches(['q' => $fresh])->assertUnprocessable()->assertJsonPath('reason', 'qr_expired');
    });

    it('keeps the scan of another center\'s code as that center\'s, and a scan only for the code it was of', function (): void {
        $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
        $code = punchQr($this->tenant->id, $offices->id);
        $session = $this->get(route('attendance.device.punch.show', ['acme', 'q' => $code]))->getCookie(config()->string('session.cookie'))?->getValue();
        $this->travel(90)->seconds();

        anaPunches(['q' => $code], $session)->assertUnprocessable()->assertJsonPath('reason', 'qr_other_center')->assertJsonPath('center', 'Oficinas');
        anaPunches(['q' => 'not-a-code'], $session)->assertUnprocessable()->assertJsonPath('reason', 'qr_invalid');
    });

    it('takes the code of the same center a few seconds later', function (): void {
        $code = punchQr($this->tenant->id, $this->plant->id);
        $this->travel(25)->seconds();

        anaPunches(['q' => $code])->assertOk();
    });

    it('checks the code and the zone against the person\'s current work center', function (): void {
        $warehouse = WorkCenter::factory()->for($this->tenant)->create();
        AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $warehouse->id, 'latitude' => 20.0, 'longitude' => -100.0]);
        $this->ana->update(['work_center_id' => $warehouse->id]);

        // The old center's code and zone no longer count: its code is another center's now (hallazgo 26).
        anaPunches()->assertUnprocessable()->assertJsonPath('reason', 'qr_other_center');
        anaPunches(['q' => punchQr($this->tenant->id, $warehouse->id)])->assertUnprocessable()->assertJsonPath('reason', 'outside_zone');
        anaPunches(['q' => punchQr($this->tenant->id, $warehouse->id), 'lat' => 20.0, 'lng' => -100.0])->assertOk();

        expect(AttendanceMark::query()->sole()->work_center_id)->toBe($warehouse->id);
    });

    it('marks with the QR and the location in a center without zones, flagged for the panel, and never without the location', function (): void {
        $this->zone->delete();

        anaPunches(['lat' => null, 'lng' => null, 'accuracy' => null])->assertUnprocessable()->assertJsonPath('reason', 'no_location');
        anaPunches()->assertOk()->assertJsonPath('flag', 'center_without_zones');

        expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::Qr)->zone_id->toBeNull()->latitude->toBe('19.432700');
    });

    it('says the center is not ready when it has no zone and no active screen, and keeps the QR message once a screen is in use', function (): void {
        $this->zone->delete();

        anaPunches(['q' => null])->assertUnprocessable()->assertJsonPath('reason', 'center_not_ready');

        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'activated_at' => now(), 'last_seen_at' => now()]);

        anaPunches(['q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
    });

    it('keeps the phone linked after a refused mark: the next try in the same browser is refused or taken again, never «not linked»', function (): void {
        $this->zone->delete();
        $session = punchSession();
        $try = fn (array $body): TestResponse => punchWith($this->phone, $this->ana->id, ['q' => null, ...$body], $session);

        $try([])->assertUnprocessable()->assertJsonPath('reason', 'center_not_ready');
        $try([])->assertUnprocessable()->assertJsonPath('reason', 'center_not_ready');

        // And once RH sets the center up, the same browser marks with the same key.
        AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'latitude' => 19.4326, 'longitude' => -99.1332, 'radius_m' => 500]);
        $try(['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE])->assertOk();
        expect(WorkerCredential::query()->whereNull('revoked_at')->count())->toBe(1);
    });

    it('ignores a revoked or never-seen screen when telling whether the center is ready', function (): void {
        $this->zone->delete();
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'activated_at' => now(), 'last_seen_at' => now(), 'revoked_at' => now()]);
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

        anaPunches(['q' => null])->assertUnprocessable()->assertJsonPath('reason', 'center_not_ready');
    });

    it('keeps the QR message for a center with a zone and no screen', function (): void {
        anaPunches(['q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
    });
});

describe('in a field center', function (): void {
    beforeEach(function (): void {
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Field]);
    });

    it('marks from anywhere with no QR, keeping the position, as strong evidence', function (): void {
        punchWith($this->phone, $this->ana->id, PUNCH_OUTSIDE)->assertOk()->assertJsonPath('flag', 'field')->assertJsonPath('evidence', 'strong');

        expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::Field)->zone_id->toBeNull()
            ->latitude->toBe('19.433600')->longitude->toBe('-99.133200')->accuracy_m->toBe(12.0);
    });

    it('marks in a center with neither a zone nor a screen: never center_not_ready', function (): void {
        $this->zone->delete();

        punchWith($this->phone, $this->ana->id, PUNCH_INSIDE)->assertOk()->assertJsonPath('evidence', 'strong');
    });

    it('refuses a mark with no location, and takes a poor one as medium, keeping what came', function (): void {
        punchWith($this->phone, $this->ana->id, ['lat' => null, 'lng' => null, 'accuracy' => null])->assertUnprocessable()->assertJsonPath('reason', 'no_location');
        punchWith($this->phone, $this->ana->id, [...PUNCH_OUTSIDE, 'accuracy' => 900])->assertOk()->assertJsonPath('evidence', 'medium');

        expect(AttendanceMark::query()->get()->map(fn (AttendanceMark $mark): array => [$mark->method, $mark->accuracy_m])->all())
            ->toEqual([[MarkMethod::FieldUnlocated, 900.0]]);
    });

    it('still takes the center\'s QR, optional, and refuses one that does not verify', function (): void {
        anaPunches()->assertOk()->assertJsonPath('evidence', 'strong');
        $this->travel(1)->hours();
        anaPunches(['mark_type' => 'end', 'q' => 'not-a-code'])->assertUnprocessable()->assertJsonPath('reason', 'qr_invalid');
    });

    it('lets a person new to the center mark with no schedule', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bob Ruiz']);
        $phone = new SoftAuthenticator;
        punchDevice($phone, $bob);

        punchWith($phone, $bob->id, PUNCH_OUTSIDE)->assertOk()->assertJsonPath('evidence', 'strong');
        expect(AttendanceSchedule::query()->where('employee_id', $bob->id)->exists())->toBeFalse();
    });

    it('leaves a center on the company\'s mode as it was', function (): void {
        AttendanceCenterMode::query()->update(['mode' => CenterMode::Company]);

        anaPunches(['q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
    });
});

/**
 * `$center` keeps `$rules` of its own (criterio 4.1, v0.13), and the company lets its centers change them unless told otherwise.
 *
 * @param  array<string, mixed>  $rules
 */
function centerOwnRules(WorkCenter $center, array $rules, bool $allowed = true): void
{
    AttendancePolicy::query()->updateOrCreate(['tenant_id' => $center->tenant_id], ['centers_may_override' => $allowed]);
    AttendanceCenterMode::query()->updateOrCreate(['work_center_id' => $center->id], ['tenant_id' => $center->tenant_id, 'mode' => CenterMode::Company, ...$rules]);
}

describe('by the rules of the person\'s center (criterio 4.1, v0.13)', function (): void {
    it('takes a mark outside every zone, flagged, where the center allows it and the company blocks it', function (): void {
        centerOwnRules($this->plant, ['out_of_zone' => OutOfZoneRule::AllowAndFlag]);

        anaPunches(PUNCH_OUTSIDE)->assertOk()->assertJsonPath('flag', 'outside_zone')->assertJsonPath('evidence', 'medium');
    });

    it('blocks it where the center blocks and the company allows', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'out_of_zone' => OutOfZoneRule::AllowAndFlag]);
        centerOwnRules($this->plant, ['out_of_zone' => OutOfZoneRule::Block]);

        anaPunches(PUNCH_OUTSIDE)->assertUnprocessable()->assertJsonPath('reason', 'outside_zone');
    });

    it('goes by the company\'s policy while the company does not let its centers change it, keeping the center\'s', function (): void {
        centerOwnRules($this->plant, ['out_of_zone' => OutOfZoneRule::AllowAndFlag, 'require_qr_onsite' => false], allowed: false);

        anaPunches(PUNCH_OUTSIDE)->assertUnprocessable()->assertJsonPath('reason', 'outside_zone');
        anaPunches(['q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
        expect(AttendanceCenterMode::query()->sole()->require_qr_onsite)->toBeFalse();
    });

    it('takes the start by the geofence where the center does not ask for the QR on the start and end', function (): void {
        centerOwnRules($this->plant, ['require_qr_onsite' => false]);

        anaPunches(['q' => null])->assertOk()->assertJsonPath('evidence', 'medium');
        expect(AttendanceMark::query()->sole()->method)->toBe(MarkMethod::Geofence);
    });

    it('asks for the QR on a break where the center asks for it and the company does not', function (): void {
        centerOwnRules($this->plant, ['require_qr_breaks' => true]);
        anaPunches(['mark_type' => 'start'])->assertOk();
        $this->travel(1)->minutes();

        anaPunches(['mark_type' => 'break_start', 'q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
    });

    it('still asks for the QR in a center without zones, whatever the center keeps (criterio 4.2.1)', function (): void {
        centerOwnRules($this->plant, ['require_qr_onsite' => false, 'require_qr_breaks' => false]);
        KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'last_seen_at' => now()]);
        $this->zone->delete();

        anaPunches(['q' => null])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
    });

    it('applies none of them in a field center', function (): void {
        centerOwnRules($this->plant, ['require_qr_onsite' => true, 'out_of_zone' => OutOfZoneRule::Block]);
        AttendanceCenterMode::query()->update(['mode' => CenterMode::Field]);

        punchWith($this->phone, $this->ana->id, PUNCH_OUTSIDE)->assertOk()->assertJsonPath('flag', 'field');
    });

    it('takes a code of another center where the person\'s own center allows out of zone, whatever the other center keeps', function (): void {
        $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);
        centerOwnRules($this->plant, ['out_of_zone' => OutOfZoneRule::AllowAndFlag]);
        centerOwnRules($offices, ['out_of_zone' => OutOfZoneRule::Block]);

        anaPunches(['q' => punchQr($this->tenant->id, $offices->id)])->assertOk()->assertJsonPath('flag', 'away_center');

        AttendanceCenterMode::query()->where('work_center_id', $this->plant->id)->update(['out_of_zone' => OutOfZoneRule::Block]);
        $this->travel(1)->minutes();
        anaPunches(['mark_type' => 'end', 'q' => punchQr($this->tenant->id, $offices->id)])->assertUnprocessable()->assertJsonPath('reason', 'qr_other_center');
    });

    it('offers the reader by the rules of the person\'s center, and of the scanned center to someone not known yet', function (): void {
        $show = fn (string $session) => $this->withCookie(config()->string('session.cookie'), $session)->get(route('attendance.device.punch.show', 'acme'));
        centerOwnRules($this->plant, ['require_qr_onsite' => false, 'require_qr_breaks' => true]);

        $this->get(route('attendance.device.punch.show', 'acme'))->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', ['start', 'end']));
        $this->get(route('attendance.device.punch.show', ['acme', 'q' => punchQr($this->tenant->id, $this->plant->id)]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', ['break_start', 'break_end']));

        $session = punchSession();
        anaPunches([], $session)->assertOk();
        $show($session)->assertInertia(fn (AssertableInertia $page) => $page->where('qrTypes', ['break_start', 'break_end']));
    });
});

it('marks remotely with no geofence, keeping no position', function (): void {
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote]);

    punchWith($this->phone, $this->ana->id, PUNCH_OUTSIDE)->assertOk()->assertJsonPath('flag', null)->assertJsonPath('evidence', 'basic');

    expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::Remote)->latitude->toBeNull()->accuracy_m->toBeNull()->zone_id->toBeNull();
});

it('marks by the schedule in effect today: a remote one that ended does not make it remote, one that has not started does not yet', function (string $remoteFrom, string $onsiteFrom): void {
    // Monday 9 November 2026. Created in this order on purpose: the remote one first.
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote, 'valid_from' => $remoteFrom]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Onsite, 'valid_from' => $onsiteFrom]);

    punchWith($this->phone, $this->ana->id, PUNCH_OUTSIDE)->assertUnprocessable();

    expect(AttendanceMark::query()->count())->toBe(0);
})->with([
    'remote ended last week' => ['1970-01-01', '2026-11-02'],
    'remote starts tomorrow' => ['2026-11-10', '1970-01-01'],
]);

it('marks remotely from the day the remote schedule starts, today in the center\'s zone', function (): void {
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Onsite]);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote, 'valid_from' => '2026-11-09']);

    punchWith($this->phone, $this->ana->id, PUNCH_OUTSIDE)->assertOk();

    expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::Remote);
});

it('marks trusted staff from the browser with no QR, with their location, and never without it', function (): void {
    $this->ana->update(['staff_group' => StaffGroup::Trusted]);

    punchWith($this->phone, $this->ana->id, [])->assertUnprocessable()->assertJsonPath('reason', 'no_location');
    punchWith($this->phone, $this->ana->id, PUNCH_OUTSIDE)->assertOk()->assertJsonPath('evidence', 'basic');

    expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::TrustedBrowser)->latitude->toBe('19.433600');
});

it('keeps the position trusted staff send from the browser, with the zone it fell in, never flagged nor blocked (Victor, 2026-12-10)', function (): void {
    $this->ana->update(['staff_group' => StaffGroup::Trusted]);

    punchWith($this->phone, $this->ana->id, PUNCH_INSIDE)->assertOk()->assertJsonPath('flag', null)->assertJsonPath('evidence', 'basic');

    expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::TrustedBrowser)
        ->latitude->toBe('19.432700')->accuracy_m->toBe(12.0)->zone_id->toBe($this->zone->id)->distance_m->not->toBeNull();
});

describe('the sequence', function (): void {
    it('rejects a second tap of the same mark without recording it twice', function (): void {
        anaPunches()->assertOk();
        anaPunches()->assertUnprocessable()->assertJsonPath('reason', 'day_already_open');

        expect(AttendanceMark::query()->count())->toBe(1);
    });

    it('rejects a mark out of sequence', function (): void {
        anaPunches(['mark_type' => 'break_end'])->assertUnprocessable()->assertJsonPath('reason', 'not_on_break');
    });

    it('goes through the day and offers the next step after each mark', function (): void {
        anaPunches()->assertJsonPath('next', ['break_start', 'end']);
        $this->travel(4)->hours();
        anaPunches(['mark_type' => 'break_start'])->assertJsonPath('next', ['break_end', 'end']);
        $this->travel(30)->minutes();
        anaPunches(['mark_type' => 'break_end'])->assertJsonPath('next', ['break_start', 'end']);
        $this->travel(4)->hours();

        OfflineTickets::without(anaPunches(['mark_type' => 'end'])->assertOk())->assertExactJson([
            'name' => 'Ana López',
            'marks' => [
                ['type' => 'start', 'time' => '09:00', 'date' => '2026-11-09', 'clock' => null],
                ['type' => 'break_start', 'time' => '13:00', 'date' => '2026-11-09', 'clock' => null],
                ['type' => 'break_end', 'time' => '13:30', 'date' => '2026-11-09', 'clock' => null],
                ['type' => 'end', 'time' => '17:30', 'date' => '2026-11-09', 'clock' => null],
            ],
            'next' => ['start'],
            'flag' => null,
            'evidence' => 'strong',
        ]);
    });

    it('keeps a day started at 23:59 open after midnight, and starts a clean day after one that ended', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-09 23:59:00', 'America/Mexico_City'));
        anaPunches()->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-11-10 00:01:00', 'America/Mexico_City'));
        // Each mark is dated by its own clock: the screen never says the day before with the hour of the new one (hallazgo 20).

        OfflineTickets::without(anaPunches(['mark_type' => 'end'])->assertOk())->assertExactJson([
            'name' => 'Ana López',
            'marks' => [['type' => 'start', 'time' => '23:59', 'date' => '2026-11-09', 'clock' => null], ['type' => 'end', 'time' => '00:01', 'date' => '2026-11-10', 'clock' => null]],
            'next' => ['start'],
            'flag' => null,
            'evidence' => 'strong',
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-11-11 00:01:00', 'America/Mexico_City'));
        anaPunches()->assertOk()->assertJsonPath('marks', [['type' => 'start', 'time' => '00:01', 'date' => '2026-11-11', 'clock' => null]]);
    });

    it('offers a new start the morning after a forgotten end, and shows the new day alone', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-09 09:00:00', 'America/Mexico_City'));
        anaPunches()->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-11-10 08:55:00', 'America/Mexico_City'));

        OfflineTickets::without(anaPunches()->assertOk())->assertExactJson([
            'name' => 'Ana López',
            'marks' => [['type' => 'start', 'time' => '08:55', 'date' => '2026-11-10', 'clock' => null]],
            'next' => ['break_start', 'end'],
            'flag' => null,
            'evidence' => 'strong',
        ]);
    });
});

describe('who marks', function (): void {
    it('is only the person whose key signed, whatever the body says', function (): void {
        $other = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

        anaPunches(['employee_id' => $other->id])->assertOk();

        expect(AttendanceMark::query()->sole()->employee_id)->toBe($this->ana->id);
    });

    it('answers 404 to a revoked device', function (): void {
        resolve(RevokeCredential::class)->handle($this->device->id);

        anaPunches()->assertNotFound();
        expect(AttendanceMark::query()->count())->toBe(0);
    });

    it('answers the same 404 to a person who left', function (): void {
        $this->ana->update(['deactivated_at' => now()]);

        anaPunches()->assertNotFound();
        expect(AttendanceMark::query()->count())->toBe(0);
    });

    it('answers the same 404 to a key nobody linked', function (): void {
        punchWith(new SoftAuthenticator, $this->ana->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE])->assertNotFound();
        expect(AttendanceMark::query()->count())->toBe(0);
    });

    it('logs a signature that did not verify with the company and the request only', function (): void {
        Log::spy();
        resolve(RevokeCredential::class)->handle($this->device->id);

        anaPunches()->assertNotFound();

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $event, array $context): bool => $event === 'attendance.mark_unverified'
            && array_keys($context) === ['tenant_id', 'request_id']
            && $context['tenant_id'] === $this->tenant->id
            && is_string($context['request_id']) && $context['request_id'] !== '');
    });

    it('answers 404 to a key of another company', function (): void {
        $globex = Tenant::factory()->create(['slug' => 'globex']);
        $center = WorkCenter::factory()->for($globex)->create();
        $bob = EmployeeFactory::new()->create(['tenant_id' => $globex->id, 'work_center_id' => $center->id]);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob);
        workIn($this->tenant);

        punchWith($bobPhone, $bob->id, ['q' => punchQr($globex->id, $center->id), ...PUNCH_INSIDE])->assertNotFound();
        expect(AttendanceMark::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('answers 404 to a signature replayed, and records one mark', function (): void {
        $cookie = config()->string('session.cookie');
        $session = punchSession();
        $options = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.punch.options', 'acme'))->json();
        $body = ['mark_type' => 'start', 'credential' => $this->phone->get($options, $this->ana->id), 'q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE];

        $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.punch.store', 'acme'), $body)->assertOk();
        $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.punch.store', 'acme'), [...$body, 'mark_type' => 'end'])->assertNotFound();

        expect(AttendanceMark::query()->count())->toBe(1);
    });

    it('answers 404 to a signature of a challenge given to another session', function (): void {
        $cookie = config()->string('session.cookie');
        $options = $this->withCredentials()->withCookie($cookie, punchSession())->postJson(route('attendance.device.punch.options', 'acme'))->json();

        // Another browser: a session id of its own (withCookie keeps the last cookie for later requests of the test).
        $this->withCredentials()->withCookie($cookie, Str::random(40))->postJson(route('attendance.device.punch.store', 'acme'), [
            'mark_type' => 'start', 'credential' => $this->phone->get($options, $this->ana->id), 'q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE,
        ])->assertNotFound();
    });

    it('gives options bound to nobody: no person, no key listed, never cached', function (): void {
        $response = $this->postJson(route('attendance.device.punch.options', 'acme'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        expect($response->json('userVerification'))->toBe('required')
            ->and($response->json('challenge'))->toBeString()
            ->and($response->json('allowCredentials') ?? [])->toBe([]);
    });
});

describe('validation', function (): void {
    it('refuses coordinates that cannot exist and a type that is not one', function (array $body): void {
        anaPunches($body)->assertUnprocessable()->assertJsonMissingPath('reason');

        expect(AttendanceMark::query()->count())->toBe(0);
    })->with([
        'latitude 91' => [['lat' => 91]],
        'latitude -91' => [['lat' => -91]],
        'longitude 181' => [['lng' => 181]],
        'longitude -181' => [['lng' => -181]],
        'latitude NaN' => [['lat' => 'NaN']],
        'longitude INF' => [['lng' => 'INF']],
        'negative accuracy' => [['accuracy' => -1]],
        'latitude without longitude' => [['lng' => null]],
        'position without accuracy' => [['accuracy' => null]],
        'unknown type' => [['mark_type' => 'lunch']],
        'no type' => [['mark_type' => null]],
        'no credential' => [['credential' => null]],
        'code too long' => [['q' => str_repeat('a', 129)]],
    ]);

    it('accepts the edges of the ranges', function (): void {
        $this->zone->delete();

        anaPunches(['lat' => 90, 'lng' => -180, 'accuracy' => 0])->assertOk();
    });

    it('names its fields in Spanish', function (): void {
        anaPunches(['lat' => 91])->assertJsonValidationErrors(['lat' => 'latitud']);
        anaPunches(['mark_type' => 'lunch'])->assertJsonValidationErrors(['mark_type' => 'tipo de marca']);
    });
});

describe('throttling', function (): void {
    it('limits the address generously, for a whole shift behind one router, and each key strictly', function (): void {
        $request = Request::create(route('attendance.device.punch.store', 'acme'), 'POST', ['credential' => ['id' => 'abc']]);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        $limits = RateLimiter::limiter('attendance-punch')?->__invoke($request);

        expect($limits)->toHaveCount(2)
            ->and($limits[0])->maxAttempts->toBe(300)->decaySeconds->toBe(60)->key->toBe('attendance-punch-ip:'.$request->ip())
            ->and($limits[1])->maxAttempts->toBe(12)->decaySeconds->toBe(60)->key->toBe('attendance-punch-key:'.hash('sha256', 'abc'));
    });

    it('limits only the address before a key is sent', function (): void {
        $request = Request::create(route('attendance.device.punch.options', 'acme'), 'POST');
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));

        expect(RateLimiter::limiter('attendance-punch')?->__invoke($request))->toHaveCount(1);
    });

    it('stops a key after 12 marks in a minute', function (): void {
        foreach (range(1, 12) as $ignored) {
            expect(anaPunches()->status())->toBeIn([200, 422]);
        }

        anaPunches()->assertTooManyRequests();
    });
});

describe('the agreement', function (): void {
    it('refuses the mark of a person who has not accepted the current agreement, and gives the screen its text', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bob Ruiz']);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob, accepted: false);
        $agreement = resolve(CurrentAgreement::class)->get();

        OfflineTickets::without(punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE])->assertUnprocessable())
            ->assertExactJson(['reason' => 'agreement_not_accepted', 'name' => 'Bob Ruiz', 'next' => ['start'], 'agreement' => ['version' => $agreement->version, 'body' => $agreement->body."\n\nFirmo que leí este acuerdo y que lo acepto."]]);

        expect(AttendanceMark::query()->count())->toBe(0);
    });

    it('asks for the agreement before the policy: a person who has not accepted it is not sent to fix the code first', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob, accepted: false);

        punchWith($bobPhone, $bob->id, ['q' => 'not-a-code', ...PUNCH_INSIDE])->assertUnprocessable()->assertJsonPath('reason', 'agreement_not_accepted');
    });

    it('refuses the mark when the agreement changed after the person accepted it, and takes it once they accept the new one', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 36]);

        anaPunches()->assertUnprocessable()->assertJsonPath('reason', 'agreement_not_accepted')->assertJsonPath('agreement.version', 2);
        agreementAccepted($this->ana->id, $this->device->id);
        anaPunches()->assertOk();
    });

    it('the agreement is signed once per version with stroke and key, then the mark goes through', function (): void {
        Log::spy();
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bob Ruiz']);
        $bobPhone = new SoftAuthenticator;
        $bobDevice = punchDevice($bobPhone, $bob, accepted: false);
        $version = resolve(CurrentAgreement::class)->get()->version;
        $session = punchSession();
        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertUnprocessable()->assertJsonPath('reason', 'agreement_not_accepted');

        $first = acceptWith($bobPhone, $bob->id, $version, $session)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        OfflineTickets::without($first)->assertExactJson(['accepted' => true]);
        // Once per version: asked again, it is already accepted, and no second acta is begun (nor signed: no tickets with it).
        acceptWith($bobPhone, $bob->id, $version, $session)->assertOk()->assertExactJson(['accepted' => true]);
        // The tickets come with the acceptance: what the phone needs to mark without a connection, with the version just accepted.
        expect($first->json('tickets'))->toHaveCount(8)->and($first->json('context'))->toMatchArray(['employeeId' => $bob->id, 'agreementVersion' => $version]);

        $acceptance = AgreementAcceptance::query()->where('employee_id', $bob->id)->sole();
        $acta = Signature::query()->sole();
        expect($acceptance)->credential_id->toBeNull()->badge_id->toBeNull()->signature_id->toBe($acta->id)
            ->and($acta)->kind->toBe('attendance.agreement')->reference->toBe((string) $version)->signer_employee_id->toBe($bob->id)
            ->key_credential_id->toBe($bobDevice->credential_id)->stroke->not->toBeNull()
            ->and($acta->text)->toStartWith(resolve(CurrentAgreement::class)->get()->body);
        Log::shouldHaveReceived('info')->with('attendance.agreement_accepted', ['acceptance_id' => $acceptance->id, 'employee_id' => $bob->id, 'signature_id' => $acta->id, 'version' => $version])->once();
        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertOk();
    });

    it('a new version asks to sign again', function (): void {
        $version = resolve(CurrentAgreement::class)->get()->version;
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 36]);
        $session = punchSession();

        anaPunches([], $session)->assertUnprocessable()->assertJsonPath('reason', 'agreement_not_accepted')->assertJsonPath('agreement.version', $version + 1);
        acceptWith($this->phone, $this->ana->id, $version + 1, $session)->assertOk();

        expect(Signature::query()->sole()->reference)->toBe((string) ($version + 1))
            ->and(AgreementAcceptance::query()->where('employee_id', $this->ana->id)->count())->toBe(2);
        anaPunches([], $session)->assertOk();
    });

    it('a mark that carries the version read accepts nothing: the agreement is signed apart first', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bob Ruiz']);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob, accepted: false);
        $version = resolve(CurrentAgreement::class)->get()->version;

        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE, 'agreement_version' => $version])
            ->assertUnprocessable()->assertJsonPath('reason', 'agreement_not_accepted')->assertJsonPath('agreement.version', $version);

        expect(AgreementAcceptance::query()->where('employee_id', $bob->id)->count())->toBe(0)->and(AttendanceMark::query()->count())->toBe(0);
    });

    it('keeps the acceptance when the mark after it is refused, so only the mark is tried again', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob, accepted: false);
        $session = punchSession();
        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session);
        acceptWith($bobPhone, $bob->id, resolve(CurrentAgreement::class)->get()->version, $session)->assertOk();

        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_OUTSIDE], $session)
            ->assertUnprocessable()->assertJsonPath('reason', 'outside_zone');

        expect(AgreementAcceptance::query()->where('employee_id', $bob->id)->count())->toBe(1)->and(AttendanceMark::query()->count())->toBe(0);
    });

    it('refuses with the current text a mark that came with a version no longer current, accepting nothing', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 36]);
        $current = resolve(CurrentAgreement::class)->get();

        anaPunches(['agreement_version' => 1])->assertUnprocessable()
            ->assertJsonPath('reason', 'agreement_not_accepted')->assertJsonPath('agreement.version', 2);

        expect(AgreementAcceptance::query()->where('agreement_id', $current->id)->count())->toBe(0)->and(AttendanceMark::query()->count())->toBe(0);
    });

    it('answers 409 with the current text to an acceptance of a version that is not the current one, and records nothing', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 36]);
        $session = punchSession();
        anaPunches([], $session)->assertUnprocessable();
        // Before signing: a version read that is not the current one.
        beginAgreement(1, $session)->assertConflict()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['reason' => 'agreement_outdated', 'agreement' => ['version' => 2, 'body' => resolve(CurrentAgreement::class)->get()->body."\n\nFirmo que leí este acuerdo y que lo acepto."]]);
        // While signing: the text changed between the stroke and the key.
        $begun = beginAgreement(2, $session)->assertOk()->json();
        AttendancePolicy::query()->sole()->update(['retention_months' => 48]);
        $current = resolve(CurrentAgreement::class)->get();

        $outdated = $this->withCredentials()->withCookie(config()->string('session.cookie'), $session)->postJson(route('attendance.device.agreement.accept', 'acme'), [
            'pending' => $begun['pending'], 'credential' => $this->phone->get($begun['options'], $this->ana->id),
        ])->assertConflict();
        expect($outdated->json('context'))->toMatchArray(['employeeId' => $this->ana->id, 'agreementVersion' => null]);
        OfflineTickets::without($outdated)
            ->assertExactJson(['reason' => 'agreement_outdated', 'agreement' => ['version' => 3, 'body' => $current->body."\n\nFirmo que leí este acuerdo y que lo acepto."]]);

        expect(AgreementAcceptance::query()->where('agreement_id', $current->id)->count())->toBe(0)->and(Signature::query()->count())->toBe(0);
    });

    it('answers 404 to an acceptance whose signature does not verify, of a revoked key or of a person who left', function (): void {
        $count = AgreementAcceptance::query()->count();
        $version = resolve(CurrentAgreement::class)->get()->version;
        $session = punchSession();
        $cookie = config()->string('session.cookie');
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob, accepted: false);
        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session);
        $begun = beginAgreement($version, $session)->json();

        // Signed by an unknown phone.
        $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.agreement.accept', 'acme'), [
            'pending' => $begun['pending'], 'credential' => (new SoftAuthenticator)->get($begun['options'], $bob->id),
        ])->assertNotFound();
        // A challenge given to mark does not accept the agreement.
        $begun = beginAgreement($version, $session)->json();
        $markOptions = $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.punch.options', 'acme'))->json();
        $this->withCredentials()->withCookie($cookie, $session)->postJson(route('attendance.device.agreement.accept', 'acme'), [
            'pending' => $begun['pending'], 'credential' => $bobPhone->get($markOptions, $bob->id),
        ])->assertNotFound();
        $bob->update(['deactivated_at' => now()]);
        beginAgreement($version, $session)->assertNotFound();

        expect(AgreementAcceptance::query()->count())->toBe($count)->and(Signature::query()->count())->toBe(0);
    });

    it('the agreement signed by a key of another person than the one Marcar remembers is refused', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob, accepted: false);
        $carla = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $carlaPhone = new SoftAuthenticator;
        punchDevice($carlaPhone, $carla, accepted: false);
        $session = punchSession();
        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session)->assertUnprocessable();
        $begun = beginAgreement(resolve(CurrentAgreement::class)->get()->version, $session)->assertOk()->json();

        // Carla's key on the acta begun for Bob, whom this browser remembers.
        $this->withCredentials()->withCookie(config()->string('session.cookie'), $session)->postJson(route('attendance.device.agreement.accept', 'acme'), [
            'pending' => $begun['pending'], 'credential' => $carlaPhone->get($begun['options'], $carla->id),
        ])->assertNotFound();

        expect(AgreementAcceptance::query()->whereIn('employee_id', [$bob->id, $carla->id])->count())->toBe(0)->and(Signature::query()->count())->toBe(0);
    });

    it('begins the agreement only for the person Marcar remembers or whose portal is open, and completes only what this browser began', function (): void {
        $version = resolve(CurrentAgreement::class)->get()->version;
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob, accepted: false);

        // Nobody known in this browser, or the memory of Marcar and the session the mark opened are over.
        beginAgreement($version, punchSession())->assertNotFound();
        $session = punchSession();
        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $session);
        $this->travel(config()->integer('worker_access.session.idle_minutes') + 1)->minutes();
        beginAgreement($version, $session)->assertNotFound();
        // A pending of another browser is not completed here.
        $other = punchSession();
        punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE], $other);
        $begun = beginAgreement($version, $other)->assertOk()->json();
        // Another browser: a session of its own, which began nothing.
        $this->flushSession();
        $this->withCredentials()->withCookie(config()->string('session.cookie'), Str::random(40))->postJson(route('attendance.device.agreement.accept', 'acme'), [
            'pending' => $begun['pending'], 'credential' => $bobPhone->get($begun['options'], $bob->id),
        ])->assertNotFound();
        expect(Signature::query()->count())->toBe(0);

        // The person whose portal is open signs from it.
        asPerson($bob->id);
        $begun = $this->postJson(route('attendance.device.agreement.options', 'acme'), ['stroke' => PortalSigning::STROKE, 'version' => $version])->assertOk()->json();
        $this->postJson(route('attendance.device.agreement.accept', 'acme'), ['pending' => $begun['pending'], 'credential' => $bobPhone->get($begun['options'], $bob->id)])->assertOk();
        expect(AgreementAcceptance::query()->where('employee_id', $bob->id)->sole()->signature_id)->toBe(Signature::query()->sole()->id);
    });

    it('validates the version, the stroke, the pending and the signature', function (): void {
        $this->postJson(route('attendance.device.agreement.options', 'acme'), [])->assertUnprocessable()->assertJsonValidationErrors(['version', 'stroke']);
        $this->postJson(route('attendance.device.agreement.options', 'acme'), ['version' => 1, 'stroke' => ['w' => 5]])->assertUnprocessable()->assertJsonValidationErrors(['stroke']);
        $this->postJson(route('attendance.device.agreement.accept', 'acme'), [])->assertUnprocessable()->assertJsonValidationErrors(['pending', 'credential']);
    });

    it('gives the agreement only with its own refusal', function (): void {
        anaPunches(PUNCH_OUTSIDE)->assertUnprocessable()->assertJsonMissingPath('agreement');
    });

    it('gives the person of the session the agreement to sign before marking, the text the refusal gives, entered with the key or a link', function (EntryVia $via): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bob Ruiz']);
        $device = punchDevice(new SoftAuthenticator, $bob, accepted: false);
        $agreement = resolve(CurrentAgreement::class)->get();
        enteredAs($bob->id, $via, $via === EntryVia::Key ? $device->id : null);

        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agreement', ['version' => $agreement->version, 'body' => $agreement->body."\n\nFirmo que leí este acuerdo y que lo acepto."]));

        agreementAccepted($bob->id, $device->id);
        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('agreement', null));
    })->with([EntryVia::Key, EntryVia::IssuedLink, EntryVia::RequestedLink]);

    it('gives no agreement with the page to a person with no key to sign it, nor to a phone that knows nobody', function (): void {
        // Entered with RH's link, before creating a key.
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('agreement', null));
        enteredAs($bob->id, EntryVia::IssuedLink);
        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('agreement', null)->where('person.name', $bob->name));
    });

    it('gives no agreement with the page to a phone that only remembers the name: it comes with the refusal, with the session', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $bobPhone = new SoftAuthenticator;
        punchDevice($bobPhone, $bob, accepted: false);
        $known = punchWith($bobPhone, $bob->id, ['q' => punchQr($this->tenant->id, $this->plant->id), ...PUNCH_INSIDE])
            ->assertUnprocessable()->assertJsonPath('reason', 'agreement_not_accepted')->getCookie(KnownPerson::COOKIE)?->getValue() ?? throw new LogicException;
        $this->travel(31)->minutes();
        $this->flushSession();

        $this->withCookie(KnownPerson::COOKIE, $known)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('agreement', null)->where('person.name', $bob->name));
    });

    it('gives no agreement of the session to a phone where someone else just marked: signing would begin theirs', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $device = punchDevice(new SoftAuthenticator, $bob, accepted: false);
        anaPunches()->assertOk();
        enteredAs($bob->id, EntryVia::Key, $device->id);

        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('agreement', null));
    });
});

it('never writes the position, the code or the key to a log line', function (): void {
    $path = storage_path('logs/punch-'.Str::random(12).'.log');
    config(['logging.default' => 'single', 'logging.channels.single.path' => $path]);
    Log::forgetChannel('single');
    $code = punchQr($this->tenant->id, $this->plant->id);

    anaPunches(['q' => $code])->assertOk();
    anaPunches(['q' => $code, ...PUNCH_OUTSIDE, 'mark_type' => 'end'])->assertUnprocessable();

    $log = File::get($path);
    File::delete($path);
    expect($log)->toContain('attendance.mark_recorded')->toContain('attendance.mark_rejected')
        ->not->toContain('19.4327')->not->toContain('19.4336')->not->toContain('99.1332')
        ->not->toContain($code)->not->toContain($this->device->credential_id);
});

describe('the code of another center (hallazgo 26; design of time zones §3.9)', function (): void {
    beforeEach(function (): void {
        $this->offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Tijuana', 'timezone' => 'America/Tijuana']);
    });

    it('takes it where the policy allows and flags, at that center\'s hour, «fuera de su centro»', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'out_of_zone' => OutOfZoneRule::AllowAndFlag]);

        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id)])->assertOk()
            ->assertJsonPath('flag', 'away_center')
            // 15:00 UTC is 07:00 in Tijuana: the person reads the hour of where they marked.
            ->assertJsonPath('marks', [['type' => 'start', 'time' => '07:00', 'date' => '2026-11-09', 'clock' => 'America/Tijuana']]);

        expect(AttendanceMark::query()->sole())
            ->away_center_id->toBe($this->offices->id)
            ->timezone->toBe('America/Tijuana')
            ->work_center_id->toBe($this->plant->id)
            ->zone_id->toBeNull()
            ->method->toBe(MarkMethod::Qr);
    });

    it('refuses it where the policy blocks, naming the center whose code it is', function (): void {
        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id)])->assertUnprocessable()
            ->assertJsonPath('reason', 'qr_other_center')
            ->assertJsonPath('center', 'Oficinas Tijuana');

        expect(AttendanceMark::query()->count())->toBe(0);
    });

    it('tells a code of the person\'s center that expired, and gives no name for anything else', function (): void {
        $code = punchQr($this->tenant->id, $this->plant->id);
        $theirs = punchQr($this->tenant->id, $this->offices->id);
        $elsewhere = punchQr(Tenant::factory()->create()->id, WorkCenter::factory()->create()->id);
        $archived = WorkCenter::factory()->for($this->tenant)->archived()->create();
        $this->travel(2)->minutes();

        anaPunches(['q' => $code])->assertUnprocessable()->assertJsonPath('reason', 'qr_expired');
        // An old code of another center, another company's, or an archived center's: not one the person can use.
        anaPunches(['q' => $theirs])->assertUnprocessable()->assertJsonPath('reason', 'qr_invalid')->assertJsonMissingPath('center');
        anaPunches(['q' => $elsewhere])->assertUnprocessable()->assertJsonPath('reason', 'qr_invalid');
        anaPunches(['q' => punchQr($this->tenant->id, $archived->id)])->assertUnprocessable()->assertJsonPath('reason', 'qr_invalid');
    });
});

describe('a center enabled for the person (criterio 4.2, enmienda B; 2.6)', function (): void {
    beforeEach(function (): void {
        $this->offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Tijuana', 'timezone' => 'America/Tijuana']);
        $this->officesZone = AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->offices->id, 'name' => 'Recepción', 'latitude' => 32.5149, 'longitude' => -117.0382, 'radius_m' => 50]);
        AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->offices->id]);
    });

    it('takes its code and its zone as there, «De visita», read at the base center\'s hour, though the base blocks out of zone', function (): void {
        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id), ...VISIT_INSIDE])->assertOk()
            ->assertJsonPath('flag', 'visit')
            ->assertJsonPath('evidence', 'strong')
            // 15:00 UTC is 09:00 in Mexico City, where Ana's days are counted: not 07:00 of Tijuana.
            ->assertJsonPath('marks', [['type' => 'start', 'time' => '09:00', 'date' => '2026-11-09', 'clock' => null]]);

        expect(AttendanceMark::query()->sole())
            ->visit_center_id->toBe($this->offices->id)
            ->away_center_id->toBeNull()
            ->work_center_id->toBe($this->plant->id)
            ->timezone->toBe('America/Mexico_City')
            ->zone_id->toBe($this->officesZone->id)
            ->method->toBe(MarkMethod::QrAndGeofence);
    });

    it('takes its zone alone where that center does not ask the QR, and asks it where it does', function (): void {
        centerOwnRules($this->offices, ['require_qr_onsite' => false]);

        punchWith($this->phone, $this->ana->id, VISIT_INSIDE)->assertOk()->assertJsonPath('flag', 'visit');
        expect(AttendanceMark::query()->sole())->visit_center_id->toBe($this->offices->id)->method->toBe(MarkMethod::Geofence);

        // Where that center asks the QR, its zone alone is not enough.
        AttendanceCenterMode::query()->where('work_center_id', $this->offices->id)->update(['require_qr_onsite' => true]);
        $this->travel(1)->minutes();
        punchWith($this->phone, $this->ana->id, ['mark_type' => 'end', ...VISIT_INSIDE])->assertUnprocessable()->assertJsonPath('reason', 'qr_required');
    });

    it('marks by that center\'s own rules: outside its zones, refused where it blocks and flagged where it allows', function (): void {
        $outside = ['lat' => 32.5170, 'lng' => -117.0382, 'accuracy' => 12];
        centerOwnRules($this->plant, ['out_of_zone' => OutOfZoneRule::AllowAndFlag]);
        centerOwnRules($this->offices, ['out_of_zone' => OutOfZoneRule::Block]);

        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id), ...$outside])->assertUnprocessable()->assertJsonPath('reason', 'outside_zone');

        AttendanceCenterMode::query()->where('work_center_id', $this->offices->id)->update(['out_of_zone' => OutOfZoneRule::AllowAndFlag]);
        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id), ...$outside])->assertOk()->assertJsonPath('flag', 'visit');
        expect(AttendanceMark::query()->sole())->visit_center_id->toBe($this->offices->id)->method->toBe(MarkMethod::Qr)->zone_id->toBeNull();
    });

    it('marks in the field where that center marks in the field, still «De visita»', function (): void {
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->offices->id, 'mode' => CenterMode::Field]);

        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id), ...PUNCH_OUTSIDE])->assertOk()->assertJsonPath('flag', 'visit');
        expect(AttendanceMark::query()->sole())->visit_center_id->toBe($this->offices->id)->method->toBe(MarkMethod::Field);
    });

    it('keeps the base center first: its own code and its own zone are never a visit', function (): void {
        centerOwnRules($this->offices, ['require_qr_onsite' => false]);
        centerOwnRules($this->plant, ['require_qr_onsite' => false]);

        punchWith($this->phone, $this->ana->id, PUNCH_INSIDE)->assertOk()->assertJsonPath('flag', null);
        expect(AttendanceMark::query()->sole())->visit_center_id->toBeNull()->zone_id->toBe($this->zone->id);
    });

    it('is no visit for someone working remotely, nor where the center is no longer enabled or was archived', function (): void {
        AttendancePersonCenter::query()->delete();

        // Not enabled: as before, a center of the company whose code is refused while the base blocks out of zone.
        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id), ...VISIT_INSIDE])->assertUnprocessable()->assertJsonPath('reason', 'qr_other_center');

        AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->offices->id]);
        $this->offices->update(['archived_at' => now()]);
        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id), ...VISIT_INSIDE])->assertUnprocessable()->assertJsonPath('reason', 'qr_invalid');

        $this->offices->update(['archived_at' => null]);
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote]);
        anaPunches(['q' => punchQr($this->tenant->id, $this->offices->id), ...VISIT_INSIDE])->assertOk()->assertJsonPath('flag', null);
        expect(AttendanceMark::query()->sole())->visit_center_id->toBeNull()->method->toBe(MarkMethod::Remote);
    });
});

describe('returning to work (criterio 5.2)', function (): void {
    beforeEach(function (): void {
        anaPunches()->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 18:00:00', 'America/Mexico_City'));
        anaPunches(['mark_type' => 'end'])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 20:00:00', 'America/Mexico_City'));
    });

    it('asks for the reason of a start after a day closed the same day, and keeps nothing without it', function (): void {
        Log::spy();

        anaPunches()->assertUnprocessable()->assertJsonPath('reason', 'return_reason_required')->assertJsonPath('name', 'Ana López')->assertJsonPath('next', ['start']);

        expect(AttendanceMark::query()->count())->toBe(2);
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'attendance.mark_rejected' && $context['reason'] === 'return_reason_required')->once();
    });

    it('keeps the reason of a return', function (): void {
        anaPunches(['return_reason' => 'Volví a cerrar el inventario.'])->assertOk();

        expect(AttendanceMark::query()->latest('marked_at')->firstOrFail())->return_reason->toBe('Volví a cerrar el inventario.')
            ->method->toBe(MarkMethod::QrAndGeofence)->zone_id->toBe($this->zone->id)->credential_id->toBe($this->device->id)->type->toBe(MarkType::Start);
    });

    it('takes a reason of 500 characters and refuses one of 501 with nothing kept', function (): void {
        anaPunches(['return_reason' => str_repeat('a', 501)])->assertUnprocessable()->assertJsonValidationErrors(['return_reason' => 'motivo del regreso']);
        expect(AttendanceMark::query()->count())->toBe(2);

        anaPunches(['return_reason' => str_repeat('a', 500)])->assertOk();
        expect(AttendanceMark::query()->latest('marked_at')->firstOrFail()->return_reason)->toBe(str_repeat('a', 500));
    });

    it('takes a reason of only spaces as none', function (): void {
        anaPunches(['return_reason' => '   '])->assertUnprocessable()->assertJsonPath('reason', 'return_reason_required');
    });

    it('drops the reason of a start that is no return', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-10 09:00:00', 'America/Mexico_City'));

        anaPunches(['return_reason' => 'Nada que ver.'])->assertOk();

        expect(AttendanceMark::query()->whereNotNull('return_reason')->count())->toBe(0);
    });

    it('asks for no reason of a mark that is not a start: it is refused for its order', function (): void {
        anaPunches(['mark_type' => 'end'])->assertUnprocessable()->assertJsonPath('reason', 'day_not_open');
    });

    it('takes the reason with the code Marcar opened with, after the minutes the person takes to write it', function (): void {
        $qr = punchQr($this->tenant->id, $this->plant->id);
        $session = test()->get(route('attendance.device.punch.show', ['acme', 'q' => $qr]))->assertOk()->getCookie(config()->string('session.cookie'))?->getValue();
        punchWith($this->phone, $this->ana->id, ['q' => $qr, ...PUNCH_INSIDE], $session)->assertUnprocessable()->assertJsonPath('reason', 'return_reason_required');

        // Two minutes writing: the code on screen changed four times.
        $this->travel(2)->minutes();

        punchWith($this->phone, $this->ana->id, ['q' => $qr, ...PUNCH_INSIDE, 'return_reason' => 'Volví a cerrar el inventario.'], $session)->assertOk();
        expect(AttendanceMark::query()->latest('marked_at')->firstOrFail())->return_reason->toBe('Volví a cerrar el inventario.')->method->toBe(MarkMethod::QrAndGeofence);
    });

    it('asks for no reason on the end of a return', function (): void {
        anaPunches(['return_reason' => 'Volví a cerrar el inventario.'])->assertOk();
        $this->travel(1)->hour();

        anaPunches(['mark_type' => 'end', 'return_reason' => 'Ya terminé.'])->assertOk();

        expect(AttendanceMark::query()->latest('marked_at')->firstOrFail()->return_reason)->toBeNull();
    });

    it('asks for the reason only of a mark that would be taken: a wrong code is refused first', function (): void {
        anaPunches(['q' => 'not-a-code'])->assertUnprocessable()->assertJsonPath('reason', 'qr_invalid');
    });
});

/** A mark of Ana's `$minutes` after 09:00 of Monday 9 November, in Mexico City. */
function anaStepMark(MarkType $type, int $minutes = 0): void
{
    AttendanceMark::factory()->create(['tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'employee_id' => test()->ana->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse('2026-11-09 09:00:00', 'America/Mexico_City')->addMinutes($minutes)]);
}

/** Marcar as this test's browser opens it. */
function marcarPage(): TestResponse
{
    return test()->get(route('attendance.device.punch.show', 'acme'));
}

describe('the step Marcar suggests (spec 4)', function (): void {
    it('says early while more than 60 minutes of the schedule are left, measuring the stretch still open as RH would at its end', function (int $worked, bool $early): void {
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        anaStepMark(MarkType::Start);
        anaStepMark(MarkType::BreakStart, 60);
        anaStepMark(MarkType::BreakEnd, 90);
        // 60 minutes worked before the break, the rest after it.
        $this->travelTo(CarbonImmutable::parse('2026-11-09 10:30:00', 'America/Mexico_City')->addMinutes($worked - 60));
        enteredAs($this->ana->id);

        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today.early', $early)
            ->where('today.hadBreak', true)
            ->where('today.returning', false)
            ->where('today.workedMinutes', $worked)
            ->where('today.scheduledMinutes', 480));
    })->with([
        '61 minutes left' => [419, true],
        '60 minutes left' => [420, false],
    ]);

    it('says neither early nor not with no schedule, or on a day the schedule leaves at 0', function (?array $minutes): void {
        if ($minutes !== null) {
            AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'minutes_by_weekday' => $minutes]);
        }
        anaStepMark(MarkType::Start);
        enteredAs($this->ana->id);
        $this->travel(30)->minutes();

        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today.early', null)
            ->where('today.hadBreak', false)
            ->where('today.workedMinutes', 30)
            ->where('today.scheduledMinutes', null));
    })->with([
        'no schedule' => [null],
        'a schedule of 0 on Monday' => [[1 => 0, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0]],
    ]);

    it('gives the person of the session the marks of their day, and nobody the marks of a day not begun', function (): void {
        enteredAs($this->ana->id);
        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today', ['hadBreak' => false, 'early' => null, 'returning' => false, 'marks' => [], 'workedMinutes' => 0, 'scheduledMinutes' => null, 'schedule' => null]));

        anaStepMark(MarkType::Start);
        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today.marks', [['type' => 'start', 'time' => '09:00', 'date' => '2026-11-09', 'clock' => null]]));
    });

    it('gives the person of the session the schedule of today: its minutes and when it starts, none on a rest day', function (?array $starts, array $minutes, ?array $schedule): void {
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'minutes_by_weekday' => $minutes, 'starts_by_weekday' => $starts]);
        enteredAs($this->ana->id);

        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('today.schedule', $schedule));
    })->with([
        'eight hours from 9:00' => [[1 => 540, 2 => 540, 3 => 540, 4 => 540, 5 => 540, 6 => null, 7 => null], [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0], ['minutes' => 480, 'startsAt' => '09:00']],
        'no start set' => [null, [1 => 450, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0], ['minutes' => 450, 'startsAt' => null]],
        'a rest day' => [null, [1 => 0, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0], null],
    ]);

    it('names the center of the person the page greets, to the phone that only remembers the name too, and none to a phone that knows nobody', function (): void {
        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('center', null));

        $known = anaPunches()->assertOk()->getCookie(KnownPerson::COOKIE)?->getValue() ?? throw new LogicException;
        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('center', 'Planta Norte'));

        $this->travel(31)->minutes();
        $this->flushSession();
        $this->withCookie(KnownPerson::COOKIE, $known)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('today', ['hadBreak' => false, 'early' => null, 'returning' => false])->where('center', 'Planta Norte'));

    });

    it('tells a day ended within the window of a return from one to begin', function (): void {
        anaStepMark(MarkType::Start);
        anaStepMark(MarkType::End, 480);
        $this->travelTo(CarbonImmutable::parse('2026-11-09 19:00:00', 'America/Mexico_City'));
        enteredAs($this->ana->id);

        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('today.returning', true)->where('person.next', ['start']));

        $this->travelTo(CarbonImmutable::parse('2026-11-10 08:30:00', 'America/Mexico_City'));
        enteredAs($this->ana->id);
        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('today.returning', false));
    });

    it('gives a phone that only remembers the name the step, never the marks, the hours or the minutes', function (): void {
        $known = anaPunches()->assertOk()->getCookie(KnownPerson::COOKIE)?->getValue() ?? throw new LogicException;
        $this->travel(31)->minutes();
        $this->flushSession();

        $this->withCookie(KnownPerson::COOKIE, $known)->get(route('attendance.device.punch.show', 'acme'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('today', ['hadBreak' => false, 'early' => null, 'returning' => false]));
    });

    it('says nothing of a day to a phone that knows nobody', function (): void {
        marcarPage()->assertInertia(fn (AssertableInertia $page) => $page->where('today', null));
    });
});
