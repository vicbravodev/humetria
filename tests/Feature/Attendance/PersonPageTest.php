<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Http\Controllers\PersonController;
use App\Modules\Attendance\Http\Requests\PersonRequest;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\MarkEvidence;
use App\Modules\Attendance\Support\PersonPages;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\PersonWeeks;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendanceOfflineMarkFactory;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia;

mutates(PersonController::class, PersonRequest::class, PersonPages::class, PersonWeeks::class, MarkEvidence::class, PersonWeek::class);

/**
 * The queries of a person's page, whatever the number of their marks, weeks or requests: the panel's own (session, company,
 * roles), the person, their week as «Mi semana» reads it, their last weeks (with the holidays and what the company has, for the days left uncovered), how their marks were taken, their requests in a
 * page, their keys, their badge (criterio 5.5), the agreement and the centers they also mark in (criterio 4.2).
 */
const PERSON_QUERIES = 50;

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the last week that ended is 2 to 8 November.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->zone = AttendanceZone::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Zona almacén A', 'latitude' => 19.432712, 'longitude' => -99.133298]);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    AttendanceSchedule::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'valid_from' => '2026-10-01',
        'starts_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => null, 7 => null],
    ]);
    $this->credential = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
});

/** A mark of `$person` at `$local` (Mexico City), taken in the zone with a QR and their key unless said otherwise. */
function personMark(Employee $person, MarkType $type, string $local, array $with = []): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => $type,
        'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'method' => MarkMethod::QrAndGeofence,
        'zone_id' => test()->zone->id, 'latitude' => '19.432791', 'longitude' => '-99.133377', 'accuracy_m' => 7.6, 'distance_m' => 11.25,
        'credential_id' => test()->credential->id, ...$with,
    ]);
}

/** Ana's page on the week of 2 to 8 November, unless `$query` asks another. */
function personUrl(array $query = [], ?string $employee = null): string
{
    return route('tenant.attendance.people.show', ['acme', $employee ?? test()->ana->id, 'week' => '2026-11-02', ...$query]);
}

/** Ana's week of 2 to 8 November: a full Monday, a Tuesday with no end and out of the zone, and a Wednesday made without a connection. */
function anasWeek(): void
{
    $ana = test()->ana;
    personMark($ana, MarkType::Start, '2026-11-02 07:58');
    personMark($ana, MarkType::End, '2026-11-02 16:40');
    personMark($ana, MarkType::Start, '2026-11-03 08:12', ['method' => MarkMethod::Qr, 'zone_id' => null, 'distance_m' => 7230230.4]);
    $delivery = AttendanceOfflineMarkFactory::new()->accepted()->deviceKey()->createOne([
        'tenant_id' => $ana->tenant_id, 'employee_id' => $ana->id, 'work_center_id' => $ana->work_center_id, 'mark_type' => MarkType::Start,
        'declared_at' => CarbonImmutable::parse('2026-11-04 07:50', 'America/Mexico_City')->utc(),
        'ticket_issued_at' => CarbonImmutable::parse('2026-11-04 06:50', 'America/Mexico_City')->utc(),
        'received_at' => CarbonImmutable::parse('2026-11-04 09:00', 'America/Mexico_City')->utc(),
    ]);
    test()->offline = $delivery->mark_id;
    personMark($ana, MarkType::End, '2026-11-04 16:00', ['method' => MarkMethod::Geofence]);
}

