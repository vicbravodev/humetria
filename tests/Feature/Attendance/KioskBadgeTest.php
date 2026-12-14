<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Http\Controllers\KioskBadgeController;
use App\Modules\Attendance\Http\Requests\KioskBadgeRequest;
use App\Modules\Attendance\Http\Requests\KioskStepRequest;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\KioskTicket;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Support\KnownPerson;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\PortalSigning;

mutates(KioskBadgeController::class, KioskTicket::class, KioskBadgeRequest::class, KioskStepRequest::class);

/*
 * The center's tablet with a badge and a PIN (criterios 4.2, 5.1, 5.2 and 5.5, enmienda C): on a screen RH allowed to take
 * marks, a person without a phone identifies with their badge and PIN, chooses their PIN the first time, is sent to sign the agreement,
 * marks with no position (the screen is the place) and answers their current or last week. The screen remembers nobody: each
 * step after the PIN spends a ticket of one use, bound to the screen and the badge. Every way a badge fails gets one answer,
 * and nothing of the person comes before the PIN.
 */
const KIOSK_SECRET = 'a-secret-of-the-screen-kept-in-its-cookie-0123456789';
const BADGE_CODE = 'K7M2Q9XR4T8P';
const BADGE_PIN = '482913';

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $this->badge = WorkerBadge::factory()->withCode(BADGE_CODE)->withPin(BADGE_PIN)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->kiosk = screenAt($this->plant);
});

function screenAt(WorkCenter $center, string $secret = KIOSK_SECRET, bool $mayPunch = true): KioskDevice
{
    return KioskDevice::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'token_hash' => KioskDevice::hashToken($secret), 'activated_at' => now(), 'may_punch' => $mayPunch]);
}

/** @param  array<string, mixed>  $body */
function atTablet(string $step, array $body = [], string $secret = KIOSK_SECRET): TestResponse
{
    // A mark carries where the tablet is, as the screen sends it, unless the test says otherwise (Victor, 2026-12-10).
    $where = $step === 'mark' ? ['lat' => 19.4327, 'lng' => -99.1332, 'accuracy' => 20] : [];

    return test()->withCredentials()->withCookie('attendance_kiosk', $secret)->postJson("/a/acme/kiosk/{$step}", [...$where, ...$body]);
}

/** @param  array<string, mixed>  $body */
function signingAtScreen(string $step, array $body = []): TestResponse
{
    return test()->withCredentials()->withCookie('attendance_kiosk', KIOSK_SECRET)->postJson("/a/acme/sign/{$step}", $body);
}

