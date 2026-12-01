<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\ChangePosition;
use App\Modules\Organization\Contracts\Placements;
use App\Modules\Organization\Data\PositionChangeData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Support\AuditedPlacements;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;

mutates(AuditedPlacements::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    [$this->north, $this->south, $this->west] = WorkCenter::factory()->count(3)->for($this->tenant)->create()->all();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->north->id]);
});

/** Records at that moment (UTC) that the person moved, effective on that day; a null center changes only the job title. */
function placed(Employee $employee, string $recordedAt, string $effectiveOn, ?WorkCenter $center): void
{
    test()->travelTo(CarbonImmutable::parse($recordedAt, 'UTC'));
    resolve(ChangePosition::class)->handle($employee->refresh(), new PositionChangeData($employee->id, "Puesto {$recordedAt}", null, null, $center?->id, null, CarbonImmutable::parse($effectiveOn)));
}

it('gives the center the person had each day, across several changes', function (string $day, string $center): void {
    placed($this->ana, '2026-11-10 18:00', '2026-11-10', $this->south);
    placed($this->ana, '2026-11-15 18:00', '2026-11-15', null);
    placed($this->ana, '2026-11-20 18:00', '2026-11-20', $this->west);

    expect(resolve(Placements::class)->centerOn($this->ana->id, CarbonImmutable::parse($day)))->toBe($this->{$center}->id);
})->with([
    ['2026-11-01', 'north'], ['2026-11-09', 'north'], ['2026-11-10', 'south'], ['2026-11-16', 'south'], ['2026-11-19', 'south'], ['2026-11-20', 'west'], ['2026-12-31', 'west'],
]);

it('counts a change from the day it took effect, and never later than the day it was recorded', function (string $recordedAt, string $effectiveOn, string $day, string $center): void {
    placed($this->ana, $recordedAt, $effectiveOn, $this->south);

    expect(resolve(Placements::class)->centerOn($this->ana->id, CarbonImmutable::parse($day)))->toBe($this->{$center}->id);
})->with([
    'recorded late, before it took effect' => ['2026-11-10 18:00', '2026-11-05', '2026-11-04', 'north'],
    'recorded late, since it took effect' => ['2026-11-10 18:00', '2026-11-05', '2026-11-05', 'south'],
    'recorded ahead: the company already reads the new one' => ['2026-11-10 18:00', '2026-12-01', '2026-11-10', 'south'],
    'recorded ahead, the day before' => ['2026-11-10 18:00', '2026-12-01', '2026-11-09', 'north'],
    'the evening of the 9th in Mexico City' => ['2026-11-10 03:00', '2026-11-30', '2026-11-09', 'south'],
]);

it('lets the newest change say it all from the day it took effect, even before an older one', function (): void {
    placed($this->ana, '2026-11-10 18:00', '2026-11-10', $this->south);
    placed($this->ana, '2026-11-20 18:00', '2026-11-05', $this->west);

    expect(resolve(Placements::class)->centerOn($this->ana->id, CarbonImmutable::parse('2026-11-07')))->toBe($this->west->id)
        ->and(resolve(Placements::class)->centerOn($this->ana->id, CarbonImmutable::parse('2026-11-04')))->toBe($this->north->id);
});

it('reads the center of an edited person from the day it was edited', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 18:00', 'UTC'));
    resolve(App\Actions\RecordAudit::class)->handle('employee.updated', $this->ana, ['employee_id' => $this->ana->id, 'changes' => App\Modules\Organization\Support\Placement::diff(['work_center_id' => $this->south->id, 'job_title' => $this->ana->job_title, 'area_id' => $this->ana->area_id, 'job_grade_id' => $this->ana->job_grade_id], $this->ana)]);

    expect(resolve(Placements::class)->centerOn($this->ana->id, CarbonImmutable::parse('2026-11-09')))->toBe($this->south->id)
        ->and(resolve(Placements::class)->centerOn($this->ana->id, CarbonImmutable::parse('2026-11-10')))->toBe($this->north->id);
});

it('never reads the changes of another person, nor says anything of someone of another company', function (): void {
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->north->id]);
    placed($beto, '2026-11-10 18:00', '2026-11-10', $this->south);
    $other = Tenant::factory()->create();
    $outsider = Employee::factory()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id]);

    expect(resolve(Placements::class)->centerOn($this->ana->id, CarbonImmutable::parse('2026-11-01')))->toBe($this->north->id)
        ->and(resolve(Placements::class)->centerOn($outsider->id, CarbonImmutable::parse('2026-11-01')))->toBeNull();
});

it('gives none for a day before the person had one', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 18:00', 'UTC'));
    resolve(App\Actions\RecordAudit::class)->handle('employee.updated', $this->ana, ['changes' => ['work_center_id' => ['before' => null, 'after' => $this->north->id]]]);

    expect(resolve(Placements::class)->centerOn($this->ana->id, CarbonImmutable::parse('2026-11-09')))->toBeNull();
});