describe('the page', function (): void {
    it('opens on the week under way when none is asked', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.attendance.people.show', ['acme', $this->ana->id]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('week.start', '2026-11-09')->where('week.status', 'open')->where('week.next', null));
    });

    it('shows a person\'s week day by day, with how each mark was taken and never where, to whoever only reads', function (): void {
        anasWeek();
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $response = $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('attendance/person')
            ->where('person', ['id' => $this->ana->id, 'name' => 'Ana López', 'jobTitle' => 'Operadora', 'center' => 'Planta Norte', 'active' => true])
            ->where('week.start', '2026-11-02')
            ->where('week.end', '2026-11-08')
            ->where('week.previous', '2026-10-26')
            ->where('week.next', '2026-11-09')
            ->where('week.status', 'pending')
            ->where('week.days.0.marks.0.time', '07:58')
            ->where('week.days.0.marks.0.qr', 'read')
            ->where('week.days.0.marks.0.location', 'in_zone')
            ->where('week.days.0.marks.0.key', 'passkey')
            ->missing('week.days.0.marks.0.zone')
            ->missing('week.days.0.marks.0.meters')
            ->missing('week.days.0.marks.0.accuracy')
            ->missing('week.days.0.marks.0.located')
            ->where('week.days.0.scheduledStart', 480)
            ->where('week.days.0.tolerance', 10)
            ->where('week.days.1.marks.0.location', 'out_of_zone')
            ->where('week.days.1.missingEnd', true)
            ->where('week.days.2.marks.0.offline', true)
            ->where('week.days.2.marks.0.qr', 'without')
            ->where('week.days.2.marks.0.key', 'device_key')
            ->where('week.days.2.marks.1.qr', 'not_asked')
            ->where('week.days.5.scheduledStart', null)
            ->missing('week.confirmUrl')
            ->missing('week.disputeUrl')
            ->missing('week.previousUrl')
            ->missing('week.nextUrl')
            ->missing('week.digest')
            ->where('canManage', false));

        expect($response->getContent())->not->toContain('19.4327')->not->toContain('-99.133')->not->toContain('latitude')->not->toContain('longitude')
            ->not->toContain('Zona almacén A')->not->toContain('11.25')->not->toContain('7230230')->not->toContain('accuracy')->not->toContain('distance')
            ->not->toContain($this->credential->id)->not->toContain($this->credential->credential_id)->not->toContain('credential')->not->toContain('/me/');
    });

    it('tells whoever only reads that the week was disputed and what was asked, never what the person or RH wrote (criterio v0.12, M4)', function (): void {
        anasWeek();
        $monday = AttendanceMark::query()->where('employee_id', $this->ana->id)->orderBy('marked_at')->firstOrFail();
        AttendanceMark::factory()->correcting($monday)->create(['reason' => 'Fue a consulta médica por su tratamiento.']);
        // Disputed, and resolved by RH: the week is back with the person, with RH's note.
        WeeklyConfirmation::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02', 'disputed_at' => now()->subDay(),
            'reason' => 'El martes salí a las 18:00, no a las 16:00.', 'resolution_note' => 'Revisamos tu martes con tu jefe.', 'resolved_by' => User::factory(), 'resolved_at' => now(),
        ]);
        App\Modules\Attendance\Models\MarkReview::factory()->incorrect('Tu salida real fue a las 15:00.')->create(['tenant_id' => $this->tenant->id, 'mark_id' => $this->offline]);
        CorrectionRequest::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'status' => CorrectionStatus::Rejected, 'resolved_by' => User::factory(), 'resolved_at' => now(),
            'proposed_at' => CarbonImmutable::parse('2026-11-03 16:30', 'America/Mexico_City')->utc(), 'reason' => 'Fui al médico por mi tratamiento.', 'note' => 'Trae el comprobante.',
        ]);
        $read = fn (TenantRole $role) => $this->actingAs(memberOf($this->tenant, $role))->get(personUrl())->assertOk();

        $response = $read(TenantRole::Viewer)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.status', 'pending')
            ->where('week.disputed', true)
            ->where('week.disputeReason', null)
            ->where('week.resolution', null)
            ->where('week.days.0.marks.0.corrected', true)
            ->where('week.days.0.marks.0.reason', null)
            ->where('week.days.2.marks.0.review', 'incorrect')
            ->where('week.days.2.marks.0.reviewNote', null)
            ->where('week.requests.0.status', 'rejected')
            ->where('week.requests.0.note', null)
            ->where('corrections.data.0.status', 'rejected')
            ->where('corrections.data.0.reason', null)
            ->where('corrections.data.0.note', null));

        expect($response->getContent())->not->toContain('El martes salí')->not->toContain('Revisamos tu martes')->not->toContain('Tu salida real')
            ->not->toContain('tratamiento')->not->toContain('comprobante');

        $read(TenantRole::Hr)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.disputed', true)
            ->where('week.disputeReason', 'El martes salí a las 18:00, no a las 16:00.')
            ->where('week.resolution', 'Revisamos tu martes con tu jefe.')
            ->where('week.days.0.marks.0.reason', 'Fue a consulta médica por su tratamiento.')
            ->where('week.days.2.marks.0.reviewNote', 'Tu salida real fue a las 15:00.')
            ->where('week.requests.0.note', 'Trae el comprobante.')
            ->where('corrections.data.0.reason', 'Fui al médico por mi tratamiento.')
            ->where('corrections.data.0.note', 'Trae el comprobante.'));
    });

    it('says a week was never disputed', function (): void {
        anasWeek();
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('week.disputed', false));
    });

    it('gives whoever manages the registro the zone and the meters of each mark, never its coordinates', function (): void {
        anasWeek();
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $response = $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canManage', true)
            ->where('week.days.0.marks.0.zone', 'Zona almacén A')
            ->where('week.days.0.marks.0.meters', 11)
            ->where('week.days.0.marks.0.accuracy', 8)
            ->where('week.days.0.marks.0.located', true)
            ->where('week.days.1.marks.0.zone', null)
            ->where('week.days.1.marks.0.meters', 7230230));

        expect($response->getContent())->not->toContain('19.4327')->not->toContain('-99.133')->not->toContain('latitude')->not->toContain('longitude')
            ->not->toContain($this->credential->id);
    });

    it('tells which centers the person also marks in, by name and in the order RH chose, never their base nor an archived one (criterio 4.2)', function (TenantRole $role): void {
        $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Tijuana']);
        $closed = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Bodega cerrada', 'archived_at' => now()]);
        $port = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Puerto Ensenada']);
        foreach ([$port, $closed, $offices] as $center) {
            AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $center->id]);
        }
        $this->actingAs(memberOf($this->tenant, $role));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('alsoMarksIn.base', $this->plant->id)
            ->where('alsoMarksIn.centers', [
                ['value' => $port->id, 'label' => 'Puerto Ensenada'],
                ['value' => $offices->id, 'label' => 'Oficinas Tijuana'],
            ]));
    })->with([TenantRole::Viewer, TenantRole::Hr]);

    it('says the person marks only in their own center when RH enabled none', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('alsoMarksIn.centers', []));
    });

    it('names the center enabled for the person where a mark was taken on a visit, to whoever reads, and nothing on the rest (criterio 6.1)', function (TenantRole $role): void {
        $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Tijuana']);
        personMark($this->ana, MarkType::Start, '2026-11-02 08:00', ['visit_center_id' => $offices->id, 'zone_id' => null]);
        personMark($this->ana, MarkType::Start, '2026-11-03 08:00');
        $this->actingAs(memberOf($this->tenant, $role));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.visit', 'Oficinas Tijuana')
            ->missing('week.days.1.marks.0.visit'));
    })->with([TenantRole::Viewer, TenantRole::Hr]);

    it('measures the lateness of a day started on a visit with the visited center\'s clock (criterio 2.6, decisión del dueño 2026-12-02)', function (): void {
        $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Tijuana', 'timezone' => 'America/Tijuana']);
        // 08:00 of Tijuana is 10:00 in Mexico City: on time there, two hours late by the base's clock.
        personMark($this->ana, MarkType::Start, '2026-11-02 10:00', ['visit_center_id' => $offices->id, 'zone_id' => null]);
        personMark($this->ana, MarkType::Start, '2026-11-03 10:00');
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.time', '10:00')
            ->where('week.days.0.lateMinutes', 0)
            ->where('week.days.1.lateMinutes', 120));
    });

    it('reads the tolerance of the person\'s base center, also on a visit to a center with none (criterio 4.1)', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'late_tolerance_minutes' => 10, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 20]);
        $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Centro']);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $offices->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 0]);
        personMark($this->ana, MarkType::Start, '2026-11-02 08:15');
        personMark($this->ana, MarkType::Start, '2026-11-03 08:15', ['visit_center_id' => $offices->id, 'zone_id' => null]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.tolerance', 20)
            ->where('week.days.0.lateMinutes', 0)
            ->where('week.days.1.tolerance', 20)
            ->where('week.days.1.lateMinutes', 0));
    });

    it('places the start agreed of a day started on a visit at the base\'s clock, with the visited center, for la línea del día (criterio 2.6)', function (): void {
        $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Tijuana', 'timezone' => 'America/Tijuana']);
        $twin = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Bodega Centro', 'timezone' => 'America/Mexico_City']);
        // 08:00 of Tijuana is 10:00 in Mexico City: the line, at the base's clock, draws the start agreed there.
        personMark($this->ana, MarkType::Start, '2026-11-02 10:00', ['visit_center_id' => $offices->id, 'zone_id' => null]);
        personMark($this->ana, MarkType::Start, '2026-11-03 08:00');
        personMark($this->ana, MarkType::Start, '2026-11-04 08:00', ['visit_center_id' => $twin->id, 'zone_id' => null]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.scheduledStart', 480)
            ->where('week.days.0.visitStart', ['center' => 'Oficinas Tijuana', 'at' => 600])
            ->where('week.days.1.visitStart', null)
            // A visit to a center on the same clock moves nothing.
            ->where('week.days.2.visitStart', null)
            ->where('week.days.5.visitStart', null));
    });

    it('says what each method proves of the QR and of the place, and a correction says neither', function (MarkMethod $method, array $with, ?string $qr, ?string $location): void {
        $mark = personMark($this->ana, MarkType::Start, '2026-11-02 08:00', $method === MarkMethod::Correction ? [] : ['method' => $method, ...$with]);

        if ($method === MarkMethod::Correction) {
            AttendanceMark::factory()->correcting($mark)->create(['marked_at' => $mark->marked_at?->subMinutes(30)]);
        }

        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.qr', $qr)
            ->where('week.days.0.marks.0.location', $location)
            ->where('week.days.0.marks.0.key', $method === MarkMethod::Correction ? null : 'passkey'));
    })->with([
        'QR and zone' => [MarkMethod::QrAndGeofence, [], 'read', 'in_zone'],
        'zone without a QR' => [MarkMethod::Geofence, [], 'not_asked', 'in_zone'],
        'QR out of the zone' => [MarkMethod::Qr, ['zone_id' => null], 'read', 'out_of_zone'],
        'QR in a center with no zones' => [MarkMethod::Qr, ['zone_id' => null, 'distance_m' => null], 'read', 'no_zones'],
        'QR with no position' => [MarkMethod::Qr, ['zone_id' => null, 'distance_m' => null, 'latitude' => null, 'longitude' => null], 'read', 'unlocated'],
        'remote' => [MarkMethod::Remote, ['zone_id' => null], 'not_asked', 'remote'],
        // No zone is asked of trusted staff by the browser (criterio 4.4): never a missing position (#240, 3.3.1).
        'trusted browser' => [MarkMethod::TrustedBrowser, ['zone_id' => null, 'distance_m' => null, 'latitude' => null, 'longitude' => null], 'not_asked', 'not_asked'],
        'field' => [MarkMethod::Field, ['zone_id' => null], 'not_asked', 'field'],
        'field with no position' => [MarkMethod::FieldUnlocated, ['zone_id' => null], 'not_asked', 'field'],
        'another center' => [MarkMethod::Qr, ['zone_id' => null, 'away_center_id' => fn () => WorkCenter::factory()->for(test()->tenant)->create()->id], 'read', 'away'],
        'RH\'s correction' => [MarkMethod::Correction, [], null, null],
    ]);

    it('says a mark at the center\'s tablet was signed with a badge, asked no code, and its place is the screen, to whoever reads (criterio 6.1)', function (TenantRole $role): void {
        $badge = WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $kiosk = KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        personMark($this->ana, MarkType::Start, '2026-11-02 08:00', ['method' => MarkMethod::KioskBadge, 'credential_id' => null, 'badge_id' => $badge->id, 'kiosk_id' => $kiosk->id, 'zone_id' => null, 'latitude' => null, 'longitude' => null, 'accuracy_m' => null, 'distance_m' => null]);
        $this->actingAs(memberOf($this->tenant, $role));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.qr', 'not_asked')
            ->where('week.days.0.marks.0.location', 'kiosk')
            ->where('week.days.0.marks.0.key', 'badge'));
    })->with([TenantRole::Viewer, TenantRole::Hr]);

    it('tells a mark made without a connection where no position was asked from one whose position is missing (criterio 3.3.1)', function (): void {
        $offline = fn (string $local, array $flags) => AttendanceOfflineMarkFactory::new()->accepted()->flagged(...$flags)->createOne([
            'tenant_id' => $this->ana->tenant_id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->ana->work_center_id, 'mark_type' => MarkType::Start,
            'declared_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
            'ticket_issued_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->subHour()->utc(),
            'received_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->addHour()->utc(),
        ]);
        // Working from home that day: no position is taken, nor flagged. The other one had none to send.
        $offline('2026-11-02 08:00', []);
        $offline('2026-11-03 08:00', [App\Modules\Attendance\Enums\ReviewFlag::NoPosition]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.location', 'not_asked')
            ->where('week.days.0.marks.0.located', false)
            ->where('week.days.1.marks.0.location', 'unlocated'));
    });

    it('says the position of a mark was erased once its company\'s retention passed, never that it fell out of a zone (criterio 7.2)', function (): void {
        // Received 13 months ago and its position forgotten at 12; another one 11 months ago never had one.
        $old = CarbonImmutable::parse('2025-10-06 08:00', 'America/Mexico_City');
        $young = CarbonImmutable::parse('2025-12-08 08:00', 'America/Mexico_City');
        $forgotten = ['zone_id' => null, 'distance_m' => null, 'accuracy_m' => null, 'latitude' => null, 'longitude' => null];
        personMark($this->ana, MarkType::Start, $old->toDateTimeString(), [...$forgotten, 'created_at' => $old->utc()]);
        personMark($this->ana, MarkType::Start, $young->toDateTimeString(), ['method' => MarkMethod::Qr, ...$forgotten, 'created_at' => $young->utc()]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl(['week' => '2025-10-06']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.location', 'erased')
            ->where('week.days.0.marks.0.located', false));
        $this->get(personUrl(['week' => '2025-12-08']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.location', 'unlocated'));
    });

    it('says no key for a mark signed by none, and the meters only of a mark that has them', function (): void {
        personMark($this->ana, MarkType::Start, '2026-11-02 08:00', ['credential_id' => null, 'distance_m' => null, 'accuracy_m' => null, 'latitude' => null, 'longitude' => null]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Owner));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.key', null)
            ->where('week.days.0.marks.0.meters', null)
            ->where('week.days.0.marks.0.accuracy', null)
            ->where('week.days.0.marks.0.located', false));
    });

    it('opens the week asked for, the one under way with no next one', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl(['week' => '2026-11-12']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.start', '2026-11-09')
            ->where('week.previous', '2026-11-02')
            ->where('week.next', null)
            ->where('week.status', 'open'));
    });

    it('costs a fixed number of queries for a week with every kind of mark', function (): void {
        anasWeek();
        CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->expectsDatabaseQueryCount(PERSON_QUERIES);
        $this->get(personUrl())->assertOk();
    });

    it('costs one query more for each read of the base center\'s rules when the company lets its centers change them (criterio 4.1)', function (): void {
        anasWeek();
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 20]);
        CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        // The page's tolerance and «Mi semana»'s, each with the centers' rows.
        $this->expectsDatabaseQueryCount(PERSON_QUERIES + 2);
        $this->get(personUrl())->assertOk();
    });

    it('costs one query more for the decisions of a week with overtime when the base center asks to authorize it (criterio 2.10)', function (): void {
        anasWeek();
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
        CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->expectsDatabaseQueryCount(PERSON_QUERIES + 1);
        $this->get(personUrl())->assertOk();
    });

    it('costs no more when the person also marks in other centers:their names come with the company\'s centers already read', function (): void {
        anasWeek();
        AttendancePersonCenter::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->expectsDatabaseQueryCount(PERSON_QUERIES);
        $this->get(personUrl())->assertOk();
    });

    it('costs no more with every week busy, requests and marks made without a connection', function (): void {
        anasWeek();
        foreach (range(1, 7) as $weeks) {
            $monday = CarbonImmutable::parse('2026-11-02')->subWeeks($weeks);
            personMark($this->ana, MarkType::Start, $monday->format('Y-m-d').' 08:00');
            personMark($this->ana, MarkType::End, $monday->format('Y-m-d').' 17:00');
        }
        CorrectionRequest::factory()->count(3)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->expectsDatabaseQueryCount(PERSON_QUERIES);
        $this->get(personUrl())->assertOk();
    });
});

