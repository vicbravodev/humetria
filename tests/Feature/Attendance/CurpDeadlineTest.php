<?php

declare(strict_types=1);

use App\Modules\Attendance\Contracts\CurpDeadline;
use App\Modules\Attendance\Data\CurpDue;
use App\Modules\Attendance\Support\CompanyCurpDeadline;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;

mutates(CompanyCurpDeadline::class);

/*
 * The day the company's record must name each person by their CURP, by its size (Disposiciones de la STPS, Transitorio
 * Segundo), for whoever asks for the CURP outside Attendance (the employee's file).
 */
beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->b = Tenant::factory()->create();
});

it('dates the CURP by the active people of the company\'s centers in use, with the days left in its time zone, never counting another company', function (int $people, string $now, ?CurpDue $due): void {
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
    $plant = WorkCenter::factory()->for($this->a)->create();
    Employee::factory()->count($people)->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]);
    Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'work_center_id' => $plant->id]);
    Employee::factory()->count(3)->create(['tenant_id' => $this->b->id, 'work_center_id' => WorkCenter::factory()->for($this->b)->create()->id]);
    workIn($this->a);

    expect(resolve(CurpDeadline::class)->current())->toEqual($due);
})->with([
    'ten people: no day' => [10, '2029-12-30 18:00:00', null],
    'eleven, the evening before in Mexico City' => [11, '2030-01-01 05:00:00', new CurpDue('2030-01-01', 1)],
    'eleven, the day itself' => [11, '2030-01-01 07:00:00', new CurpDue('2030-01-01', 0)],
    'eleven, after it' => [11, '2030-02-01 18:00:00', new CurpDue('2030-01-01', 0)],
]);
