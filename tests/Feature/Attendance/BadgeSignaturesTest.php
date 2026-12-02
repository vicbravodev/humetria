<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\AcceptAgreement;
use App\Modules\Attendance\Actions\ConfirmWeek;
use App\Modules\Attendance\Actions\DisputeWeek;
use App\Modules\Attendance\Actions\ForgetMarkPositions;
use App\Modules\Attendance\Actions\RecordMark;
use App\Modules\Attendance\Actions\ReopenWeeks;
use App\Modules\Attendance\Actions\ResolveDispute;
use App\Modules\Attendance\Data\MarkContext;
use App\Modules\Attendance\Enums\EvidenceLevel;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\WeekDigest;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

mutates(AcceptAgreement::class, ConfirmWeek::class, DisputeWeek::class, RecordMark::class);

/*
 * What a person signs at the center's tablet with their badge and PIN (criterios 4.2, 5.1, 5.2 and 5.3, enmienda C): the mark,
 * the acceptance of the agreement and the answer to their week keep the badge instead of a key, and the mark the screen it was
 * made at, with no position. The database itself keeps a row from carrying both a key and a badge.
 */
beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $this->badge = WorkerBadge::factory()->withPin()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->kiosk = KioskDevice::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
});

function kioskContext(object $test): MarkContext
{
    return new MarkContext(MarkMethod::KioskBadge, null, null, null, null, null, null, badgeId: $test->badge->id, kioskId: $test->kiosk->id);
}

it('grades a mark at the center\'s tablet as medium, never strong (criterio 5.3)', function (): void {
    expect(MarkMethod::KioskBadge->evidence())->toBe(EvidenceLevel::Medium)
        ->and(MarkMethod::KioskBadge->value)->toBe('kiosk_badge');
});

it('records a mark at the tablet with its badge and its screen, and no position (criterios 3.4 and 4.2)', function (): void {
    agreementAccepted($this->ana->id);
    Log::spy();

    $mark = resolve(RecordMark::class)->handle($this->ana->id, MarkType::Start, kioskContext($this))->refresh();

    expect($mark)->method->toBe(MarkMethod::KioskBadge)->badge_id->toBe($this->badge->id)->kiosk_id->toBe($this->kiosk->id)
        ->credential_id->toBeNull()->latitude->toBeNull()->longitude->toBeNull()->accuracy_m->toBeNull()->zone_id->toBeNull();
    Log::shouldHaveReceived('info')->with('attendance.mark_recorded', ['mark_id' => $mark->id, 'employee_id' => $this->ana->id, 'type' => 'start', 'method' => 'kiosk_badge']);
});

