<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Attendance\Actions\DecideOvertime;
use App\Modules\Attendance\Actions\SyncOvertimeDays;
use App\Modules\Attendance\Data\OvertimeOutcome;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Enums\OvertimeVerdict;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Events\OvertimeNotAuthorized;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Http\Controllers\OvertimeController;
use App\Modules\Attendance\Http\Requests\DecideOvertimeRequest;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Models\OvertimeDecision;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\OvertimeDayFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;

/*
 * RH decides a person's days with overtime (criterio 2.10): authorized or not, the whole day, with a reason. Each day is
 * counted again live under the lock of the person's marks: a day whose minutes changed since RH read them is not decided
 * («El día cambió, revísalo otra vez») and its row is brought up to date. Never one's own (OwnRecord).
 */
mutates(DecideOvertime::class, OvertimeController::class, DecideOvertimeRequest::class);

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true, 'centers_may_override' => true]);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Mexico_City']);
    $this->ana = decidePerson($this->plant);
    $this->owner = memberOf($this->tenant, TenantRole::Owner);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** A person of the center with eight hours Monday to Friday. */
function decidePerson(WorkCenter $center, ?string $email = null): Employee
{
    $person = EmployeeFactory::new()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, ...($email === null ? [] : ['email' => $email])]);
    AttendanceSchedule::factory()->create(['tenant_id' => $center->tenant_id, 'employee_id' => $person->id]);

    return $person;
}

/** A day of `$person` from 09:00 to `$end` (local), with no break: past 17:00 is overtime. */
function decideWorked(Employee $person, string $date, string $end = '18:00'): void
{
    foreach ([[MarkType::Start, '09:00'], [MarkType::End, $end]] as [$type, $time]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
            'type' => $type, 'marked_at' => CarbonImmutable::parse("{$date} {$time}", 'America/Mexico_City')->utc(),
        ]);
    }
}

/**
 * @param  list<array{employee_id: string, date: string, minutes: int}>  $days
 */
function decideOvertime(array $days, OvertimeVerdict $verdict = OvertimeVerdict::Authorized, ?User $by = null, string $reason = 'Lo pidió el supervisor.'): OvertimeOutcome
{
    return resolve(DecideOvertime::class)->handle($days, $verdict, $reason, ($by ?? test()->hr)->id);
}

/** @return array{employee_id: string, date: string, minutes: int} */
function decideDay(Employee $person, string $date = '2026-11-02', int $minutes = 60): array
{
    return ['employee_id' => $person->id, 'date' => $date, 'minutes' => $minutes];
}

/** RH posts a decision from the panel: authorized, with a reason, unless `$body` says otherwise. */
function decidePost(User $by, array $body): TestResponse
{
    return test()->actingAs($by)->post(route('tenant.attendance.overtime.decide', 'acme'), [
        'decision' => 'authorized', 'reason' => 'Lo pidió el supervisor.', ...$body,
    ]);
}

describe('deciding', function (): void {
    it('keeps the decision with its minutes and reason, leaves the day authorized and audits it with no reason in the log', function (): void {
        decideWorked($this->ana, '2026-11-02');
        Log::spy();

        $outcome = decideOvertime([decideDay($this->ana)]);

        $decision = OvertimeDecision::query()->sole();
        expect($outcome)->toEqual(new OvertimeOutcome(1, 0, 0))
            ->and($decision)->employee_id->toBe($this->ana->id)->date->toBe('2026-11-02')->minutes->toBe(60)
            ->decision->toBe(OvertimeVerdict::Authorized)->reason->toBe('Lo pidió el supervisor.')->decided_by->toBe($this->hr->id)
            ->and(OvertimeDay::query()->sole())->tenant_id->toBe($this->tenant->id)->minutes->toBe(60)->status->toBe(OvertimeStatus::Authorized)
            ->and(AuditEntry::query()->where('event', 'attendance.overtime_decided')->sole())
            ->subject_id->toBe($decision->id)
            ->metadata->toEqual(['employee_id' => $this->ana->id, 'date' => '2026-11-02', 'decision' => 'authorized', 'minutes' => 60]);
        Log::shouldHaveReceived('info')->with('attendance.overtime_decided', ['employee_id' => $this->ana->id, 'date' => '2026-11-02', 'decision' => 'authorized', 'minutes' => 60]);
    });

    it('updates the row the sync kept, and a later decision changes it', function (): void {
        decideWorked($this->ana, '2026-11-02');
        resolve(SyncOvertimeDays::class)->handle([$this->ana->id], CarbonImmutable::parse('2026-11-02'));

        decideOvertime([decideDay($this->ana)]);
        decideOvertime([decideDay($this->ana)], OvertimeVerdict::NotAuthorized);

        expect(OvertimeDay::query()->sole()->status)->toBe(OvertimeStatus::NotAuthorized)
            ->and(OvertimeDecision::query()->count())->toBe(2);
    });

    it('refuses a reason shorter than three characters', function (): void {
        decideWorked($this->ana, '2026-11-02');

        expect(fn () => decideOvertime([decideDay($this->ana)], reason: '  ab  '))->toThrow(InvalidArgumentException::class)
            ->and(OvertimeDecision::query()->count())->toBe(0);
    });

    it('does not reopen a confirmed week: the authorization is not part of what was marked', function (): void {
        decideWorked($this->ana, '2026-11-02');
        $week = WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);

        decideOvertime([decideDay($this->ana)], OvertimeVerdict::NotAuthorized);

        expect($week->fresh()?->status)->toBe(WeekStatus::Confirmed);
    });
});

