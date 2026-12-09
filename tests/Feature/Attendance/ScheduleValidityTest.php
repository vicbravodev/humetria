<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\SaveSchedule;
use App\Modules\Attendance\Actions\SaveSchedules;
use App\Modules\Attendance\Enums\LunchRule;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Exceptions\ScheduleStartLocked;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\ScheduleTimeline;
use App\Modules\Attendance\Support\WorkedDay;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

mutates(SaveSchedule::class, SaveSchedules::class, AttendanceSchedule::class);

const WEEK_9_TO_6 = [1 => 540, 2 => 540, 3 => 540, 4 => 540, 5 => 540, 6 => 0, 7 => 0];

/** How the audit trail keeps a week: a list from Monday to Sunday, which the audit page reads as one. */
const WEEK_9_TO_6_LIST = [540, 540, 540, 540, 540, 0, 0];

beforeEach(function (): void {
    // Wednesday 11 Nov 2026, noon in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
});

describe('the migration', function (): void {
    it('gives the schedules that already exist «since always», and going back keeps the one in effect today', function (): void {
        $migration = require database_path('migrations/2027_01_28_100000_add_valid_from_to_attendance_schedules.php');
        $legacy = AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
        $this->travelTo(CarbonImmutable::parse('2026-11-20 18:00:00', 'UTC'));
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'valid_from' => '2026-11-01', 'minutes_by_weekday' => WEEK_9_TO_6]);
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'valid_from' => '2026-12-01']);

        $migration->down();

        expect(Schema::hasColumn('attendance_schedules', 'valid_from'))->toBeFalse()
            ->and(DB::table('attendance_schedules')->where('employee_id', $this->ana->id)->pluck('minutes_by_weekday')->map(fn (string $json): mixed => json_decode($json, true))->all())
            ->toBe([WEEK_9_TO_6])
            ->and(DB::table('attendance_schedules')->where('id', $legacy->id)->exists())->toBeFalse();

        $migration->up();

        expect(DB::table('attendance_schedules')->where('employee_id', $this->ana->id)->value('valid_from'))->toBe('1970-01-01');
    });
});

describe('saving a schedule with a start date', function (): void {
    it('starts today by default and keeps the schedule it replaces', function (): void {
        $first = resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-01-01'));
        $second = resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0]);

        expect(AttendanceSchedule::query()->where('employee_id', $this->ana->id)->orderBy('valid_from')->pluck('valid_from')->map->toDateString()->all())
            ->toBe(['2026-01-01', '2026-11-11'])
            ->and($second->valid_from->toDateString())->toBe('2026-11-11')
            ->and($first->fresh()->minutes_by_weekday)->toBe(WEEK_9_TO_6);
    });

    it('takes today in the company\'s zone, not in UTC', function (): void {
        // 04:00 UTC of the 12th is still the 11th, 22:00, in Mexico City.
        $this->travelTo(CarbonImmutable::parse('2026-11-12 04:00:00', 'UTC'));

        $schedule = resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6);

        expect($schedule->valid_from->toDateString())->toBe('2026-11-11');
    });

    it('changes in place the schedule that starts the same day', function (): void {
        $first = resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-12-01'));
        $again = resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Night, WorkMode::Remote, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-12-01'));

        expect(AttendanceSchedule::query()->where('employee_id', $this->ana->id)->sole())
            ->id->toBe($first->id)
            ->and($again->id)->toBe($first->id)
            ->and($again->shift_type)->toBe(ShiftType::Night);
    });

    it('lets RH start one in the past, to correct, and puts it in its place', function (): void {
        resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-03-01'));
        resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-06-01'));
        resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Night, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-04-01'));

        expect(AttendanceSchedule::query()->where('employee_id', $this->ana->id)->orderBy('valid_from')->get()->map(fn (AttendanceSchedule $s): string => $s->valid_from->toDateString().' '.$s->shift_type->value)->all())
            ->toBe(['2026-03-01 day', '2026-04-01 night', '2026-06-01 day']);
    });

    it('records in the audit trail what it replaced and what it left, without a person\'s name', function (): void {
        $before = resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, [1 => 540, 2 => null, 3 => null, 4 => null, 5 => null, 6 => null, 7 => null], CarbonImmutable::parse('2026-01-01'));
        $after = resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Mixed, WorkMode::Remote, [1 => 420, 2 => 420, 3 => 420, 4 => 420, 5 => 420, 6 => 0, 7 => 0], null, CarbonImmutable::parse('2026-03-01'), lunchMinutes: 60, lunchRule: LunchRule::OnSite);

        $entries = AuditEntry::query()->where('event', 'attendance.schedule_saved')->orderBy('created_at')->orderBy('id')->get();

        expect($entries)->toHaveCount(2)
            ->and($entries[0]->metadata)->toEqual([
                'employee_id' => $this->ana->id,
                'valid_from' => '2026-01-01',
                'before' => null,
                'after' => ['valid_from' => '2026-01-01', 'shift_type' => 'day', 'work_mode' => 'onsite', 'minutes' => WEEK_9_TO_6_LIST, 'starts' => [540, null, null, null, null, null, null], 'lunch' => null, 'lunch_rule' => null],
            ])
            ->and($entries[1]->subject_id)->toBe($after->id)
            ->and($entries[1]->metadata['before'])->toEqual(['valid_from' => '2026-01-01', 'shift_type' => 'day', 'work_mode' => 'onsite', 'minutes' => WEEK_9_TO_6_LIST, 'starts' => [540, null, null, null, null, null, null], 'lunch' => null, 'lunch_rule' => null])
            ->and($entries[1]->metadata['after'])->toEqual(['valid_from' => '2026-03-01', 'shift_type' => 'mixed', 'work_mode' => 'remote', 'minutes' => [420, 420, 420, 420, 420, 0, 0], 'starts' => null, 'lunch' => 60, 'lunch_rule' => 'on_site'])
            ->and($before->id)->not->toBe($after->id)
            ->and(collect($entries)->map(fn (AuditEntry $entry): string => auditContent($entry))->implode(' '))->not->toContain($this->ana->name);
    });
});