describe('the authorization of overtime (criterio 2.10)', function (): void {
    it('tells on each day with overtime where its authorization stands, the reason only to whoever manages the registro', function (TenantRole $role, ?string $reason): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
        // Monday 42 min of overtime, Tuesday with no end, Thursday 3 h decided.
        anasWeek();
        personMark($this->ana, MarkType::Start, '2026-11-05 08:00');
        personMark($this->ana, MarkType::End, '2026-11-05 19:00');
        OvertimeDecisionFactory::new()->notAuthorized()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2026-11-05', 'minutes' => 180, 'reason' => 'No había pedido de trabajo.',
        ]);
        $this->actingAs(memberOf($this->tenant, $role));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.overtimeMinutes', 42)
            ->where('week.days.0.overtimeApproval', ['status' => 'pending', 'reason' => null])
            ->where('week.days.1.overtimeApproval', null)
            ->where('week.days.3.overtimeMinutes', 180)
            ->where('week.days.3.overtimeApproval', ['status' => 'not_authorized', 'reason' => $reason])
            ->where('week.days.4.overtimeApproval', null)
            ->where('canManage', $role !== TenantRole::Viewer));
    })->with([
        'RH' => [TenantRole::Hr, 'No había pedido de trabajo.'],
        'whoever only reads' => [TenantRole::Viewer, null],
    ]);

    it('lets RH decide a day from the page, which comes back with the day decided', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
        anasWeek();
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->from(personUrl())->post(route('tenant.attendance.overtime.decide', 'acme'), [
            'days' => [['employee_id' => $this->ana->id, 'date' => '2026-11-02', 'minutes' => 42]], 'decision' => 'authorized', 'reason' => 'Cierre de inventario.',
        ])->assertRedirect(personUrl());

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.overtimeApproval', ['status' => 'authorized', 'reason' => 'Cierre de inventario.']));
    });

    it('says nothing of authorizing when the person\'s base center does not ask it', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'overtime_requires_authorization' => false]);
        anasWeek();
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.overtimeMinutes', 42)
            ->where('week.days.0.overtimeApproval', null));
    });
});

