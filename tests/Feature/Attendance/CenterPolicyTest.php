<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Support\CenterPolicy;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

mutates(CenterPolicy::class);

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
