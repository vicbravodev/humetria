<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Attendance\Actions\AddMarkDirectly;
use App\Modules\Attendance\Actions\CorrectMarkDirectly;
use App\Modules\Attendance\Actions\ResolveCorrection;
use App\Modules\Attendance\Actions\ResolveDispute;
use App\Modules\Attendance\Actions\ReviewOfflineMark;
use App\Modules\Attendance\Actions\SavePersonCenters;
use App\Modules\Attendance\Actions\SaveSchedule;
use App\Modules\Attendance\Actions\SaveSchedules;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\ReviewDecision;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Http\Controllers\CorrectionController;
use App\Modules\Attendance\Http\Controllers\MarkAdditionController;
use App\Modules\Attendance\Http\Controllers\MarkCorrectionController;
use App\Modules\Attendance\Http\Controllers\OfflineMarkController;
use App\Modules\Attendance\Http\Controllers\ScheduleController;
use App\Modules\Attendance\Http\Controllers\WeekResolutionController;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\OwnRecord;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Tests\Support\OfflineDeliveries;

/*
 * Separation of duties (criterio 5.4, decisión del dueño 2026-12-01): who decides on a person's record of attendance is never
 * that person. A member of RH (or the owner) whose account is a person of the company does not resolve their own request,
 * correct or add their own marks, review their own marks made without a connection, resolve their own dispute nor set their
 * own schedule nor the centers they also mark in: another person of RH or the owner does. The owner alone (nobody else may decide) does, flagged in the audit trail.
 */

mutates(OwnRecord::class, ResolveCorrection::class, CorrectMarkDirectly::class, AddMarkDirectly::class, ReviewOfflineMark::class, ResolveDispute::class, SaveSchedule::class, SaveSchedules::class, SavePersonCenters::class, CorrectionController::class, MarkCorrectionController::class, MarkAdditionController::class, OfflineMarkController::class, WeekResolutionController::class, ScheduleController::class);

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
});

/** `$user`, who is also a person of the company: their account and their record share the email. */
function personOf(User $user, ?Tenant $tenant = null): Employee
{
    $tenant ??= test()->tenant;

    return EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => WorkCenter::factory()->for($tenant)->create()->id, 'email' => $user->email]);
}

/** A mark of `$person`, at a local time of Mexico City. */
function ownMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
        'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
    ]);
}

/**
 * Each decision on a person's record, taken by `$by` on `$person`'s, and the name it is flagged with.
 *
 * @return array<string, array{0: string, 1: Closure(User, Employee): mixed}>
 */
function decisionsOnARecord(): array
{
    return [
        'resolve a request to correct' => ['resolve_correction', function (User $by, Employee $person): mixed {
            $request = CorrectionRequest::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);

            return resolve(ResolveCorrection::class)->handle([$request->id => false], $by->id, 'No procede así.');
        }],
        'correct a mark' => ['correct_mark', function (User $by, Employee $person): mixed {
            $mark = ownMark($person, MarkType::Start, '2026-11-02 09:20');

            return resolve(CorrectMarkDirectly::class)->handle($mark->id, '2026-11-02 09:00', 'Llegó a las 9, lo vi.', $by->id);
        }],
        'add a mark' => ['add_mark', fn (User $by, Employee $person): mixed => resolve(AddMarkDirectly::class)->handle($person->id, MarkType::Start, '2026-11-04 09:00', 'Olvidó marcar su entrada.', $by->id)],
        'review a mark made without a connection' => ['review_offline_mark', function (User $by, Employee $person): mixed {
            $delivery = OfflineDeliveries::accepted($person, '2026-11-03 09:00');

            return resolve(ReviewOfflineMark::class)->handle($delivery->mark_id ?? '', ReviewDecision::Verified, $by->id, null);
        }],
        'resolve a dispute' => ['resolve_dispute', function (User $by, Employee $person): mixed {
            $week = WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);

            return resolve(ResolveDispute::class)->handle($week->id, $by->id, 'Revisamos el lector y está bien.');
        }],
        'set a schedule' => ['save_schedule', fn (User $by, Employee $person): mixed => resolve(SaveSchedule::class)->handle($person->id, ShiftType::Day, WorkMode::Onsite, [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0], userId: $by->id)],
        'set the centers one also marks in' => ['save_person_centers', fn (User $by, Employee $person): mixed => resolve(SavePersonCenters::class)->handle(resolve(Roster::class)->find($person->id) ?? throw new LogicException('No person.'), [WorkCenter::factory()->for(Tenant::query()->findOrFail($person->tenant_id))->create()->id], $by->id)],
    ];
}