describe('the last eight weeks', function (): void {
    it('sums each of the eight weeks up to the one in view, the newest first, with what is left to resolve and the answer', function (): void {
        anasWeek();
        personMark($this->ana, MarkType::Start, '2026-10-27 08:00');
        personMark($this->ana, MarkType::End, '2026-10-27 18:00');
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-10-26']);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('weeks', 8)
            ->where('weeks.0.start', '2026-11-02')
            ->where('weeks.0.end', '2026-11-08')
            ->where('weeks.0.status', 'pending')
            // Monday 8 h 42 and Wednesday 8 h 10 against 8 h agreed; Tuesday has no end.
            ->where('weeks.0.ordinaryMinutes', 960)
            ->where('weeks.0.overtimeMinutes', 52)
            ->where('weeks.0.missingEnds', 1)
            ->where('weeks.0.toVerify', 1)
            ->where('weeks.0.days.0', ['worked' => 522, 'overtime' => 42, 'absent' => false])
            ->where('weeks.1.start', '2026-10-26')
            ->where('weeks.1.status', 'confirmed')
            ->where('weeks.1.ordinaryMinutes', 480)
            ->where('weeks.1.overtimeMinutes', 120)
            ->where('weeks.1.days.1', ['worked' => 600, 'overtime' => 120, 'absent' => false])
            ->where('weeks.1.missingEnds', 0)
            ->where('weeks.1.toVerify', 0)
            ->where('weeks.7.start', '2026-09-14')
            ->where('weeks.7.ordinaryMinutes', 0));
    });

    it('says of each week the internal cap it went past, read today also in past weeks, the exact cap not passed (criterio 2.3)', function (): void {
        // 52 min of overtime the week of 2 November, 2 h the one before.
        anasWeek();
        personMark($this->ana, MarkType::Start, '2026-10-27 08:00');
        personMark($this->ana, MarkType::End, '2026-10-27 18:00');
        $policy = AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'internal_overtime_cap_hours' => 1]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('weeks.0.overInternalCap', null)
            ->where('weeks.1.overInternalCap', 1)
            ->where('weeks.2.overInternalCap', null));
        $policy->update(['internal_overtime_cap_hours' => 2]);
        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('weeks.1.overInternalCap', null));
        $policy->update(['internal_overtime_cap_hours' => null]);
        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('weeks.1.overInternalCap', null));
    });

    it('reads the internal cap of the person\'s base center, also when it has none over the company\'s (criterio 2.3)', function (?int $own, ?int $over): void {
        personMark($this->ana, MarkType::Start, '2026-10-27 08:00');
        personMark($this->ana, MarkType::End, '2026-10-27 18:00');
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'internal_overtime_cap_hours' => 3]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Field, 'internal_overtime_cap_hours' => $own]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('weeks.1.overInternalCap', $over));
    })->with([
        'its own, also in the field' => [1, 1],
        'none of its own: the company\'s' => [null, null],
        'no cap' => [0, null],
    ]);

    it('starts at the week the person was hired in, keeping an earlier one with marks', function (string $hiredOn): void {
        $this->ana->update(['hired_on' => $hiredOn]);
        personMark($this->ana, MarkType::Start, '2026-09-29 08:00');
        personMark($this->ana, MarkType::End, '2026-09-29 16:00');
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('weeks', fn ($weeks) => collect($weeks)->pluck('start')->all() === ['2026-11-02', '2026-10-26', '2026-10-19', '2026-10-12', '2026-09-28'])
            ->where('weeksSince', $hiredOn));
    })->with(['the Monday of its week' => ['2026-10-12'], 'the Sunday of its week' => ['2026-10-18']]);

    it('shows eight weeks to whoever has no hire date, and says no start of theirs', function (): void {
        $this->ana->update(['hired_on' => null]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->has('weeks', 8)->where('weeksSince', null));
    });

    it('says Sin marcas of a week that ended with none, with the days left uncovered when a schedule was in force', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('weeks.2.start', '2026-10-19')
            ->where('weeks.2.status', 'no_marks')
            ->where('weeks.2.uncoveredDays', 5)
            // Ana's schedule starts on 1 October: nothing was agreed for the weeks before it.
            ->where('weeks.7.status', 'no_marks')
            ->where('weeks.7.uncoveredDays', 0));
    });

    it('counts no uncovered day for a company without Vacaciones y permisos, where nobody can justify one', function (): void {
        resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config()->string('app.display_timezone')));
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('weeks.2.status', 'no_marks')->where('weeks.2.uncoveredDays', 0));
    });

    it('does not count as missing the end of the day still open now', function (): void {
        personMark($this->ana, MarkType::Start, '2026-11-11 08:00');
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl(['week' => '2026-11-11']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('weeks.0.start', '2026-11-09')
            ->where('weeks.0.missingEnds', 0));
    });
});