describe('a day that changed', function (): void {
    it('is not decided when its minutes are not those RH read, and its row is brought up to date', function (): void {
        decideWorked($this->ana, '2026-11-02');
        OvertimeDayFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2026-11-02', 'minutes' => 30]);

        $outcome = decideOvertime([decideDay($this->ana, minutes: 30)]);

        expect($outcome)->toEqual(new OvertimeOutcome(0, 0, 1))
            ->and(OvertimeDecision::query()->count())->toBe(0)
            ->and(AuditEntry::query()->count())->toBe(0)
            ->and(OvertimeDay::query()->sole())->minutes->toBe(60)->status->toBe(OvertimeStatus::Pending);
    });

    it('is not decided when it has no overtime left, and its row goes', function (): void {
        OvertimeDayFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2026-11-02', 'minutes' => 60]);

        expect(decideOvertime([decideDay($this->ana)]))->toEqual(new OvertimeOutcome(0, 0, 1))
            ->and(OvertimeDay::query()->count())->toBe(0);
    });

    it('counts as changed when the person\'s base center does not require the authorization', function (): void {
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'overtime_requires_authorization' => false]);
        decideWorked($this->ana, '2026-11-02');

        expect(decideOvertime([decideDay($this->ana)]))->toEqual(new OvertimeOutcome(0, 0, 1))
            ->and(OvertimeDecision::query()->count())->toBe(0);
    });

    it('leaves no flag of the sole owner when their own day changed', function (): void {
        $alone = Tenant::factory()->create();
        workIn($alone);
        AttendancePolicy::factory()->create(['tenant_id' => $alone->id, 'overtime_requires_authorization' => true]);
        $owner = memberOf($alone, TenantRole::Owner);
        $self = decidePerson(WorkCenter::factory()->for($alone)->create(['timezone' => 'America/Mexico_City']), $owner->email);
        decideWorked($self, '2026-11-02');

        expect(decideOvertime([decideDay($self, minutes: 45)], by: $owner))->toEqual(new OvertimeOutcome(0, 0, 1))
            ->and(AuditEntry::query()->count())->toBe(0);
    });
});

describe('one\'s own day', function (): void {
    it('is left and counted apart, and nothing is written', function (): void {
        $self = decidePerson($this->plant, $this->hr->email);
        decideWorked($self, '2026-11-02');

        expect(decideOvertime([decideDay($self)]))->toEqual(new OvertimeOutcome(0, 1, 0))
            ->and(OvertimeDecision::query()->count())->toBe(0)
            ->and(AuditEntry::query()->count())->toBe(0);
    });

    it('is decided by the owner alone, flagged in the audit trail', function (): void {
        $alone = Tenant::factory()->create();
        workIn($alone);
        AttendancePolicy::factory()->create(['tenant_id' => $alone->id, 'overtime_requires_authorization' => true]);
        $owner = memberOf($alone, TenantRole::Owner);
        $self = decidePerson(WorkCenter::factory()->for($alone)->create(['timezone' => 'America/Mexico_City']), $owner->email);
        decideWorked($self, '2026-11-02');

        expect(decideOvertime([decideDay($self)], by: $owner))->toEqual(new OvertimeOutcome(1, 0, 0))
            ->and(AuditEntry::query()->where('event', 'attendance.self_approved')->sole()->metadata)->toEqual(['action' => 'decide_overtime', 'employee_id' => $self->id]);
    });

    it('is counted apart in a block with a day that changed and one that is decided (RF3)', function (): void {
        $self = decidePerson($this->plant, $this->hr->email);
        decideWorked($self, '2026-11-02');
        decideWorked($this->ana, '2026-11-02');
        decideWorked($this->ana, '2026-11-03', '19:00');

        $outcome = decideOvertime([decideDay($self), decideDay($this->ana), decideDay($this->ana, '2026-11-03', 60)]);

        expect($outcome)->toEqual(new OvertimeOutcome(1, 1, 1))
            ->and(OvertimeDecision::query()->sole())->employee_id->toBe($this->ana->id)->date->toBe('2026-11-02');
    });
});

