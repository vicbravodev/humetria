<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\AddMarkDirectly;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Jobs\SendMarkCorrected;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Organization\Contracts\Moves;
use App\Modules\Organization\Data\PositionChangeData;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

mutates(AddMarkDirectly::class);

// ASI-M6 of the 2026-11-30 audit: RH adds the mark a person forgot (the end of their last day before leaving, above all),
// with a note, as an approved request would, but with no request first.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    // Thursday the 5th: Ana started at 08:00 and never marked her end.
    $this->start = AttendanceMark::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id,
        'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2026-11-05 08:00', 'America/Mexico_City')->utc(),
    ]);
});

function addMark(object $test, MarkType $type, string $local, string $note = 'Salió a las 17:00, olvidó marcar.', ?string $employeeId = null): AttendanceMark
{
    return resolve(AddMarkDirectly::class)->handle($employeeId ?? $test->ana->id, $type, $local, $note, $test->hr->id);
}

describe('the action', function (): void {
    it('adds the mark at the local time of the person\'s center, by RH, with the note, to the log and the audit trail', function (): void {
        Log::spy();
        Queue::fake();

        $mark = addMark($this, MarkType::End, '2026-11-05 17:00');

        expect($mark->fresh())
            ->employee_id->toBe($this->ana->id)->work_center_id->toBe($this->center->id)->type->toBe(MarkType::End)
            ->method->toBe(MarkMethod::Correction)->corrects_mark_id->toBeNull()->corrected_by->toBe($this->hr->id)
            ->reason->toBe('Salió a las 17:00, olvidó marcar.')->timezone->toBe('America/Mexico_City')
            ->and($mark->marked_at?->equalTo(CarbonImmutable::parse('2026-11-05 17:00', 'America/Mexico_City')))->toBeTrue();
        expect(AuditEntry::query()->where('event', 'attendance.mark_added')->sole()->subject_id)->toBe($mark->id);
        Log::shouldHaveReceived('info')->with('attendance.mark_added_directly', ['mark_id' => $mark->id, 'employee_id' => $this->ana->id]);
        Queue::assertPushed(SendMarkCorrected::class, fn (SendMarkCorrected $job): bool => $job->markId === $mark->id);
    });

    it('adds the end of the last day of a person who left: they can no longer ask', function (): void {
        $this->ana->update(['deactivated_at' => now(), 'terminated_on' => '2026-11-05']);

        expect(addMark($this, MarkType::End, '2026-11-05 17:00')->type)->toBe(MarkType::End);
    });

    it('adds the end of a day of more than 16 hours: a long shift is recorded, never refused', function (): void {
        expect(addMark($this, MarkType::End, '2026-11-06 01:00')->type)->toBe(MarkType::End);
    });

    it('reads the time in the zone the day started, as the report shows it (a trip to Tijuana)', function (): void {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id, 'type' => MarkType::Start,
            'marked_at' => CarbonImmutable::parse('2026-11-09 08:00', 'America/Tijuana')->utc(), 'timezone' => 'America/Tijuana',
        ]);
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id, 'type' => MarkType::End,
            'marked_at' => CarbonImmutable::parse('2026-11-05 17:00', 'America/Mexico_City')->utc(),
        ]);

        $mark = addMark($this, MarkType::End, '2026-11-09 17:00');

        expect($mark->timezone)->toBe('America/Tijuana')
            ->and($mark->marked_at?->equalTo(CarbonImmutable::parse('2026-11-09 17:00', 'America/Tijuana')))->toBeTrue();
    });

    it('closes a day that started on a visit as a visit to the same center, in the base center\'s zone (criterio 5.4)', function (): void {
        $offices = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id, 'type' => MarkType::End,
            'marked_at' => CarbonImmutable::parse('2026-11-05 17:00', 'America/Mexico_City')->utc(),
        ]);
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id, 'type' => MarkType::Start,
            'marked_at' => CarbonImmutable::parse('2026-11-09 08:00', 'America/Mexico_City')->utc(), 'visit_center_id' => $offices->id,
        ]);

        $mark = addMark($this, MarkType::End, '2026-11-09 17:00');

        expect($mark)->visit_center_id->toBe($offices->id)->work_center_id->toBe($this->center->id)->timezone->toBe('America/Mexico_City');
        // A start closes nothing: no visit is guessed for it.
        expect(addMark($this, MarkType::Start, '2026-11-10 08:00')->visit_center_id)->toBeNull();
    });

    describe('the center of the day, for a person who changed center on the 10th', function (): void {
        beforeEach(function (): void {
            $this->tijuana = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
            $this->beto = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
            // The 10th, as RH records a change of position.
            $this->move = function (string $employeeId): void {
                $this->travelTo(CarbonImmutable::parse('2026-11-10 18:00:00', 'UTC'));
                resolve(Moves::class)->move(new PositionChangeData($employeeId, 'Operadora', null, null, $this->tijuana->id, null, CarbonImmutable::parse('2026-11-10')));
                $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
            };
            // As an import moves them: with no trail of where they were.
            $this->moveSilently = fn () => DB::table('employees')->where('id', $this->beto->id)->update(['work_center_id' => $this->tijuana->id]);
            $this->marked = fn (string $local, WorkCenter $center, MarkType $type = MarkType::Start) => AttendanceMark::factory()->create([
                'tenant_id' => $this->tenant->id, 'employee_id' => $this->beto->id, 'work_center_id' => $center->id, 'type' => $type,
                'marked_at' => CarbonImmutable::parse($local, $zone = $center->timezone ?? 'America/Mexico_City')->utc(), 'timezone' => $zone,
            ]);
            $this->workedDay = function (string $date, WorkCenter $center): void {
                ($this->marked)("{$date} 08:00", $center);
                ($this->marked)("{$date} 17:00", $center, MarkType::End);
            };
        });

        it('closes a day in the center where it started', function (): void {
            ($this->move)($this->ana->id);

            expect(addMark($this, MarkType::End, '2026-11-05 17:00'))->work_center_id->toBe($this->center->id)->timezone->toBe('America/Mexico_City');
        });

        it('closes a day in the center where it started though nothing says when they moved', function (): void {
            DB::table('employees')->where('id', $this->ana->id)->update(['work_center_id' => $this->tijuana->id]);

            expect(addMark($this, MarkType::End, '2026-11-05 17:00'))->work_center_id->toBe($this->center->id)->timezone->toBe('America/Mexico_City');
        });

        it('closes a night in the center where it started, though the person started in the new one soon after', function (): void {
            ($this->marked)('2026-11-09 22:00', $this->center);
            ($this->marked)('2026-11-10 07:30', $this->tijuana);
            ($this->move)($this->beto->id);

            $end = addMark($this, MarkType::End, '2026-11-10 06:30', employeeId: $this->beto->id);

            expect($end)->work_center_id->toBe($this->center->id)->timezone->toBe('America/Mexico_City')
                ->and($end->marked_at?->equalTo(CarbonImmutable::parse('2026-11-10 06:30', 'America/Mexico_City')))->toBeTrue();
        });

        it('refuses an end of someone with no marks', function (): void {
            expect(fn () => addMark($this, MarkType::End, '2026-11-05 17:00', employeeId: $this->beto->id))
                ->toThrow(fn (CorrectionRejected $e) => expect($e->reason)->toBe('sequence_invalid'));
        });

        it('takes the center, and its zone, of a day with no marks from where the person worked that day', function (string $local, string $center): void {
            ($this->move)($this->beto->id);

            expect(addMark($this, MarkType::Start, $local, employeeId: $this->beto->id))
                ->work_center_id->toBe($this->{$center}->id)->timezone->toBe($this->{$center}->timezone ?? 'America/Mexico_City');
        })->with([
            'before the change' => ['2026-11-05 09:00', 'center'],
            'the last day before the change' => ['2026-11-09 23:59', 'center'],
            'the day of the change' => ['2026-11-10 09:00', 'tijuana'],
        ]);

        it('takes it from the marks around the day when nothing says when they moved, and the one they have now when those say nothing', function (array $before, array $after, string $center): void {
            foreach ([...$before, ...$after] as $date => $where) {
                ($this->workedDay)($date, $this->{$where});
            }

            ($this->moveSilently)();

            expect(addMark($this, MarkType::Start, '2026-11-05 09:00', employeeId: $this->beto->id)->work_center_id)->toBe($this->{$center}->id);
        })->with([
            'the same before and after' => [['2026-11-04' => 'center'], ['2026-11-06' => 'center'], 'center'],
            'one before and another after' => [['2026-11-04' => 'center'], ['2026-11-06' => 'tijuana'], 'tijuana'],
            'only before' => [['2026-11-04' => 'center'], [], 'tijuana'],
            'only after' => [[], ['2026-11-06' => 'center'], 'tijuana'],
            'none' => [[], [], 'tijuana'],
        ]);
    });

    it('reopens the answered week it touches', function (): void {
        $week = WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);

        addMark($this, MarkType::End, '2026-11-05 17:00');

        expect($week->fresh()?->status)->toBe(WeekStatus::Pending);
    });

    it('refuses a time that leaves the day out of order, and one to come, adding nothing', function (MarkType $type, string $local, string $reason): void {
        expect(fn () => addMark($this, $type, $local))->toThrow(fn (CorrectionRejected $e) => expect($e->reason)->toBe($reason))
            ->and(AttendanceMark::query()->count())->toBe(1);
    })->with([
        'an end before its start' => [MarkType::End, '2026-11-05 07:00', 'sequence_invalid'],
        'a second start' => [MarkType::Start, '2026-11-05 09:00', 'sequence_invalid'],
        'a time to come' => [MarkType::End, '2026-11-12 09:00', 'future_time'],
    ]);

    it('requires a note of at least 10 characters, a member of the company and a person of it', function (): void {
        $globex = Tenant::factory()->create();
        $outsider = EmployeeFactory::new()->create(['tenant_id' => $globex->id]);
        workIn($this->tenant);

        expect(fn () => addMark($this, MarkType::End, '2026-11-05 17:00', 'Corregida'))->toThrow(InvalidArgumentException::class)
            ->and(fn () => addMark($this, MarkType::End, '2026-11-05 17:00', employeeId: $outsider->id))->toThrow(InvalidArgumentException::class)
            ->and(fn () => resolve(AddMarkDirectly::class)->handle($this->ana->id, MarkType::End, '2026-11-05 17:00', 'Salió a las 17:00, olvidó marcar.', memberOf($globex, TenantRole::Hr)->id))->toThrow(InvalidArgumentException::class)
            ->and(AttendanceMark::query()->withoutGlobalScopes()->count())->toBe(1);
        expect(addMark($this, MarkType::End, '2026-11-05 17:00', 'Corregida.')->reason)->toBe('Corregida.');
    });
});

