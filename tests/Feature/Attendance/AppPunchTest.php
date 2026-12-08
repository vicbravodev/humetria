<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Http\Controllers\AppMarkController;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\QrToken;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use App\Modules\WorkerAccess\Support\RequestWorkerApp;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Testing\TestResponse;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\Support\SoftDeviceKey;

mutates(AppMarkController::class, RequestWorkerApp::class);

/** Inside the plant's 50 m zone, and about 111 m north of it, outside (as in PunchTest). */
const APP_INSIDE = ['latitude' => 19.4327, 'longitude' => -99.1332, 'accuracy' => 12];
const APP_OUTSIDE = ['latitude' => 19.4336, 'longitude' => -99.1332, 'accuracy' => 12];

/* Marcar from the app (contract docs/api/marcar.md): the same rules as the web, each mark signed by the phone's key. */
beforeEach(function (): void {
    // Monday 9 November 2026, 09:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-09 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    $this->other = Tenant::factory()->create(['slug' => 'otra']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte', 'timezone' => 'America/Mexico_City']);
    $this->zone = AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $this->phone = new SoftDeviceKey;
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $this->phone->publicKey()]);
    agreementAccepted($this->ana->id, $this->key->id);
    $this->token = AppSessions::open($this->key)['token'];
});

/** @param  array<string, mixed>  $body */
function appPunchApi(string $method, string $path, array $body = [], string $slug = 'acme'): TestResponse
{
    return test()->json($method, "/api/worker/v1/companies/{$slug}/{$path}", $body, ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

function appMarkChallenge(): string
{
    return appPunchApi('POST', 'punch/challenge')->assertOk()->json('challenge');
}

/**
 * The app marks as the contract says: a challenge, the key signs `mark:` and its 32 bytes, and the mark goes with `$body`; by
 * default Ana's start, with the plant's code and inside its zone.
 *
 * @param  array<string, mixed>  $body
 */
function appMarks(array $body = [], ?SoftDeviceKey $phone = null, string $prefix = 'mark:'): TestResponse
{
    $challenge = appMarkChallenge();

    return appPunchApi('POST', 'punch', [
        'type' => 'start',
        'challenge' => $challenge,
        'signature' => ($phone ?? test()->phone)->sign($prefix.Base64UrlSafe::decodeNoPadding($challenge)),
        'qr' => QrToken::issue(test()->tenant->id, test()->plant->id, CarbonImmutable::now()),
        'position' => APP_INSIDE,
        ...$body,
    ]);
}

describe('the screen', function (): void {
    it('answers what the screen of Marcar needs, exactly as the contract says', function (): void {
        appPunchApi('GET', 'punch')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
            'now' => '2026-11-09T15:00:00Z',
            'center' => 'Planta Norte',
            'timezone' => 'America/Mexico_City',
            'mode' => 'onsite',
            'marks' => [],
            'next' => ['start'],
            'qrTypes' => ['start', 'end'],
            'zones' => [['latitude' => 19.4326, 'longitude' => -99.1332, 'radius' => 50]],
            'agreement' => null,
        ]);
    });

    it('gives only the zones of the person\'s own center, for the reminder on arrival', function (): void {
        $warehouse = WorkCenter::factory()->for($this->tenant)->create();
        AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $warehouse->id, 'latitude' => 20.1, 'longitude' => -100.2]);
        $this->zone->update(['name' => 'Acceso norte']);
        AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Patio de carga', 'latitude' => 19.5, 'longitude' => -99.2, 'radius_m' => 120]);

        appPunchApi('GET', 'punch')->assertJsonPath('zones', [
            ['latitude' => 19.4326, 'longitude' => -99.1332, 'radius' => 50],
            ['latitude' => 19.5, 'longitude' => -99.2, 'radius' => 120],
        ]);
    });

    it('gives the marks of the day and what comes next, with nothing of anybody else', function (): void {
        appMarks()->assertCreated();
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bob->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::End, 'marked_at' => now()]);

        appPunchApi('GET', 'punch')->assertJsonPath('marks', [['type' => 'start', 'time' => '09:00', 'date' => '2026-11-09', 'clock' => null]])
            ->assertJsonPath('next', ['break_start', 'end']);
    });

    it('says a remote person is asked for no code and reminded at no place', function (): void {
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote]);

        appPunchApi('GET', 'punch')->assertJsonPath('mode', 'remote')->assertJsonPath('qrTypes', [])->assertJsonPath('zones', []);
    });

    it('gives the agreement to read and sign to a person who has not accepted the current one', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 24]);
        $current = resolve(CurrentAgreement::class)->get();

        appPunchApi('GET', 'punch')->assertJsonPath('agreement', ['version' => $current->version, 'body' => AgreementSignableSource::text($current->body)]);
    });

    it('takes no session without a token', function (): void {
        $this->token = 'nothing';

        appPunchApi('GET', 'punch')->assertUnauthorized()->assertExactJson(['code' => 'session_expired']);
    });

    it('does not exist in another company, nor in one without the registro de jornada', function (): void {
        appPunchApi('GET', 'punch', slug: 'otra')->assertNotFound()->assertExactJson(['code' => 'not_found']);

        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config('app.display_timezone')));

        appPunchApi('GET', 'punch')->assertNotFound()->assertExactJson(['code' => 'not_found']);
    });
});

