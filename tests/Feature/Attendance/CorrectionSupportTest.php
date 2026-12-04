<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OfflineRejection;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Support\CorrectionPreview;
use App\Modules\Attendance\Support\CorrectionSupport;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia;

mutates(CorrectionPreview::class, CorrectionSupport::class);

/*
 * «Qué la respalda» (board Corrección): beside what approving does, what the record says around the request, in times and
 * counts of the person's own record: their schedule that day, what they did the last 4 same weekdays, the deliveries of
 * their phone that day that were not accepted, and the requests they asked before. Never a position.
 */

beforeEach(function (): void {
    // Wednesday 25 November 2026, 12:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-25 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->actingAs($this->hr);
});

/** RH turned it down. */
function turnedDown(CorrectionRequest $request): CorrectionRequest
{
    $request->update(['status' => CorrectionStatus::Rejected, 'resolved_by' => test()->hr->id, 'resolved_at' => now(), 'note' => 'No procede.']);

    return $request;
}

function supportMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => $type,
        'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
        'latitude' => '19.432712', 'longitude' => '-99.133298',
    ]);
}

/** Ana forgot her end of Tuesday 24 November and asks for it at 16:30, the morning after. */
function askedEnd(Employee $person, string $created = '2026-11-25 09:12', ?MarkType $type = null, string $local = '2026-11-24 16:30'): CorrectionRequest
{
    return CorrectionRequest::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'mark_id' => null, 'type' => $type ?? MarkType::End,
        'reason' => 'Se me acabó la batería.', 'proposed_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
        'created_at' => CarbonImmutable::parse($created, 'America/Mexico_City')->utc(),
    ]);
}

function supportOf(CorrectionRequest $request): Illuminate\Testing\TestResponse
{
    return test()->get(route('tenant.attendance.corrections.index', ['acme', 'request' => $request->id]))->assertOk();
}

it('says the person\'s schedule that day: when they start and how long the day is', function (): void {
    supportMark($this->ana, MarkType::Start, '2026-11-24 07:55');
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id,
        'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0],
        'starts_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => null, 7 => null]]);

    supportOf(askedEnd($this->ana))->assertInertia(fn (AssertableInertia $page) => $page->where('detail.support.schedule', ['start' => '08:00', 'minutes' => 480]));
});

it('says nothing of a schedule the person does not have', function (): void {
    supportOf(askedEnd($this->ana))->assertInertia(fn (AssertableInertia $page) => $page->where('detail.support.schedule', null));
});

it('reads the last 4 same weekdays: on how many the person took that mark, and between which times', function (): void {
    supportMark($this->ana, MarkType::Start, '2026-11-24 07:55');
    // The four Tuesdays before: three ends between 16:28 and 16:41, one day with no end; a Monday's end does not count.
    foreach (['2026-11-17' => '16:41', '2026-11-10' => '16:28', '2026-11-03' => '16:35'] as $date => $time) {
        supportMark($this->ana, MarkType::Start, "{$date} 08:00");
        supportMark($this->ana, MarkType::End, "{$date} {$time}");
    }
    supportMark($this->ana, MarkType::Start, '2026-10-27 08:00');
    supportMark($this->ana, MarkType::Start, '2026-11-23 08:00');
    supportMark($this->ana, MarkType::End, '2026-11-23 19:00');
    // A fifth Tuesday back is past the 4 weeks.
    supportMark($this->ana, MarkType::Start, '2026-10-20 08:00');
    supportMark($this->ana, MarkType::End, '2026-10-20 12:00');

    supportOf(askedEnd($this->ana))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('detail.support.pattern', ['weeks' => 4, 'days' => 3, 'earliest' => '16:28', 'latest' => '16:41']));
});

it('reads the pattern of the type asked: the starts, for a start', function (): void {
    foreach (['2026-11-17' => '07:52', '2026-11-10' => '08:04'] as $date => $time) {
        supportMark($this->ana, MarkType::Start, "{$date} {$time}");
        supportMark($this->ana, MarkType::End, "{$date} 16:30");
    }

    supportOf(askedEnd($this->ana, type: MarkType::Start, local: '2026-11-24 08:00'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('detail.support.pattern', ['weeks' => 4, 'days' => 2, 'earliest' => '07:52', 'latest' => '08:04']));
});

it('says when the last 4 same weekdays have no such mark', function (): void {
    supportOf(askedEnd($this->ana))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('detail.support.pattern', ['weeks' => 4, 'days' => 0, 'earliest' => null, 'latest' => null]));
});

it('lists the deliveries of the person\'s phone that day that were not accepted, never another\'s nor another day\'s', function (): void {
    supportMark($this->ana, MarkType::Start, '2026-11-24 07:55');
    $rejected = fn (Employee $person, string $declared, OfflineRejection $reason) => AttendanceOfflineMark::factory()->rejected($reason)->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'mark_type' => MarkType::End,
        'declared_at' => CarbonImmutable::parse($declared, 'America/Mexico_City')->utc(), 'received_at' => now()->subHours(3),
    ]);
    $rejected($this->ana, '2026-11-24 16:31', OfflineRejection::SequenceConflict);
    $rejected($this->ana, '2026-11-23 16:31', OfflineRejection::TicketExpired);
    $rejected(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]), '2026-11-24 16:00', OfflineRejection::TicketExpired);

    supportOf(askedEnd($this->ana))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('detail.support.notAccepted', [['type' => 'end', 'time' => '16:31', 'reason' => 'sequence_conflict']]));
});

it('counts the requests the person asked before this one in the same month, and those of the same type', function (): void {
    supportMark($this->ana, MarkType::Start, '2026-11-24 07:55');
    askedEnd($this->ana, '2026-11-03 09:00', local: '2026-11-02 16:30');
    turnedDown(askedEnd($this->ana, '2026-11-12 09:00', type: MarkType::Start, local: '2026-11-11 08:00'));
    turnedDown(askedEnd($this->ana, '2026-11-18 09:00', local: '2026-11-17 16:30'));
    // October's, a later one and another person's do not count.
    askedEnd($this->ana, '2026-10-30 09:00', local: '2026-10-29 16:30');
    $request = askedEnd($this->ana);
    askedEnd($this->ana, '2026-11-25 11:00', local: '2026-11-25 07:00');
    askedEnd(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]), '2026-11-20 09:00');

    supportOf($request)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('detail.support.previous', ['month' => '2026-11', 'total' => 3, 'sameType' => 2]));
});

it('says how many hours after the time asked the person asked for it', function (string $created, int $hours): void {
    supportMark($this->ana, MarkType::Start, '2026-11-24 07:55');

    supportOf(askedEnd($this->ana, $created))->assertInertia(fn (AssertableInertia $page) => $page->where('detail.support.askedAfterHours', $hours));
})->with([
    'the morning after' => ['2026-11-25 09:12', 16],
    'within the hour' => ['2026-11-24 17:29', 0],
    // A request asked ahead of the time it names (a start it already knows it will miss) is not «after».
    'before the time' => ['2026-11-24 12:00', 0],
]);

it('sends no position and nothing of the support for a request already resolved', function (): void {
    supportMark($this->ana, MarkType::Start, '2026-11-24 07:55');
    $request = askedEnd($this->ana);
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    $content = (string) supportOf($request)->assertInertia(fn (AssertableInertia $page) => $page->has('detail.support'))->getContent();
    expect($content)->not->toContain('19.4327')->not->toContain('-99.1332')->not->toContain('latitude');

    turnedDown($request);
    $this->actingAs($this->hr);
    supportOf($request)->assertInertia(fn (AssertableInertia $page) => $page->where('detail.support', null));
});