describe('the requests and the schedule', function (): void {
    it('lists the person\'s requests newest first, ten at a time, with how many wait', function (): void {
        CorrectionRequest::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'status' => CorrectionStatus::Rejected, 'resolved_by' => User::factory(), 'resolved_at' => now(),
            'created_at' => now()->subDays(3), 'proposed_at' => CarbonImmutable::parse('2026-11-03 16:30', 'America/Mexico_City')->utc(), 'note' => 'Ese día no viniste.',
        ]);
        CorrectionRequest::factory()->count(10)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'created_at' => now()->subDay()]);
        CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id]);
        // Whoever manages the registro: only they read what the person asked and RH answered (criterio v0.12, M4).
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl(['corrections' => 2]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pendingCorrections', 10)
            ->where('corrections.total', 11)
            ->where('corrections.per_page', 10)
            ->where('corrections.data.0.status', 'rejected')
            ->where('corrections.data.0.type', 'start')
            ->where('corrections.data.0.date', '2026-11-03')
            ->where('corrections.data.0.time', '16:30')
            ->where('corrections.data.0.reason', 'Olvidé marcar mi entrada.')
            ->where('corrections.data.0.note', 'Ese día no viniste.')
            ->where('corrections.data.0.askedAt', '2026-11-08'));
    });

    it('says when the schedule starts, seen from a week before it', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        // Ana's only schedule starts on 1 October.
        $this->get(personUrl(['week' => '2026-09-14']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('schedule.days', null)->where('schedule.startsOn', '2026-10-01'));
        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('schedule.startsOn', null));
    });

    it('sets the agreed schedule beside what the person did on average in the last four weeks', function (): void {
        foreach (['2026-10-12', '2026-10-19', '2026-10-26', '2026-11-02'] as $index => $monday) {
            personMark($this->ana, MarkType::Start, "{$monday} 08:0{$index}");
            personMark($this->ana, MarkType::End, "{$monday} 17:00");
        }
        // Older than the four weeks: left out of the average.
        personMark($this->ana, MarkType::Start, '2026-10-05 11:00');
        personMark($this->ana, MarkType::End, '2026-10-05 19:00');
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('schedule.validFrom', '2026-10-01')
            ->where('schedule.remote', false)
            ->where('schedule.days.0', ['minutes' => 480, 'start' => 480])
            ->where('schedule.days.5', ['minutes' => 0, 'start' => null])
            ->where('schedule.real.0', ['start' => 482, 'end' => 1020, 'days' => 4])
            ->where('schedule.real.1', ['start' => null, 'end' => null, 'days' => 0]));
    });

    it('gives no start date to a schedule that applies since always', function (): void {
        AttendanceSchedule::query()->update(['valid_from' => AttendanceSchedule::SINCE_ALWAYS]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('schedule.validFrom', null)->where('schedule.days.0.minutes', 480));
    });

    it('says when the person has no agreed schedule', function (): void {
        AttendanceSchedule::query()->delete();
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('schedule.days', null)->where('schedule.validFrom', null));
    });
});