it('decides nothing when a person is not of the company', function (): void {
    $other = Tenant::factory()->create();
    $stranger = EmployeeFactory::new()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id]);
    decideWorked($this->ana, '2026-11-02');

    expect(fn () => decideOvertime([decideDay($this->ana), decideDay($stranger)]))->toThrow(ModelNotFoundException::class)
        ->and(OvertimeDecision::query()->count())->toBe(0);
});

describe('the event of a day not authorized', function (): void {
    beforeEach(fn () => Event::fake([OvertimeNotAuthorized::class]));

    it('goes once per person, however many of their days pass to not authorized', function (): void {
        $luis = decidePerson($this->plant);
        decideWorked($this->ana, '2026-11-02');
        decideWorked($this->ana, '2026-11-03');
        decideWorked($luis, '2026-11-02');

        decideOvertime([decideDay($this->ana), decideDay($this->ana, '2026-11-03'), decideDay($luis)], OvertimeVerdict::NotAuthorized);

        $last = OvertimeDecision::query()->where('employee_id', $this->ana->id)->orderByDesc('seq')->firstOrFail();
        Event::assertDispatchedTimes(OvertimeNotAuthorized::class, 2);
        Event::assertDispatched(OvertimeNotAuthorized::class, fn (OvertimeNotAuthorized $event): bool => $event->employeeId === $this->ana->id && $event->decisionId === $last->id);
        Event::assertDispatched(OvertimeNotAuthorized::class, fn (OvertimeNotAuthorized $event): bool => $event->employeeId === $luis->id);
    });

    it('goes for the days already committed when a later day of the block fails', function (): void {
        decideWorked($this->ana, '2026-11-02');

        expect(fn () => decideOvertime([decideDay($this->ana), ['employee_id' => $this->ana->id, 'date' => 'not a date', 'minutes' => 60]], OvertimeVerdict::NotAuthorized))->toThrow(Exception::class);

        Event::assertDispatchedTimes(OvertimeNotAuthorized::class, 1);
    });

    it('does not go when the day was already not authorized, though the decision is kept', function (): void {
        decideWorked($this->ana, '2026-11-02');
        decideOvertime([decideDay($this->ana)], OvertimeVerdict::NotAuthorized);
        Event::fake([OvertimeNotAuthorized::class]);

        expect(decideOvertime([decideDay($this->ana)], OvertimeVerdict::NotAuthorized))->toEqual(new OvertimeOutcome(1, 0, 0));

        Event::assertNotDispatched(OvertimeNotAuthorized::class);
        expect(OvertimeDecision::query()->count())->toBe(2);
    });

    it('does not go for an authorized day, nor for a day that changed', function (): void {
        decideWorked($this->ana, '2026-11-02');

        decideOvertime([decideDay($this->ana)]);
        decideOvertime([decideDay($this->ana, minutes: 15)], OvertimeVerdict::NotAuthorized);

        Event::assertNotDispatched(OvertimeNotAuthorized::class);
    });
});