/** Ana signs the current agreement at «Documentos por firmar» of the same screen, with her badge, PIN and stroke: the acta's id. */
function signAgreementAtTablet(): string
{
    $listed = signingAtScreen('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->assertOk();
    $opened = signingAtScreen('open', ['ticket' => $listed->json('ticket'), 'kind' => 'attendance.agreement', 'reference' => (string) resolve(CurrentAgreement::class)->get()->version])->assertOk();
    signingAtScreen('sign', ['ticket' => $opened->json('ticket'), 'badge' => BADGE_CODE, 'pin' => BADGE_PIN, 'stroke' => PortalSigning::STROKE])->assertOk();

    return Signature::query()->sole()->id;
}

/** Ana identified at the tablet, with the agreement accepted: the ticket of her next step. */
function identified(): string
{
    return atTablet('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->assertOk()->json('ticket');
}

describe('identifying', function (): void {
    it('names the person, their day and what comes next after the badge and the PIN, with a ticket for the next step and nothing kept', function (): void {
        agreementAccepted($this->ana->id);
        Log::spy();

        $response = atTablet('identify', ['badge' => 'k7m2-q9xr-4t8p', 'pin' => BADGE_PIN])->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        expect($response->json())->toMatchArray(['name' => 'Ana López', 'marks' => [], 'next' => ['start'], 'agreement' => null])
            ->and($response->json('ticket'))->toBeString()->toHaveLength(40)
            ->and($response->getCookie('attendance_kiosk'))->toBeNull();
        Log::shouldNotHaveReceived('info', fn (string $event, array $context = []): bool => str_contains((string) json_encode($context), BADGE_CODE) || str_contains((string) json_encode($context), BADGE_PIN));
    });

    it('gives the text of the agreement to a person who has not accepted it', function (): void {
        $agreement = resolve(CurrentAgreement::class)->get();

        expect(atTablet('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->assertOk()->json('agreement'))->toBe(['version' => $agreement->version, 'body' => $agreement->body."\n\nFirmo que leí este acuerdo y que lo acepto."]);
    });

    it('answers every badge that fails the same, with nothing of anyone (criterio 5.5)', function (Closure $arrange, array $body): void {
        $arrange($this);

        atTablet('identify', $body)->assertStatus(422)->assertExactJson(['reason' => 'not_recognized']);
    })->with([
        'an unknown badge' => [fn () => null, ['badge' => 'ZZZZZZZZZZZZ', 'pin' => BADGE_PIN]],
        'a wrong PIN' => [fn () => null, ['badge' => BADGE_CODE, 'pin' => '111111']],
        'a badge with no PIN yet' => [fn (object $test) => $test->badge->update(['pin_hash' => null, 'pin_set_at' => null]), ['badge' => BADGE_CODE, 'pin' => BADGE_PIN]],
        'a revoked badge' => [fn (object $test) => $test->badge->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']), ['badge' => BADGE_CODE, 'pin' => BADGE_PIN]],
        'a locked badge' => [fn (object $test) => $test->badge->update(['locked_until' => now()->addMinutes(10)]), ['badge' => BADGE_CODE, 'pin' => BADGE_PIN]],
        'a person who left' => [fn (object $test) => $test->ana->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]), ['badge' => BADGE_CODE, 'pin' => BADGE_PIN]],
        'a badge of another company' => [function (object $test): void {
            $test->badge->delete();
            $other = EmployeeFactory::new()->create();
            WorkerBadge::factory()->withCode(BADGE_CODE)->withPin(BADGE_PIN)->create(['tenant_id' => $other->tenant_id, 'employee_id' => $other->id]);
        }, ['badge' => BADGE_CODE, 'pin' => BADGE_PIN]],
    ]);

    it('asks for a badge and a PIN of six numbers', function (array $body, string $field): void {
        atTablet('identify', $body)->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'no badge' => [['pin' => BADGE_PIN], 'badge'],
        'a badge too long' => [['badge' => str_repeat('A', 33), 'pin' => BADGE_PIN], 'badge'],
        'no PIN' => [['badge' => BADGE_CODE], 'pin'],
        'five numbers' => [['badge' => BADGE_CODE, 'pin' => '48291'], 'pin'],
        'letters' => [['badge' => BADGE_CODE, 'pin' => '48291a'], 'pin'],
    ]);
});

describe('the screen', function (): void {
    it('answers 404 to anything but a screen of the company in use that RH allowed to take marks, before reading the badge', function (Closure $arrange): void {
        $secret = $arrange($this);

        $this->withCredentials()->withCookie('attendance_kiosk', (string) $secret)->postJson('/a/acme/kiosk/identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->assertNotFound();
        expect($this->badge->refresh()->failed_attempts)->toBe(0);
    })->with([
        'no cookie' => [fn () => ''],
        'an unknown cookie' => [fn () => 'not-a-screen'],
        'a revoked screen' => [function (object $test): string {
            $test->kiosk->update(['revoked_at' => now()]);

            return KIOSK_SECRET;
        }],
        'a screen not allowed to take marks' => [function (object $test): string {
            $test->kiosk->update(['may_punch' => false]);

            return KIOSK_SECRET;
        }],
        'a screen of an archived center' => [function (object $test): string {
            $test->plant->update(['archived_at' => now()]);

            return KIOSK_SECRET;
        }],
        'a screen of another company' => [function (): string {
            $other = Tenant::factory()->create();
            screenAt(WorkCenter::factory()->for($other)->create(), 'the-secret-of-another-company');
            workIn(Tenant::query()->where('slug', 'acme')->sole());

            return 'the-secret-of-another-company';
        }],
    ]);

    it('tells the screen\'s page whether it takes marks with a badge', function (bool $mayPunch): void {
        $this->kiosk->update(['may_punch' => $mayPunch]);

        $this->withCookie('attendance_kiosk', KIOSK_SECRET)->get('/a/acme/kiosk')->assertOk()
            ->assertInertia(fn ($page) => $page->where('mayPunch', $mayPunch)->missing('ticket'));
    })->with([true, false]);

    it('gives the screen\'s page the address of its company, where the steps with the badge go', function (): void {
        $this->withCookie('attendance_kiosk', KIOSK_SECRET)->get('/a/acme/kiosk')->assertOk()
            ->assertInertia(fn ($page) => $page->where('slug', 'acme'));
    });
});

describe('the first time', function (): void {
    beforeEach(function (): void {
        $this->badge->update(['pin_hash' => null, 'pin_set_at' => null]);
    });

    it('lets the person choose their PIN, then gives the agreement to sign at «Documentos por firmar» with the ticket', function (): void {
        $response = atTablet('first', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN, 'pin_confirmation' => BADGE_PIN])->assertOk();

        expect($response->json('name'))->toBe('Ana López')
            ->and($response->json('agreement.version'))->toBe(resolve(CurrentAgreement::class)->get()->version)
            ->and($response->json('ticket'))->toBeString()
            ->and($this->badge->refresh()->pin_hash)->not->toBeNull();

        $acta = signAgreementAtTablet();
        $accepted = atTablet('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->assertOk();
        expect($accepted->json('agreement'))->toBeNull()->and($accepted->json('ticket'))->toBeString()
            ->and(AgreementAcceptance::query()->sole())->signature_id->toBe($acta)->badge_id->toBeNull()->credential_id->toBeNull()
            ->and(Signature::query()->sole())->method->toBe(SignatureMethod::Badge)->badge_id->toBe($this->badge->id);
    });

    it('answers a badge that already has its PIN as any other that fails, and keeps its PIN', function (): void {
        $this->badge->update(['pin_hash' => bcrypt(BADGE_PIN), 'pin_set_at' => now()]);

        atTablet('first', ['badge' => BADGE_CODE, 'pin' => '111111', 'pin_confirmation' => '111111'])->assertStatus(422)->assertExactJson(['reason' => 'not_recognized']);
        atTablet('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->assertOk();
    });

    it('asks for the PIN twice, the same', function (): void {
        atTablet('first', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN, 'pin_confirmation' => '111111'])->assertUnprocessable()->assertJsonValidationErrors('pin');
        expect($this->badge->refresh()->pin_hash)->toBeNull();
    });
});

describe('accepting the agreement', function (): void {
    it('the tablet asks for the agreement through Documentos por firmar: the badge step accepts nothing, and a version no longer current is not signed', function (): void {
        $ticket = identified();

        // The badge step no longer accepts it: the agreement is signed with its acta at «Documentos por firmar».
        expect(Route::has('attendance.device.kiosk.badge.accept'))->toBeFalse();
        // Only the screen's activation link (a GET) answers at that address now: posting there is not allowed, and accepts nothing.
        atTablet('accept', ['ticket' => $ticket, 'version' => 1])->assertMethodNotAllowed();
        expect(AgreementAcceptance::query()->count())->toBe(0);
        $listed = signingAtScreen('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->assertOk();
        expect(collect($listed->json('documents'))->pluck('kind')->all())->toBe(['attendance.agreement']);

        // A version no longer current between reading and signing: nothing is signed, and the new one is listed.
        $opened = signingAtScreen('open', ['ticket' => $listed->json('ticket'), 'kind' => 'attendance.agreement', 'reference' => '1'])->assertOk();
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 36]);
        signingAtScreen('sign', ['ticket' => $opened->json('ticket'), 'badge' => BADGE_CODE, 'pin' => BADGE_PIN, 'stroke' => PortalSigning::STROKE])
            ->assertStatus(422)->assertJsonPath('reason', 'changed');

        expect(AgreementAcceptance::query()->count())->toBe(0)->and(Signature::query()->count())->toBe(0)
            ->and(collect(signingAtScreen('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->json('documents'))->pluck('reference')->all())->toBe(['2']);
    });
});

describe('marking', function (): void {
    beforeEach(function (): void {
        agreementAccepted($this->ana->id);
    });

    it('marks at the screen\'s center with the badge, the screen and where the tablet is, medium evidence, and a new ticket', function (): void {
        $response = atTablet('mark', ['ticket' => identified(), 'type' => 'start'])->assertOk();

        expect($response->json())->toMatchArray(['name' => 'Ana López', 'next' => ['break_start', 'end'], 'flag' => null, 'evidence' => 'medium'])
            ->and($response->json('marks.0'))->toMatchArray(['type' => 'start', 'time' => '12:00'])
            ->and($response->json('ticket'))->toBeString()
            ->and(AttendanceMark::query()->sole())->method->toBe(MarkMethod::KioskBadge)->badge_id->toBe($this->badge->id)->kiosk_id->toBe($this->kiosk->id)
            ->work_center_id->toBe($this->plant->id)->latitude->toBe('19.432700')->longitude->toBe('-99.133200')->accuracy_m->toBe(20.0)
            ->zone_id->toBeNull()->credential_id->toBeNull()->visit_center_id->toBeNull()->away_center_id->toBeNull();
    });

    it('takes no mark when the tablet gave no position, and says so with a new ticket (Victor, 2026-12-10)', function (): void {
        $response = atTablet('mark', ['ticket' => identified(), 'type' => 'start', 'lat' => null, 'lng' => null, 'accuracy' => null])->assertStatus(422);

        expect($response->json('reason'))->toBe('no_location')
            ->and($response->json('ticket'))->toBeString()
            ->and(AttendanceMark::query()->count())->toBe(0);
    });

    it('never opens the person\'s session nor leaves the phone remembering them: the tablet is the center\'s', function (): void {
        atTablet('mark', ['ticket' => identified(), 'type' => 'start'])->assertOk()->assertCookieMissing(KnownPerson::COOKIE);
        atTablet('week', ['ticket' => identified()])->assertOk()->assertCookieMissing(KnownPerson::COOKIE);

        expect(session()->has('worker'))->toBeFalse();
    });

    it('never refuses a return after a day closed the same day, and keeps no reason (criterio 5.2)', function (): void {
        foreach ([[MarkType::Start, '08:00'], [MarkType::End, '10:00']] as [$type, $time]) {
            AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'employee_id' => $this->ana->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse("2026-11-11 {$time}", 'America/Mexico_City')]);
        }

        atTablet('mark', ['ticket' => identified(), 'type' => 'start', 'return_reason' => 'Volví por una entrega.'])->assertOk();

        expect(AttendanceMark::query()->count())->toBe(3)
            ->and(AttendanceMark::query()->whereNotNull('return_reason')->count())->toBe(0);
    });

    it('refuses a mark out of sequence with its reason, the person\'s next steps and a new ticket', function (): void {
        $response = atTablet('mark', ['ticket' => identified(), 'type' => 'end'])->assertStatus(422);

        expect($response->json())->toMatchArray(['reason' => 'day_not_open', 'name' => 'Ana López', 'next' => ['start']])
            ->and($response->json('ticket'))->toBeString()
            ->and(AttendanceMark::query()->count())->toBe(0);
    });

    it('marks «De visita» at a screen of a center enabled for the person (criterio 4.2)', function (): void {
        $port = WorkCenter::factory()->for($this->tenant)->create();
        AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $port->id]);
        screenAt($port, 'the-secret-of-the-port');

        $ticket = atTablet('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN], 'the-secret-of-the-port')->json('ticket');
        atTablet('mark', ['ticket' => $ticket, 'type' => 'start'], 'the-secret-of-the-port')->assertOk()->assertJsonPath('flag', 'visit');

        expect(AttendanceMark::query()->sole())->visit_center_id->toBe($port->id)->work_center_id->toBe($this->plant->id)->away_center_id->toBeNull();
    });

    it('at a screen of a center not enabled for the person, marks «fuera de su centro» where the rules of their own center allow and flag it, and refuses it where they block', function (OutOfZoneRule $rule): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'out_of_zone' => $rule]);
        $store = WorkCenter::factory()->for($this->tenant)->create();
        screenAt($store, 'the-secret-of-the-store');

        $ticket = atTablet('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN], 'the-secret-of-the-store')->json('ticket');
        $response = atTablet('mark', ['ticket' => $ticket, 'type' => 'start'], 'the-secret-of-the-store');

        if ($rule === OutOfZoneRule::AllowAndFlag) {
            $response->assertOk()->assertJsonPath('flag', 'away_center');
            expect(AttendanceMark::query()->sole())->away_center_id->toBe($store->id)->work_center_id->toBe($this->plant->id);
        } else {
            $response->assertStatus(422)->assertJsonPath('reason', 'other_center');
            expect(AttendanceMark::query()->count())->toBe(0);
        }
    })->with([OutOfZoneRule::AllowAndFlag, OutOfZoneRule::Block]);
});

it('refuses the mark of a person who has not accepted the current agreement, with its text and a new ticket', function (): void {
    $ticket = atTablet('identify', ['badge' => BADGE_CODE, 'pin' => BADGE_PIN])->json('ticket');

    $response = atTablet('mark', ['ticket' => $ticket, 'type' => 'start'])->assertStatus(422);

    expect($response->json('reason'))->toBe('agreement_not_accepted')
        ->and($response->json('agreement.body'))->toBe(resolve(CurrentAgreement::class)->get()->body."\n\nFirmo que leí este acuerdo y que lo acepto.")
        ->and($response->json('ticket'))->toBeString()
        ->and(AttendanceMark::query()->count())->toBe(0);
});

describe('the ticket', function (): void {
    beforeEach(function (): void {
        agreementAccepted($this->ana->id);
    });

    it('serves once, at its screen, for a while, while the badge is still good', function (Closure $spoil): void {
        $ticket = identified();
        $secret = $spoil($this, $ticket);

        atTablet('mark', ['ticket' => $ticket, 'type' => 'start'], $secret)->assertStatus(422)->assertExactJson(['reason' => 'start_over']);
        expect(AttendanceMark::query()->count())->toBe(0);
    })->with([
        'spent' => [function (object $test, string $ticket): string {
            atTablet('week', ['ticket' => $ticket])->assertOk();

            return KIOSK_SECRET;
        }],
        'at another screen' => [function (): string {
            screenAt(test()->plant, 'the-secret-of-the-second-screen');

            return 'the-secret-of-the-second-screen';
        }],
        'expired' => [function (object $test): string {
            $test->travel(config()->integer('attendance.kiosk_badge.ticket_seconds') + 1)->seconds();

            return KIOSK_SECRET;
        }],
        'its badge revoked' => [function (object $test): string {
            $test->badge->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);

            return KIOSK_SECRET;
        }],
        'its PIN cleared' => [function (object $test): string {
            $test->badge->update(['pin_hash' => null, 'pin_set_at' => null]);

            return KIOSK_SECRET;
        }],
    ]);

    it('is never a ticket that was not handed out', function (): void {
        atTablet('mark', ['ticket' => str_repeat('a', 40), 'type' => 'start'])->assertStatus(422)->assertExactJson(['reason' => 'start_over']);
    });
});