describe('from the report', function (): void {
    it('adds the mark with the note and goes back with the news', function (): void {
        $this->actingAs($this->hr)->from('/admin/acme/attendance/report');

        $this->post(route('tenant.attendance.marks.add', ['acme', $this->ana->id]), ['type' => 'end', 'at' => '2026-11-05 17:00', 'note' => 'Salió a las 17:00, olvidó marcar.'])
            ->assertRedirect('/admin/acme/attendance/report')
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Marca agregada. Queda en la bitácora a tu nombre, con tu nota.']);
        expect(AttendanceMark::query()->where('type', MarkType::End)->sole()->corrected_by)->toBe($this->hr->id);
    });

    it('says beside the time why it refuses it, adding nothing', function (string $at, string $message): void {
        $this->actingAs($this->hr);

        $this->post(route('tenant.attendance.marks.add', ['acme', $this->ana->id]), ['type' => 'end', 'at' => $at, 'note' => 'Salió a las 7:00, olvidó marcar.'])
            ->assertSessionHasErrors(['at' => $message]);
        expect(AttendanceMark::query()->count())->toBe(1);
    })->with([
        'before its start' => ['2026-11-05 07:00', 'Con esa hora el día queda en desorden: la salida sería antes de su entrada o con otra jornada abierta. Revisa la hora y el día.'],
        'to come' => ['2026-11-12 09:00', 'Esa hora aún no llega. Revisa la hora y el día.'],
    ]);

    it('asks for a type, a local time and the note, in Spanish', function (): void {
        $this->actingAs($this->hr);

        $this->post(route('tenant.attendance.marks.add', ['acme', $this->ana->id]), ['type' => 'nap', 'at' => '5 nov', 'note' => 'Ya'])
            ->assertSessionHasErrors([
                'type' => 'El tipo de marca seleccionado no es válido.',
                'at' => 'El campo hora debe tener el formato Y-m-d H:i.',
                'note' => 'El campo nota debe tener al menos 10 caracteres.',
            ]);
    });

    it('does not let a viewer add a mark', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->post(route('tenant.attendance.marks.add', ['acme', $this->ana->id]), ['type' => 'end', 'at' => '2026-11-05 17:00', 'note' => 'Salió a las 17:00, olvidó marcar.'])->assertForbidden();
    });

    it('answers 404 to a person of another company, by its URL', function (): void {
        $globex = Tenant::factory()->create();
        $foreign = EmployeeFactory::new()->create(['tenant_id' => $globex->id]);
        workIn($this->tenant);
        $this->actingAs($this->hr);

        $this->post(route('tenant.attendance.marks.add', ['acme', $foreign->id]), ['type' => 'end', 'at' => '2026-11-05 17:00', 'note' => 'Salió a las 17:00, olvidó marcar.'])->assertNotFound();
        expect(AttendanceMark::query()->withoutGlobalScopes()->count())->toBe(1);
    });
});