describe('from the panel', function (): void {
    beforeEach(fn () => $this->from(route('tenant.attendance.index', 'acme')));

    it('authorizes the days and says how many', function (): void {
        decideWorked($this->ana, '2026-11-02');
        decideWorked($this->ana, '2026-11-03');

        decidePost($this->hr, ['days' => [decideDay($this->ana), decideDay($this->ana, '2026-11-03')]])
            ->assertRedirect(route('tenant.attendance.index', 'acme'))
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Autorizaste 2 días de horas extra.']);

        expect(OvertimeDay::query()->where('status', OvertimeStatus::Authorized)->count())->toBe(2);
    });

    it('marks a day not authorized and says so', function (): void {
        decideWorked($this->ana, '2026-11-02');

        decidePost($this->hr, ['days' => [decideDay($this->ana)], 'decision' => 'not_authorized'])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Marcaste 1 día de horas extra como no autorizado.']);

        expect(OvertimeDay::query()->sole()->status)->toBe(OvertimeStatus::NotAuthorized);
    });

    it('answers «El día cambió, revísalo otra vez» for one day that changed', function (): void {
        decideWorked($this->ana, '2026-11-02');

        decidePost($this->hr, ['days' => [decideDay($this->ana, minutes: 30)]])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'El día cambió, revísalo otra vez']);
    });

    it('refuses one\'s own day with the message of separation of duties', function (): void {
        $self = decidePerson($this->plant, $this->hr->email);
        decideWorked($self, '2026-11-02');

        decidePost($this->hr, ['days' => [decideDay($self)]])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => OwnRecordRefused::MESSAGE]);
    });

    it('says apart the days that are one\'s own and those that changed in a block (RF3)', function (): void {
        $self = decidePerson($this->plant, $this->hr->email);
        decideWorked($self, '2026-11-02');
        decideWorked($this->ana, '2026-11-02');
        decideWorked($this->ana, '2026-11-03', '19:00');

        decidePost($this->hr, ['days' => [decideDay($self), decideDay($this->ana), decideDay($this->ana, '2026-11-03')]])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Autorizaste 1 día de horas extra. 1 cambió desde que abriste la lista: revísalo otra vez. 1 es tuyo: lo decide otra persona de Recursos Humanos o el dueño.']);
    });

    it('says only what was left when nothing of a block was decided', function (): void {
        $self = decidePerson($this->plant, $this->hr->email);
        decideWorked($self, '2026-11-02');

        decidePost($this->hr, ['days' => [decideDay($self), decideDay($this->ana), decideDay($this->ana, '2026-11-03')]])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => '2 cambiaron desde que abriste la lista: revísalos otra vez. 1 es tuyo: lo decide otra persona de Recursos Humanos o el dueño.']);
    });

    it('is a 404 for a person of another company', function (): void {
        $other = Tenant::factory()->create();
        $stranger = EmployeeFactory::new()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id]);

        decidePost($this->hr, ['days' => [decideDay($stranger)]])->assertNotFound();
    });

    it('is a 403 for a viewer', function (): void {
        decideWorked($this->ana, '2026-11-02');

        decidePost(memberOf($this->tenant, TenantRole::Viewer), ['days' => [decideDay($this->ana)]])->assertForbidden();

        expect(OvertimeDecision::query()->count())->toBe(0);
    });

    it('refuses what is not a decision', function (array $body, string $field): void {
        decidePost($this->hr, ['days' => [decideDay($this->ana)], ...$body])->assertSessionHasErrors($field);

        expect(OvertimeDecision::query()->count())->toBe(0);
    })->with([
        'no reason' => [['reason' => ''], 'reason'],
        'a reason too short' => [['reason' => 'ab'], 'reason'],
        'a reason too long' => [['reason' => str_repeat('a', 501)], 'reason'],
        'no decision' => [['decision' => 'maybe'], 'decision'],
        'no days' => [['days' => []], 'days'],
        'a date that is not one' => [['days' => [['employee_id' => '00000000-0000-4000-8000-000000000000', 'date' => '2026-11-31', 'minutes' => 60]]], 'days.0.date'],
        'no minutes' => [['days' => [['employee_id' => '00000000-0000-4000-8000-000000000000', 'date' => '2026-11-02', 'minutes' => 0]]], 'days.0.minutes'],
    ]);

    it('refuses the same day of a person twice', function (): void {
        decidePost($this->hr, ['days' => [decideDay($this->ana), decideDay($this->ana), decideDay($this->ana, '2026-11-03')]])->assertSessionHasErrors('days');
    });

    it('takes fifty days at once, not fifty-one', function (int $count, bool $taken): void {
        $days = array_map(fn (int $day): array => decideDay($this->ana, CarbonImmutable::parse('2026-01-01')->addDays($day)->toDateString()), range(1, $count));

        $response = decidePost($this->hr, ['days' => $days]);

        $taken ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('days');
    })->with(['fifty' => [50, true], 'fifty-one' => [51, false]]);
});