describe('deciding on one\'s own record', function (): void {
    it('is refused to RH, and nothing is written', function (string $action, Closure $decide): void {
        memberOf($this->tenant, TenantRole::Owner);
        $hr = memberOf($this->tenant, TenantRole::Hr);

        expect(fn () => $decide($hr, personOf($hr)))->toThrow(OwnRecordRefused::class)
            ->and(AuditEntry::query()->count())->toBe(0);
    })->with(decisionsOnARecord());

    it('is refused to the owner when another person of the company may decide', function (string $action, Closure $decide): void {
        $owner = memberOf($this->tenant, TenantRole::Owner);
        memberOf($this->tenant, TenantRole::Hr);

        expect(fn () => $decide($owner, personOf($owner)))->toThrow(OwnRecordRefused::class)
            ->and(AuditEntry::query()->count())->toBe(0);
    })->with(decisionsOnARecord());

    it('is taken from the owner when nobody else may decide, flagged as self-approved in the audit trail with ids only', function (string $action, Closure $decide): void {
        $owner = memberOf($this->tenant, TenantRole::Owner);
        // A viewer reads attendance but decides nothing: the owner is still alone.
        memberOf($this->tenant, TenantRole::Viewer);
        $person = personOf($owner);

        $decide($owner, $person);

        expect(AuditEntry::query()->where('event', 'attendance.self_approved')->sole())
            ->subject_id->toBeNull()
            ->tenant_id->toBe($this->tenant->id)
            ->metadata->toEqual(['action' => $action, 'employee_id' => $person->id]);
    })->with(decisionsOnARecord());

    it('is not refused to RH on someone else\'s record, and nothing is flagged', function (string $action, Closure $decide): void {
        memberOf($this->tenant, TenantRole::Owner);
        $hr = memberOf($this->tenant, TenantRole::Hr);
        personOf($hr);

        $decide($hr, $this->ana);

        expect(AuditEntry::query()->where('event', 'attendance.self_approved')->exists())->toBeFalse()
            ->and(AuditEntry::query()->count())->toBeGreaterThan(0);
    })->with(decisionsOnARecord());

    it('is another person\'s record when the account is a person of another company only', function (string $action, Closure $decide): void {
        $owner = memberOf($this->tenant, TenantRole::Owner);
        $elsewhere = Tenant::factory()->create();
        personOf($owner, $elsewhere);
        workIn($this->tenant);

        $decide($owner, $this->ana);

        expect(AuditEntry::query()->where('event', 'attendance.self_approved')->exists())->toBeFalse();
    })->with(decisionsOnARecord());
});

describe('who counts as someone else who may decide', function (): void {
    it('is anyone else who holds the permission to manage attendance, by role or given directly', function (): void {
        $owner = memberOf($this->tenant, TenantRole::Owner);
        $person = personOf($owner);
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        $viewer->givePermissionTo('manage-attendance');

        expect(fn () => resolve(OwnRecord::class)->check($owner->id, $person->id, 'add_mark'))->toThrow(OwnRecordRefused::class);
    });

    it('is nobody for a schedule saved by the system, with no user', function (): void {
        memberOf($this->tenant, TenantRole::Hr);

        resolve(OwnRecord::class)->check(null, $this->ana->id, 'save_schedule');

        expect(AuditEntry::query()->count())->toBe(0);
    });

    it('is nobody for a user who is not a member of the company', function (): void {
        $stranger = User::factory()->create();

        resolve(OwnRecord::class)->check($stranger->id, personOf($stranger)->id, 'add_mark');

        expect(AuditEntry::query()->count())->toBe(0);
    });
});

describe('a batch', function (): void {
    it('of schedules with one\'s own among them saves nobody\'s', function (): void {
        memberOf($this->tenant, TenantRole::Owner);
        $hr = memberOf($this->tenant, TenantRole::Hr);

        expect(fn () => resolve(SaveSchedules::class)->handle([$this->ana->id, personOf($hr)->id], ShiftType::Day, WorkMode::Onsite, [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0], userId: $hr->id))
            ->toThrow(OwnRecordRefused::class)
            ->and(AuditEntry::query()->count())->toBe(0);
    });

    it('of marks made without a connection verifies the others and leaves one\'s own, counted apart', function (): void {
        memberOf($this->tenant, TenantRole::Owner);
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $own = OfflineDeliveries::accepted(personOf($hr), '2026-11-03 09:00')->mark_id ?? '';
        $hers = OfflineDeliveries::accepted($this->ana, '2026-11-03 09:00')->mark_id ?? '';

        expect(resolve(ReviewOfflineMark::class)->verifyMany([$own, $hers], $hr->id))->toBe(['verified' => 1, 'skipped' => 0, 'own' => 1]);
    });
});