describe('the badge (criterio 5.5)', function (): void {
    it('says since when the person has a badge, whether they chose their PIN and until when it is locked, never its code', function (TenantRole $role): void {
        $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'locked_until' => now()->addMinutes(10)]);
        $this->actingAs(memberOf($this->tenant, $role));

        $response = $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('badge', ['issuedAt' => $badge->created_at?->toIso8601String(), 'pinChosen' => true, 'lockedUntil' => '2026-11-11T18:10:00+00:00']));
        expect($response->getContent())->not->toContain('K7M2Q9XR4T8P')->not->toContain($badge->code_hash)->not->toContain((string) $badge->pin_hash);
    })->with([TenantRole::Viewer, TenantRole::Hr]);

    it('says the person has no badge when theirs was revoked, and no lock once it passed', function (): void {
        WorkerBadge::factory()->withPin()->revoked()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('badge', null));

        WorkerBadge::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'locked_until' => now()->subMinute()]);
        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('badge.pinChosen', false)->where('badge.lockedUntil', null));
    });
});

describe('who signed (criterio 6.1)', function (): void {
    it('says when the agreement was accepted and the week answered with a badge and a PIN at the center\'s tablet, never the badge', function (): void {
        $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        AgreementAcceptance::query()->create(['tenant_id' => $this->tenant->id, 'agreement_id' => resolve(CurrentAgreement::class)->get()->id, 'employee_id' => $this->ana->id, 'badge_id' => $badge->id, 'accepted_at' => now()]);
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02', 'credential_id' => null, 'badge_id' => $badge->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $response = $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agreementWithBadge', true)
            ->where('week.answeredWithBadge', true));
        expect($response->getContent())->not->toContain('K7M2Q9XR4T8P')->not->toContain($badge->id);
    });

    it('says neither when the agreement was accepted and the week answered with a key', function (): void {
        AgreementAcceptance::query()->create(['tenant_id' => $this->tenant->id, 'agreement_id' => resolve(CurrentAgreement::class)->get()->id, 'employee_id' => $this->ana->id, 'credential_id' => $this->credential->id, 'accepted_at' => now()]);
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agreementWithBadge', false)
            ->where('week.answeredWithBadge', false));
    });

    it('says neither before the person accepted or answered', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agreementVersion', null)
            ->where('agreementWithBadge', false)
            ->where('week.answeredWithBadge', false));
    });
});