describe('a start date in a week the person already answered', function (): void {
    // Confirmed week of Monday 2 November: its Sunday is the 8th and the next Monday the 9th.
    it('refuses it inside the last week confirmed or disputed, or before it, and takes the Monday after', function (string $status, string $date, bool $accepted): void {
        WeeklyConfirmation::factory()->{$status}()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);
        $save = fn () => resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse($date));

        if ($accepted) {
            expect($save()->valid_from->toDateString())->toBe($date);

            return;
        }

        expect($save(...))->toThrow(ScheduleStartLocked::class);
        expect(AttendanceSchedule::query()->count())->toBe(0)
            ->and(AuditEntry::query()->where('event', 'attendance.schedule_saved')->count())->toBe(0);
    })->with([
        'confirmed, its Monday' => ['confirmed', '2026-11-02', false],
        'confirmed, its Sunday' => ['confirmed', '2026-11-08', false],
        'confirmed, the Monday after' => ['confirmed', '2026-11-09', true],
        'confirmed, long before' => ['confirmed', '2026-01-05', false],
        'disputed, its Sunday' => ['disputed', '2026-11-08', false],
        'disputed, the Monday after' => ['disputed', '2026-11-09', true],
    ]);

    it('says which Monday is the first it takes, after the latest answered week of any status among several', function (): void {
        foreach ([['confirmed', '2026-10-05'], ['disputed', '2026-11-02'], ['confirmed', '2026-09-07']] as [$status, $week]) {
            WeeklyConfirmation::factory()->{$status}()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => $week]);
        }

        try {
            resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-11-05'));
            $this->fail('A date in an answered week was accepted.');
        } catch (ScheduleStartLocked $locked) {
            expect($locked->employeeId)->toBe($this->ana->id)
                ->and($locked->from->toDateString())->toBe('2026-11-09');
        }
    });

    it('lets RH correct the past in weeks nobody answered, and weeks pending or of another person never block', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bob->id, 'week_start' => '2026-11-02']);

        $schedule = resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-03-02'));

        expect($schedule->valid_from->toDateString())->toBe('2026-03-02');
    });

    it('does not mind the weeks of another company', function (): void {
        $other = Tenant::factory()->create();
        $stranger = EmployeeFactory::new()->create(['tenant_id' => $other->id]);
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $other->id, 'employee_id' => $stranger->id, 'week_start' => '2026-11-02']);
        workIn($this->tenant);

        expect(resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-11-03'))->valid_from->toDateString())->toBe('2026-11-03');
    });

    it('refuses the whole batch when one person is locked, leaving nobody changed', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bob->id, 'week_start' => '2026-11-02']);

        expect(fn () => resolve(SaveSchedules::class)->handle([$this->ana->id, $bob->id], ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-11-05')))
            ->toThrow(ScheduleStartLocked::class);
        expect(AttendanceSchedule::query()->count())->toBe(0);
    });
});

describe('a batch', function (): void {
    it('starts every schedule on one date even when the batch crosses midnight', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
        // 23:50 of the 11th in Mexico City; after the first person is saved it is already the 12th there.
        $this->travelTo(CarbonImmutable::parse('2026-11-11 23:50:00', 'America/Mexico_City'));
        $moved = false;
        Illuminate\Support\Facades\Event::listen('eloquent.created: '.AuditEntry::class, function () use (&$moved): void {
            if (! $moved) {
                $moved = true;
                $this->travelTo(CarbonImmutable::parse('2026-11-12 00:10:00', 'America/Mexico_City'));
            }
        });

        resolve(SaveSchedules::class)->handle([$this->ana->id, $bob->id], ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6);

        expect($moved)->toBeTrue()
            ->and(AttendanceSchedule::query()->pluck('valid_from')->map->toDateString()->unique()->all())->toBe(['2026-11-11']);
    });
});

describe('the lunch', function (): void {
    it('counts the half hour of a continuous lunch from the day its schedule starts, and the days before as before', function (): void {
        resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-01-01'));
        resolve(SaveSchedule::class)->handle($this->ana->id, ShiftType::Day, WorkMode::Onsite, WEEK_9_TO_6, null, CarbonImmutable::parse('2026-11-09'), lunchMinutes: 60, lunchRule: LunchRule::Continuous);
        $timeline = ScheduleTimeline::of([$this->ana->id]);
        // 09:00 to 18:00 in Mexico City with an hour of lunch marked: 480 between marks.
        $worked = function (string $date) use ($timeline): int {
            $marks = array_map(fn (array $mark): AttendanceMark => new AttendanceMark(['type' => $mark[0], 'marked_at' => CarbonImmutable::parse("{$date} {$mark[1]}", 'America/Mexico_City'), 'timezone' => 'America/Mexico_City']), [
                [MarkType::Start, '09:00'], [MarkType::BreakStart, '13:00'], [MarkType::BreakEnd, '14:00'], [MarkType::End, '18:00'],
            ]);

            return WorkedDay::hours(CarbonImmutable::parse($date), $marks, $timeline->on($this->ana->id, CarbonImmutable::parse($date)))->workedMinutes;
        };

        expect($worked('2026-11-06'))->toBe(480)
            ->and($worked('2026-11-09'))->toBe(510);
    });
});