it('refuses in the database a mark with a key and a badge, a tablet mark without its badge or screen, and a badge on another method', function (Closure $columns): void {
    expect(fn () => AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id, ...$columns($this)]))
        ->toThrow(QueryException::class);
})->with([
    'a key and a badge' => [fn (object $test): array => ['method' => MarkMethod::KioskBadge, 'badge_id' => $test->badge->id, 'kiosk_id' => $test->kiosk->id, 'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id])->id]],
    'the tablet without its badge' => [fn (object $test): array => ['method' => MarkMethod::KioskBadge, 'kiosk_id' => $test->kiosk->id]],
    'the tablet without its screen' => [fn (object $test): array => ['method' => MarkMethod::KioskBadge, 'badge_id' => $test->badge->id]],
    'a badge on a mark by phone' => [fn (object $test): array => ['method' => MarkMethod::QrAndGeofence, 'badge_id' => $test->badge->id]],
    'a screen on a mark by phone' => [fn (object $test): array => ['method' => MarkMethod::QrAndGeofence, 'kiosk_id' => $test->kiosk->id]],
]);

it('keeps a mark at the tablet append-only, with nothing for the nightly pass to forget', function (): void {
    agreementAccepted($this->ana->id);
    $mark = resolve(RecordMark::class)->handle($this->ana->id, MarkType::Start, kioskContext($this));
    $this->travel(13)->months();

    resolve(ForgetMarkPositions::class)->handle();

    expect(AttendanceMark::query()->sole()->badge_id)->toBe($this->badge->id)
        ->and(fn () => DB::update('update attendance_marks set badge_id = null, kiosk_id = null where id = ?', [$mark->id]))->toThrow(QueryException::class, 'append-only');
});

it('accepts the agreement with the badge instead of a key, logging the badge\'s id (criterio 5.1)', function (): void {
    Log::spy();

    $acceptance = resolve(AcceptAgreement::class)->handle($this->ana->id, null, 1, $this->badge->id);

    expect($acceptance->refresh())->badge_id->toBe($this->badge->id)->credential_id->toBeNull();
    Log::shouldHaveReceived('info')->with('attendance.agreement_accepted', ['acceptance_id' => $acceptance->id, 'employee_id' => $this->ana->id, 'badge_id' => $this->badge->id, 'version' => 1]);
});

it('takes an acceptance signed by exactly one of a key or a badge', function (): void {
    $key = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id])->id;

    expect(fn () => resolve(AcceptAgreement::class)->handle($this->ana->id, null, 1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => resolve(AcceptAgreement::class)->handle($this->ana->id, $key, 1, $this->badge->id))->toThrow(InvalidArgumentException::class)
        ->and(AgreementAcceptance::query()->count())->toBe(0)
        ->and(fn () => DB::table('attendance_agreement_acceptances')->insert(['id' => fake()->uuid(), 'tenant_id' => $this->tenant->id, 'agreement_id' => resolve(CurrentAgreement::class)->get()->id, 'employee_id' => $this->ana->id, 'accepted_at' => now()]))->toThrow(QueryException::class, 'key_or_badge');
});

it('confirms and disputes a week with the badge, and the audit trail names the badge and no key (criterio 5.2)', function (): void {
    foreach (['2026-11-02 09:00' => MarkType::Start, '2026-11-02 17:00' => MarkType::End] as $at => $type) {
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($at, 'America/Mexico_City')->utc()]);
    }
    $week = CarbonImmutable::parse('2026-11-02', 'America/Mexico_City');
    $digest = WeekDigest::of($this->ana->id, WeekPeriod::ofDate($week, 'America/Mexico_City'));

    $confirmed = resolve(ConfirmWeek::class)->handle($this->ana->id, $week, null, $digest, $this->badge->id);
    $disputed = resolve(DisputeWeek::class)->handle($this->ana->id, $week, 'El lunes salí a las 18:00, no a las 17:00.', null, $digest, $this->badge->id);

    expect($confirmed->refresh())->badge_id->toBe($this->badge->id)->credential_id->toBeNull()
        ->and($disputed->refresh())->status->toBe(WeekStatus::Disputed)->badge_id->toBe($this->badge->id)
        ->and(AuditEntry::query()->where('event', 'attendance.week_confirmed')->sole()->metadata)->toMatchArray(['badge_id' => $this->badge->id])->not->toHaveKey('key_id')
        ->and(AuditEntry::query()->where('event', 'attendance.week_disputed')->sole()->metadata)->toMatchArray(['badge_id' => $this->badge->id])->not->toHaveKey('key_id');
});

it('takes an answer to a week signed by exactly one of a key or a badge', function (): void {
    $week = CarbonImmutable::parse('2026-11-02', 'America/Mexico_City');

    expect(fn () => resolve(DisputeWeek::class)->handle($this->ana->id, $week, 'El lunes no vine y dice que sí.', null, 'x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => resolve(ConfirmWeek::class)->handle($this->ana->id, $week, 'a-key', 'x', $this->badge->id))->toThrow(InvalidArgumentException::class)
        ->and(fn () => WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02', 'status' => WeekStatus::Confirmed, 'confirmed_at' => now(), 'credential_id' => null, 'badge_id' => null, 'digest' => str_repeat('a', 64)]))->toThrow(QueryException::class, 'status_consistent');
});

it('sends a week answered with the badge back to pending when RH resolves its dispute or something reopens it', function (): void {
    Queue::fake();
    $week = WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02', 'status' => WeekStatus::Disputed, 'disputed_at' => now(), 'reason' => 'El lunes salí más tarde.', 'credential_id' => null, 'badge_id' => $this->badge->id, 'digest' => str_repeat('a', 64)]);
    $hr = memberOf($this->tenant, TenantRole::Hr);

    resolve(ResolveDispute::class)->handle($week->id, $hr->id, 'Revisamos el lunes y quedó bien.');
    expect($week->refresh())->status->toBe(WeekStatus::Pending)->badge_id->toBeNull();

    $week->update(['status' => WeekStatus::Confirmed, 'confirmed_at' => now(), 'disputed_at' => null, 'reason' => null, 'badge_id' => $this->badge->id, 'digest' => str_repeat('b', 64), 'resolution_note' => null, 'resolved_by' => null, 'resolved_at' => null]);
    resolve(ReopenWeeks::class)->forAbsence(fake()->uuid(), $this->ana->id, '2026-11-03', '2026-11-03');
    expect($week->refresh())->status->toBe(WeekStatus::Pending)->badge_id->toBeNull();
});