describe('the panel', function (): void {
    beforeEach(function (): void {
        memberOf($this->tenant, TenantRole::Owner);
        $this->hr = memberOf($this->tenant, TenantRole::Hr);
        $this->mine = personOf($this->hr);
        $this->actingAs($this->hr)->from('/');
    });

    it('sends RH back with the reason when the record is their own, and nothing is written', function (Closure $request): void {
        $request($this)
            ->assertRedirect('/')
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => OwnRecordRefused::MESSAGE]);

        expect(AuditEntry::query()->count())->toBe(0);
    })->with([
        'approve a request' => [fn (object $test) => $test->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => CorrectionRequest::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->mine->id])->id, 'approve' => true]]])],
        'reject a request' => [fn (object $test) => $test->post(route('tenant.attendance.corrections.resolve', 'acme'), [...['decisions' => [['id' => CorrectionRequest::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->mine->id])->id, 'approve' => false]]], 'note' => 'No procede así.'])],
        'correct a mark' => [fn (object $test) => $test->post(route('tenant.attendance.marks.correct', ['acme', ownMark($test->mine, MarkType::Start, '2026-11-02 09:20')->id]), ['at' => '2026-11-02 09:00', 'note' => 'Llegó a las 9, lo vi.'])],
        'add a mark' => [fn (object $test) => $test->post(route('tenant.attendance.marks.add', ['acme', $test->mine->id]), ['type' => 'start', 'at' => '2026-11-04 09:00', 'note' => 'Olvidó marcar su entrada.'])],
        'verify a mark made without a connection' => [fn (object $test) => $test->post(route('tenant.attendance.offline.verify', ['acme', OfflineDeliveries::accepted($test->mine, '2026-11-03 09:00')->mark_id]))],
        'say a mark made without a connection is incorrect' => [fn (object $test) => $test->post(route('tenant.attendance.offline.reject', ['acme', OfflineDeliveries::accepted($test->mine, '2026-11-03 09:00')->mark_id]), ['note' => 'No estaba ahí.'])],
        'resolve a dispute' => [fn (object $test) => $test->post(route('tenant.attendance.weeks.resolve', ['acme', WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->mine->id])->id]), ['note' => 'Revisamos el lector y está bien.'])],
        'set a schedule' => [fn (object $test) => $test->put(route('tenant.attendance.schedules.update', ['acme', $test->mine->id]), ['shift_type' => 'day', 'work_mode' => 'onsite', 'minutes' => ['1' => '480', '2' => '480', '3' => '480', '4' => '480', '5' => '480', '6' => '0', '7' => '0']])],
        'set the centers one also marks in' => [fn (object $test) => $test->put(route('tenant.attendance.people.centers', ['acme', $test->mine->id]), ['centers' => [WorkCenter::factory()->for($test->tenant)->create()->id]])],
        'set a schedule for several people' => [fn (object $test) => $test->put(route('tenant.attendance.schedules.bulk', 'acme'), ['employee_ids' => [$test->ana->id, $test->mine->id], 'shift_type' => 'day', 'work_mode' => 'onsite', 'minutes' => ['1' => '480', '2' => '480', '3' => '480', '4' => '480', '5' => '480', '6' => '0', '7' => '0']])],
    ]);

    it('tells RH how many of the selected marks are their own', function (): void {
        $own = OfflineDeliveries::accepted($this->mine, '2026-11-03 09:00')->mark_id;
        $hers = OfflineDeliveries::accepted($this->ana, '2026-11-03 09:00')->mark_id;

        $this->post(route('tenant.attendance.offline.verify-many', ['acme']), ['ids' => [$own, $hers]])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Verificaste 1 marca. 1 es tuya: la revisa otra persona de Recursos Humanos o el dueño.']);
    });

    it('says so for several of one\'s own', function (): void {
        $ids = [OfflineDeliveries::accepted($this->mine, '2026-11-03 09:00')->mark_id, OfflineDeliveries::accepted($this->mine, '2026-11-04 09:00')->mark_id];

        $this->post(route('tenant.attendance.offline.verify-many', ['acme']), ['ids' => $ids])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Verificaste 0 marcas. 2 son tuyas: las revisa otra persona de Recursos Humanos o el dueño.']);
    });

    it('still refuses a viewer, and finds no record of another company', function (): void {
        $foreign = CorrectionRequest::factory()->create();

        $this->post(route('tenant.attendance.corrections.resolve', 'acme'), [...['decisions' => [['id' => $foreign->id, 'approve' => false]]], 'note' => 'No procede así.'])->assertNotFound();
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
            ->post(route('tenant.attendance.marks.add', ['acme', $this->mine->id]), [])->assertForbidden();
    });
});
