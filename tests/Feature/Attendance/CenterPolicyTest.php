<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Support\BaseRules;
use App\Modules\Attendance\Support\CenterPolicy;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

mutates(CenterPolicy::class, BaseRules::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->office = WorkCenter::factory()->for($this->tenant)->create();
});

/** The plant's own rules: out of zone allowed, no QR on the start and end, the QR on the breaks. */
function plantRules(WorkCenter $center, CenterMode $mode = CenterMode::Company): AttendanceCenterMode
{
    return AttendanceCenterMode::factory()->create([
        'tenant_id' => $center->tenant_id,
        'work_center_id' => $center->id,
        'mode' => $mode,
        'out_of_zone' => OutOfZoneRule::AllowAndFlag,
        'require_qr_onsite' => false,
        'require_qr_breaks' => true,
    ]);
}

/** @return array{0: OutOfZoneRule, 1: bool, 2: bool} */
function threeRules(AttendancePolicy $policy): array
{
    return [$policy->out_of_zone, $policy->require_qr_onsite, $policy->require_qr_breaks];
}

it('gives the company\'s policy to a center with no rules of its own', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'max_accuracy_m' => 40]);

    expect(threeRules(CenterPolicy::for($this->plant->id)))->toBe([OutOfZoneRule::Block, true, false])
        ->and(CenterPolicy::for($this->plant->id)->max_accuracy_m)->toBe(40);
});

it('gives the defaults while the company has saved no policy, and keeps the center\'s rules unapplied: the permission is off by default', function (): void {
    plantRules($this->plant);

    expect(threeRules(CenterPolicy::for($this->plant->id)))->toBe([OutOfZoneRule::Block, true, false])
        ->and(CenterPolicy::for($this->plant->id)->exists)->toBeFalse();
});

it('uses the center\'s own rules over the company\'s once the company lets its centers change them, and only for that center', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'retention_months' => 24]);
    plantRules($this->plant);

    $plant = CenterPolicy::for($this->plant->id);

    expect(threeRules($plant))->toBe([OutOfZoneRule::AllowAndFlag, false, true])
        // The rest stays the company's: retention, tolerance, trusted staff.
        ->and($plant->retention_months)->toBe(24)
        ->and(threeRules(CenterPolicy::for($this->office->id)))->toBe([OutOfZoneRule::Block, true, false]);
});

it('inherits each rule the center left empty', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'out_of_zone' => OutOfZoneRule::AllowAndFlag, 'require_qr_breaks' => true]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'require_qr_onsite' => false]);

    expect(threeRules(CenterPolicy::for($this->plant->id)))->toBe([OutOfZoneRule::AllowAndFlag, false, true]);
});

it('keeps the center\'s own rules without applying them while the permission is off', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => false]);
    $own = plantRules($this->plant);

    expect(threeRules(CenterPolicy::for($this->plant->id)))->toBe([OutOfZoneRule::Block, true, false])
        ->and($own->fresh()?->require_qr_onsite)->toBeFalse();
});

it('does not apply them to a center in the field', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
    plantRules($this->plant, CenterMode::Field);

    expect(threeRules(CenterPolicy::for($this->plant->id)))->toBe([OutOfZoneRule::Block, true, false]);
});

it('never saves the company\'s policy through what it gives', function (): void {
    $saved = AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
    plantRules($this->plant);

    $merged = CenterPolicy::for($this->plant->id);

    expect($merged->exists)->toBeFalse()
        ->and($merged->is($saved))->toBeFalse()
        ->and($saved->fresh()?->require_qr_onsite)->toBeTrue();
});

it('gives many centers in one query', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
    plantRules($this->plant);

    DB::enableQueryLog();
    $many = CenterPolicy::forMany([$this->plant->id, $this->office->id]);

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and(array_keys($many))->toBe([$this->plant->id, $this->office->id])
        ->and(threeRules($many[$this->plant->id]))->toBe([OutOfZoneRule::AllowAndFlag, false, true])
        ->and(threeRules($many[$this->office->id]))->toBe([OutOfZoneRule::Block, true, false]);
});

it('never reads another company\'s rules', function (): void {
    $globex = Tenant::factory()->create();
    AttendancePolicy::factory()->create(['tenant_id' => $globex->id, 'centers_may_override' => true]);
    plantRules(WorkCenter::factory()->for($globex)->create());
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
    workIn($this->tenant);

    expect(threeRules(CenterPolicy::for($this->plant->id)))->toBe([OutOfZoneRule::Block, true, false]);
});