describe('who may open it', function (): void {
    it('is closed to a member who may not read the registro', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Committee))->get(personUrl())->assertForbidden();
    });

    it('is a 404 for a person of another company, one that does not exist, or not an id', function (): void {
        $other = Tenant::factory()->create();
        $outsider = EmployeeFactory::new()->create(['tenant_id' => $other->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Owner));

        $this->get(personUrl(employee: $outsider->id))->assertNotFound();
        $this->get(personUrl(employee: '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c'))->assertNotFound();
        $this->get('/admin/acme/attendance/people/not-an-id')->assertNotFound();
    });

    it('shows a person who left, as such', function (): void {
        $this->ana->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('person.active', false));
    });
});

describe('a week away (#240)', function (): void {
    it('says Ausente, not Sin confirmar, of a week that ended with the person away and nothing marked, in the week and in the eight', function (): void {
        App\Modules\Leave\Models\LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-06', 'working_days' => 5]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.status', 'away')
            ->where('weeks.0.start', '2026-11-02')
            ->where('weeks.0.status', 'away')
            ->where('weeks.1.status', 'no_marks'));
    });

    it('keeps the week in course open and a week worked while away waiting for its answer', function (): void {
        App\Modules\Leave\Models\LeaveRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-10', 'working_days' => 7]);
        personMark($this->ana, MarkType::Start, '2026-11-04 08:00');
        personMark($this->ana, MarkType::End, '2026-11-04 12:00');
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('week.status', 'pending')->where('weeks.0.status', 'pending'));
        $this->get(personUrl(['week' => '2026-11-09']))->assertInertia(fn (AssertableInertia $page) => $page->where('week.status', 'open')->where('weeks.0.status', 'open'));
    });
});

