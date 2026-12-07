<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Attendance\OvertimeDayFactory;
use Database\Factories\Organization\EmployeeFactory;

/*
 * Who is held to authorize overtime (criterio 2.10): the rule of each person's base center, read today (4.1, 4.2), also
 * for whoever left the company.
 */
mutates(OvertimeRules::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->store = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    // Luis left the company: his days are still RH's to decide.
    $this->luis = EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->store->id]);
});

/** The company's policy with the authorization `$required`, letting its centers change it or not. */
function overtimePolicy(bool $required, bool $centersMayOverride = false): void
{
    AttendancePolicy::factory()->create(['tenant_id' => test()->tenant->id, 'overtime_requires_authorization' => $required, 'centers_may_override' => $centersMayOverride]);
}

/** `$center`'s own rule of authorization (null inherits the company's). */
function overtimeCenterRule(WorkCenter $center, ?bool $required): void
{
    AttendanceCenterMode::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'mode' => CenterMode::Company, 'overtime_requires_authorization' => $required]);
}

/** A day with overtime of `$person`. */
function overtimeRow(Employee $person): OvertimeDay
{
    return OvertimeDayFactory::new()->createOne(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);
}

it('requires no authorization of anyone by default', function (): void {
    overtimeRow($this->ana);

    expect(OvertimeRules::anyRequires())->toBeFalse()
        ->and(OvertimeRules::requiring([$this->ana->id, $this->luis->id]))->toBe([])
        ->and(OvertimeRules::days()->count())->toBe(0);
});

it('requires it of everyone, leavers included, when the company does', function (): void {
    overtimePolicy(true);

    expect(OvertimeRules::anyRequires())->toBeTrue()
        ->and(OvertimeRules::requiring([$this->ana->id, $this->luis->id]))->toEqualCanonicalizing([$this->ana->id, $this->luis->id]);
});

it('reads every day as it is when no center has a rule of its own, with no read of the roster', function (): void {
    overtimePolicy(true);
    $days = [overtimeRow($this->ana)->id, overtimeRow($this->luis)->id];

    $this->expectsDatabaseQueryCount(2);

    expect(OvertimeRules::days()->pluck('id')->all())->toEqualCanonicalizing($days);
});

it('follows the rule of each base center while the company lets its centers change it', function (): void {
    overtimePolicy(false, centersMayOverride: true);
    overtimeCenterRule($this->store, true);
    overtimeCenterRule($this->plant, null);
    overtimeRow($this->ana);
    $luis = overtimeRow($this->luis);

    expect(OvertimeRules::anyRequires())->toBeTrue()
        ->and(OvertimeRules::requiring([$this->ana->id, $this->luis->id]))->toBe([$this->luis->id])
        ->and(OvertimeRules::days()->pluck('id')->all())->toBe([$luis->id]);
});

it('leaves out the days of a center that no longer asks it, while the company does', function (): void {
    overtimePolicy(true, centersMayOverride: true);
    overtimeCenterRule($this->plant, false);
    overtimeRow($this->ana);
    $luis = overtimeRow($this->luis);

    expect(OvertimeRules::requiring([$this->ana->id, $this->luis->id]))->toBe([$this->luis->id])
        ->and(OvertimeRules::days()->pluck('id')->all())->toBe([$luis->id]);
});

it('applies no rule a center kept while the company does not let its centers change it', function (): void {
    overtimePolicy(false);
    overtimeCenterRule($this->store, true);
    overtimeRow($this->luis);

    expect(OvertimeRules::anyRequires())->toBeFalse()
        ->and(OvertimeRules::requiring([$this->luis->id]))->toBe([])
        ->and(OvertimeRules::days()->count())->toBe(0);
});

it('does not take a center that asks no authorization for one that asks it', function (): void {
    overtimePolicy(false, centersMayOverride: true);
    overtimeCenterRule($this->store, false);

    expect(OvertimeRules::anyRequires())->toBeFalse();
});