it('lets the database keep only a rule it knows, and the permission off by default', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    expect(AttendancePolicy::query()->sole()->fresh()?->centers_may_override)->toBeFalse();

    DB::table('attendance_center_modes')->insert(['id' => Str::uuid()->toString(), 'tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => 'company', 'out_of_zone' => 'maybe', 'created_at' => now(), 'updated_at' => now()]);
})->throws(QueryException::class, 'attendance_center_modes_out_of_zone_known');

/** @return array{0: int, 1: bool, 2: int|null} */
function overtimeRules(AttendancePolicy $policy): array
{
    return [$policy->late_tolerance_minutes, $policy->overtime_requires_authorization, $policy->internal_overtime_cap_hours];
}

/** The plant's own tolerance (20), authorization (asked) and cap (4 hours): the rules of criterio 4.1, v0.16. */
function plantOvertime(WorkCenter $center, CenterMode $mode = CenterMode::Company, int $cap = 4): AttendanceCenterMode
{
    return AttendanceCenterMode::factory()->create([
        'tenant_id' => $center->tenant_id,
        'work_center_id' => $center->id,
        'mode' => $mode,
        'late_tolerance_minutes' => 20,
        'overtime_requires_authorization' => true,
        'internal_overtime_cap_hours' => $cap,
    ]);
}

describe('tolerance, authorization of overtime and the internal cap (criterio 4.1, v0.16)', function (): void {
    it('uses the center\'s own over the company\'s once the company lets its centers change them', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'internal_overtime_cap_hours' => 6]);
        plantOvertime($this->plant);

        expect(overtimeRules(CenterPolicy::for($this->plant->id)))->toBe([20, true, 4])
            ->and(overtimeRules(CenterPolicy::for($this->office->id)))->toBe([10, false, 6]);
    });

    it('gives the company\'s while the permission is off, and the center keeps its own', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => false, 'internal_overtime_cap_hours' => 6]);
        $own = plantOvertime($this->plant);

        expect(overtimeRules(CenterPolicy::for($this->plant->id)))->toBe([10, false, 6])
            ->and($own->fresh()?->late_tolerance_minutes)->toBe(20);
    });

    it('applies them to a center in the field, where zone and QR do not apply', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
        AttendanceCenterMode::factory()->create([
            'tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Field,
            'require_qr_onsite' => false, 'late_tolerance_minutes' => 20, 'overtime_requires_authorization' => true, 'internal_overtime_cap_hours' => 4,
        ]);

        $plant = CenterPolicy::for($this->plant->id);

        expect(overtimeRules($plant))->toBe([20, true, 4])
            ->and($plant->require_qr_onsite)->toBeTrue();
    });

    it('reads a cap of 0 as no cap, over a company that has one', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'internal_overtime_cap_hours' => 6]);
        plantOvertime($this->plant, cap: 0);

        expect(CenterPolicy::for($this->plant->id)->internal_overtime_cap_hours)->toBeNull();
    });

    it('inherits each one the center left empty, also a tolerance the company turned off', function (): void {
        AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'late_tolerance_minutes' => 0, 'overtime_requires_authorization' => true, 'internal_overtime_cap_hours' => 6]);
        AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'require_qr_breaks' => true]);

        expect(overtimeRules(CenterPolicy::for($this->plant->id)))->toBe([0, true, 6]);
    });

    it('counts the six rules a center applies of its own, and only the three new ones in the field', function (): void {
        $company = AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true]);
        $all = plantRules($this->plant)->fill(['late_tolerance_minutes' => 0, 'overtime_requires_authorization' => false, 'internal_overtime_cap_hours' => 0]);

        expect(CenterPolicy::ownCount($company, $all))->toBe(6)
            ->and(CenterPolicy::ownCount($company, (clone $all)->fill(['mode' => CenterMode::Field])))->toBe(3)
            ->and(CenterPolicy::ownCount($company, (clone $all)->fill(['mode' => CenterMode::Field, 'internal_overtime_cap_hours' => null])))->toBe(2)
            ->and(CenterPolicy::ownCount($company->fill(['centers_may_override' => false]), $all))->toBe(0)
            ->and(CenterPolicy::ownCount($company, null))->toBe(0);
    });
});

it('lists the centers that keep a rule of their own: any of the six on the company\'s mode, and only the three of time in the field', function (): void {
    $store = WorkCenter::factory()->for($this->tenant)->create();
    $route = WorkCenter::factory()->for($this->tenant)->create();
    $empty = WorkCenter::factory()->for($this->tenant)->create();
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'late_tolerance_minutes' => 0]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id, 'mode' => CenterMode::Field, 'late_tolerance_minutes' => 20]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $store->id, 'mode' => CenterMode::Field, 'internal_overtime_cap_hours' => 0]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $route->id, 'mode' => CenterMode::Field, 'require_qr_onsite' => false]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $empty->id, 'mode' => CenterMode::Company]);

    expect(AttendanceCenterMode::withOwnRules())->toEqualCanonicalizing([$this->plant->id => true, $this->office->id => true, $store->id => true]);
});

it('lists a center in the field with only an authorization of its own, asked or not', function (bool $asked): void {
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Field, 'overtime_requires_authorization' => $asked]);

    expect(AttendanceCenterMode::withOwnRules())->toBe([$this->plant->id => true]);
})->with([true, false]);

it('holds each person to the rules of their base center, in the queries of one center however many people', function (): void {
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'centers_may_override' => true, 'late_tolerance_minutes' => 10]);
    plantRules($this->plant)->update(['late_tolerance_minutes' => 25]);

    $this->expectsDatabaseQueryCount(2);

    $rules = BaseRules::of(['ana' => $this->plant->id, 'luis' => $this->office->id, 'eva' => $this->plant->id]);

    expect(array_keys($rules))->toBe(['ana', 'luis', 'eva'])
        ->and(array_map(fn (AttendancePolicy $policy): int => $policy->late_tolerance_minutes, $rules))->toBe(['ana' => 25, 'luis' => 10, 'eva' => 25])
        ->and(array_map(fn (AttendancePolicy $policy): OutOfZoneRule => $policy->out_of_zone, $rules))->toBe(['ana' => OutOfZoneRule::AllowAndFlag, 'luis' => OutOfZoneRule::Block, 'eva' => OutOfZoneRule::AllowAndFlag]);
});