describe('returning to work (criterio 5.2)', function (): void {
    /** Monday: a day closed at 16:40, then back at 19:00 until 21:00, with the reason the person wrote; Tuesday a new day. */
    function anasReturn(array $with = []): AttendanceMark
    {
        $ana = test()->ana;
        personMark($ana, MarkType::Start, '2026-11-02 07:58');
        personMark($ana, MarkType::End, '2026-11-02 16:40');
        $back = personMark($ana, MarkType::Start, '2026-11-02 19:00', ['return_reason' => 'Volví a cerrar el inventario.', ...$with]);
        personMark($ana, MarkType::End, '2026-11-02 21:00');
        personMark($ana, MarkType::Start, '2026-11-03 08:00');

        return $back;
    }

    it('says of a start after a day closed with its end that the person returned to work, to whoever only reads, never why', function (): void {
        anasReturn();
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $response = $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.returned', false)
            ->where('week.days.0.marks.1.returned', false)
            ->where('week.days.0.marks.2.returned', true)
            ->where('week.days.0.marks.3.returned', false)
            ->where('week.days.1.marks.0.returned', false));

        expect($response->getContent())->not->toContain('cerrar el inventario');
    });

    it('tells a return whose closed day belongs to the week before', function (): void {
        // Sunday from 20:00 to 23:30, back at 2:00 on Monday: 2 h 30 min later, with no shift starting near.
        personMark($this->ana, MarkType::Start, '2026-11-01 20:00');
        personMark($this->ana, MarkType::End, '2026-11-01 23:30');
        personMark($this->ana, MarkType::Start, '2026-11-02 02:00');
        personMark($this->ana, MarkType::End, '2026-11-02 04:00');
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('week.days.0.marks.0.returned', true));
    });

    it('tells a return made at the center\'s tablet, without a connection or corrected by RH, which never ask why', function (MarkMethod $method): void {
        $back = anasReturn(['return_reason' => null, ...match ($method) {
            MarkMethod::KioskBadge => [
                'method' => $method, 'credential_id' => null, 'zone_id' => null, 'latitude' => null, 'longitude' => null, 'accuracy_m' => null, 'distance_m' => null,
                'badge_id' => WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id])->id,
                'kiosk_id' => KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id])->id,
            ],
            default => ['method' => $method],
        }]);
        if ($method === MarkMethod::QrAndGeofence) {
            AttendanceMark::factory()->correcting($back)->create(['marked_at' => $back->marked_at?->addMinutes(30)]);
        }
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.2.returned', true)
            ->where('week.days.0.marks.3.returned', false));
    })->with([
        'at the tablet' => [MarkMethod::KioskBadge],
        'without a connection' => [MarkMethod::OfflineDeclared],
        'corrected by RH' => [MarkMethod::QrAndGeofence],
    ]);

    it('says no return when the end before it was voided, nor of a start after one still open', function (): void {
        personMark($this->ana, MarkType::Start, '2026-11-02 07:58');
        $end = personMark($this->ana, MarkType::End, '2026-11-02 16:40');
        personMark($this->ana, MarkType::Start, '2026-11-02 19:00');
        AttendanceMark::factory()->correcting($end)->create(['marked_at' => null]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.0.returned', false)
            ->where('week.days.0.marks.1.returned', false));
    });

    it('gives the reason of a return only to whoever manages the registro (criterio 5.2)', function (TenantRole $role, ?string $reason): void {
        anasReturn();
        $this->actingAs(memberOf($this->tenant, $role));

        $response = $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.2.returnReason', $reason)
            ->where('week.days.0.marks.0.returnReason', null)
            ->where('week.days.1.marks.0.returnReason', null));

        expect(str_contains((string) $response->getContent(), 'cerrar el inventario'))->toBe($reason !== null);
    })->with([
        'who manages it' => [TenantRole::Hr, 'Volví a cerrar el inventario.'],
        'who only reads it' => [TenantRole::Viewer, null],
    ]);

    it('reads the reason of a return RH corrected, twice, from the mark the person made', function (): void {
        $back = anasReturn();
        $once = AttendanceMark::factory()->correcting($back)->create(['marked_at' => $back->marked_at?->addMinutes(10)]);
        AttendanceMark::factory()->correcting($once)->create(['marked_at' => $back->marked_at?->addMinutes(20)]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('week.days.0.marks.2.time', '19:20')
            ->where('week.days.0.marks.2.returnReason', 'Volví a cerrar el inventario.'));
    });

    it('gives no reason of a start that is no longer a return', function (): void {
        personMark($this->ana, MarkType::Start, '2026-11-02 07:58');
        $end = personMark($this->ana, MarkType::End, '2026-11-02 16:40');
        personMark($this->ana, MarkType::Start, '2026-11-02 19:00', ['return_reason' => 'Volví a cerrar el inventario.']);
        AttendanceMark::factory()->correcting($end)->create(['marked_at' => null]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $response = $this->get(personUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('week.days.0.marks.1.returnReason', null));

        expect($response->getContent())->not->toContain('cerrar el inventario');
    });

    it('shows nothing of a return, nor its reason, to who manages the registro of another company', function (): void {
        anasReturn();
        $other = Tenant::factory()->create(['slug' => 'globex']);
        $this->actingAs(memberOf($other, TenantRole::Hr));

        $response = $this->get(route('tenant.attendance.people.show', ['globex', $this->ana->id, 'week' => '2026-11-02']))->assertNotFound();

        expect($response->getContent())->not->toContain('cerrar el inventario')->not->toContain('Ana López');
    });

    it('costs one query more for the reason of a return RH corrected', function (): void {
        anasWeek();
        $back = personMark($this->ana, MarkType::Start, '2026-11-02 19:00', ['return_reason' => 'Volví a cerrar el inventario.']);
        personMark($this->ana, MarkType::End, '2026-11-02 21:00');
        AttendanceMark::factory()->correcting($back)->create(['marked_at' => $back->marked_at?->addMinutes(10)]);
        CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->expectsDatabaseQueryCount(PERSON_QUERIES + 1);
        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('week.days.0.marks.2.returnReason', 'Volví a cerrar el inventario.'));
    });

    it('costs no query more for a week with a return', function (): void {
        anasWeek();
        personMark($this->ana, MarkType::Start, '2026-11-02 19:00', ['return_reason' => 'Volví a cerrar el inventario.']);
        personMark($this->ana, MarkType::End, '2026-11-02 21:00');
        CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

        $this->expectsDatabaseQueryCount(PERSON_QUERIES);
        $this->get(personUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('week.days.0.marks.2.returned', true));
    });
});