describe('the week', function (): void {
    beforeEach(function (): void {
        agreementAccepted($this->ana->id);
        foreach (['2026-11-02 09:00' => MarkType::Start, '2026-11-02 17:00' => MarkType::End] as $at => $type) {
            AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($at, 'America/Mexico_City')->utc()]);
        }
    });

    it('shows the last week that is over by default, or the one under way, never where nor whether RH was told of a dispute', function (): void {
        $previous = atTablet('week', ['ticket' => identified()])->assertOk();

        expect($previous->json('week'))->toBe(['start' => '2026-11-02', 'end' => '2026-11-08'])
            ->and($previous->json())->toHaveKeys(['days', 'summary', 'digest', 'status', 'uncoveredDays', 'ticket'])->not->toHaveKey('disputed')
            ->and($previous->json('which'))->toBe('previous')
            ->and($previous->json('days.0.marks.0'))->not->toHaveKeys(['latitude', 'zone', 'location']);

        $current = atTablet('week', ['ticket' => $previous->json('ticket'), 'which' => 'current'])->assertOk();
        expect($current->json('week.start'))->toBe('2026-11-09')->and($current->json('status'))->toBe('open')
            ->and($current->json('canConfirm'))->toBeFalse()->and($current->json('canDispute'))->toBeFalse();
    });

    it('says nothing of the authorization of overtime: the tablet does not change (criterio 2.10)', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        // Tuesday from 8:00 to 19:00: 3 h of overtime, decided.
        foreach (['2026-11-03 08:00' => MarkType::Start, '2026-11-03 19:00' => MarkType::End] as $at => $type) {
            AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($at, 'America/Mexico_City')->utc()]);
        }
        OvertimeDecisionFactory::new()->notAuthorized()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2026-11-03', 'minutes' => 180]);

        $week = atTablet('week', ['ticket' => identified()])->assertOk();

        expect($week->json('days.1.overtimeMinutes'))->toBe(180)
            ->and(array_filter($week->json('days'), fn (array $day): bool => array_key_exists('overtimeApproval', $day)))->toBe([])
            ->and($week->getContent())->not->toContain('Cierre de inventario');
    });

    it('takes only the week under way or the one before', function (): void {
        atTablet('week', ['ticket' => identified(), 'which' => '2026-10-26'])->assertUnprocessable()->assertJsonValidationErrors('which');
    });

    it('confirms the last week with the badge, and the week comes back answered with a new ticket', function (): void {
        $week = atTablet('week', ['ticket' => identified()]);
        expect($week->json('canConfirm'))->toBeTrue();

        $answered = atTablet('week/confirm', ['ticket' => $week->json('ticket'), 'which' => 'previous', 'digest' => $week->json('digest')])->assertOk();

        expect($answered->json('status'))->toBe('confirmed')->and($answered->json('ticket'))->toBeString()
            ->and(WeeklyConfirmation::query()->sole())->status->toBe(WeekStatus::Confirmed)->badge_id->toBe($this->badge->id)->credential_id->toBeNull();
    });

    it('disputes the last week with a reason and the badge', function (): void {
        $week = atTablet('week', ['ticket' => identified()]);

        atTablet('week/dispute', ['ticket' => $week->json('ticket'), 'which' => 'previous', 'digest' => $week->json('digest'), 'reason' => 'El lunes salí a las 18:00, no a las 17:00.'])
            ->assertOk()->assertJsonPath('status', 'disputed')->assertJsonPath('disputeReason', 'El lunes salí a las 18:00, no a las 17:00.');

        expect(WeeklyConfirmation::query()->sole())->badge_id->toBe($this->badge->id);
    });

    it('refuses an answer to a week that changed since it was read, with the week as it is now and a new ticket', function (): void {
        $week = atTablet('week', ['ticket' => identified()]);
        foreach (['2026-11-03 09:00' => MarkType::Start, '2026-11-03 17:00' => MarkType::End] as $at => $type) {
            AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($at, 'America/Mexico_City')->utc()]);
        }

        $refused = atTablet('week/confirm', ['ticket' => $week->json('ticket'), 'which' => 'previous', 'digest' => $week->json('digest')])->assertStatus(422);

        expect($refused->json('reason'))->toBe('week_changed')
            ->and($refused->json('week.digest'))->not->toBe($week->json('digest'))
            ->and($refused->json('ticket'))->toBeString()
            ->and(WeeklyConfirmation::query()->count())->toBe(0);
    });

    it('refuses to confirm the week under way', function (): void {
        $week = atTablet('week', ['ticket' => identified(), 'which' => 'current']);

        atTablet('week/confirm', ['ticket' => $week->json('ticket'), 'which' => 'current', 'digest' => $week->json('digest')])
            ->assertStatus(422)->assertJsonPath('reason', 'week_not_over');
    });
});

it('stops a badge tried over and over at the screen, whatever the PIN', function (): void {
    foreach (range(1, 10) as $try) {
        atTablet('identify', ['badge' => 'ZZZZ-ZZZZ-ZZZZ', 'pin' => '111111'])->assertStatus(422);
    }

    atTablet('identify', ['badge' => 'zzzzzzzzzzzz', 'pin' => '111111'])->assertTooManyRequests();
});