describe('marking', function (): void {
    it('gives a challenge of 60 seconds', function (): void {
        appPunchApi('POST', 'punch/challenge')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('challengeExpiresAt', '2026-11-09T15:01:00Z');
    });

    it('marks with QR and geofence at the server\'s time, signed by the phone of the session', function (): void {
        appMarks(['time' => '08:00', 'marked_at' => '2020-01-01 08:00:00'])->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
            'marks' => [['type' => 'start', 'time' => '09:00', 'date' => '2026-11-09', 'clock' => null]],
            'next' => ['break_start', 'end'],
            'flag' => null,
            'evidence' => 'strong',
        ]);

        expect(AttendanceMark::query()->sole())->employee_id->toBe($this->ana->id)->type->toBe(MarkType::Start)->method->toBe(MarkMethod::QrAndGeofence)
            ->zone_id->toBe($this->zone->id)->credential_id->toBe($this->key->id)->work_center_id->toBe($this->plant->id)
            ->latitude->toBe('19.432700')->accuracy_m->toBe(12.0)
            ->and(AttendanceMark::query()->sole()->marked_at?->utc()->toDateTimeString())->toBe('2026-11-09 15:00:00');
    });

    it('refuses a mark as the web does, with the reason and the next steps', function (array $body, string $reason): void {
        appMarks($body)->assertUnprocessable()->assertExactJson(['code' => 'mark_rejected', 'reason' => $reason, 'next' => ['start']]);

        expect(AttendanceMark::query()->count())->toBe(0);
    })->with([
        'outside every zone' => [['position' => APP_OUTSIDE], 'outside_zone'],
        'with no position' => [['position' => null], 'no_location'],
        'with no code' => [['qr' => null], 'qr_required'],
        'with a code that is not one' => [['qr' => 'nothing'], 'qr_invalid'],
        'out of sequence' => [['type' => 'end'], 'day_not_open'],
    ]);

    it('tells whose center a code of another one is', function (): void {
        $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas']);

        appMarks(['type' => 'end', 'qr' => QrToken::issue($this->tenant->id, $offices->id, CarbonImmutable::now())])
            ->assertUnprocessable()->assertJsonPath('reason', 'qr_other_center')->assertJsonPath('center', 'Oficinas');
    });

    it('marks a remote person with no code nor position kept', function (): void {
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_mode' => WorkMode::Remote]);

        appMarks(['qr' => null, 'position' => APP_OUTSIDE])->assertCreated()->assertJsonPath('evidence', 'basic');

        expect(AttendanceMark::query()->sole())->method->toBe(MarkMethod::Remote)->latitude->toBeNull();
    });

    it('asks for the agreement first, with its text', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 24]);
        $current = resolve(CurrentAgreement::class)->get();

        appMarks(['position' => APP_OUTSIDE])->assertUnprocessable()->assertExactJson([
            'code' => 'mark_rejected',
            'reason' => 'agreement_not_accepted',
            'next' => ['start'],
            'agreement' => ['version' => $current->version, 'body' => AgreementSignableSource::text($current->body)],
        ]);
    });

    it('takes no mark the phone of the session did not sign for this', function (Closure $phone, string $prefix): void {
        appMarks(phone: $phone(), prefix: $prefix)->assertUnprocessable()->assertExactJson(['code' => 'signature_invalid']);

        expect(AttendanceMark::query()->count())->toBe(0);
    })->with([
        'another key' => [fn (): SoftDeviceKey => new SoftDeviceKey, 'mark:'],
        'a signature to enter' => [fn (): SoftDeviceKey => test()->phone, 'session:'],
        'a signature for the agreement' => [fn (): SoftDeviceKey => test()->phone, 'agreement:'],
    ]);

    it('takes each challenge once, only from the phone it was given to', function (): void {
        $challenge = appMarkChallenge();
        $body = ['type' => 'start', 'challenge' => $challenge, 'signature' => $this->phone->sign('mark:'.Base64UrlSafe::decodeNoPadding($challenge)), 'qr' => QrToken::issue($this->tenant->id, $this->plant->id, CarbonImmutable::now()), 'position' => APP_INSIDE];
        $mine = $this->token;
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $this->token = AppSessions::open(WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bob->id, 'public_key' => $this->phone->publicKey()]))['token'];

        appPunchApi('POST', 'punch', $body)->assertUnprocessable()->assertExactJson(['code' => 'challenge_expired']);

        $this->token = $mine;
        appPunchApi('POST', 'punch', $body)->assertCreated();
        appPunchApi('POST', 'punch', [...$body, 'type' => 'break_start'])->assertUnprocessable()->assertExactJson(['code' => 'challenge_expired']);
    });

    it('takes no challenge after its 60 seconds', function (): void {
        $challenge = appMarkChallenge();
        $this->travel(61)->seconds();

        appPunchApi('POST', 'punch', ['type' => 'start', 'challenge' => $challenge, 'signature' => $this->phone->sign('mark:'.Base64UrlSafe::decodeNoPadding($challenge)), 'qr' => null, 'position' => null])
            ->assertUnprocessable()->assertExactJson(['code' => 'challenge_expired']);
    });

    it('rejects a body that is not a mark', function (array $body): void {
        appMarks($body)->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
    })->with([
        'no type' => [['type' => null]],
        'a type that is not one' => [['type' => 'lunch']],
        'half a position' => [['position' => ['latitude' => 19.4]]],
        'a latitude off the planet' => [['position' => [...APP_INSIDE, 'latitude' => 91]]],
        'a code too long' => [['qr' => str_repeat('a', 129)]],
        'no signature' => [['signature' => null]],
    ]);

    it('does not mark in another company', function (): void {
        appPunchApi('POST', 'punch/challenge', slug: 'otra')->assertNotFound();
    });
});
