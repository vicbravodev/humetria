<?php

declare(strict_types=1);

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Support\VacationsPendingWork;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

mutates(VacationsPendingWork::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme']));
    $this->travelTo('2026-11-04 18:00:00');
    $this->hr = memberHolding($this->tenant, ['manage-vacations', 'view-vacations']);
    $center = WorkCenter::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Planta Apodaca']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id, 'name' => 'Ana Solís']);
    $this->source = resolve(VacationsPendingWork::class);
});

/** @param  array<string, mixed>  $attributes */
function escalatedLeave(Employee $person, array $attributes = []): LeaveRequest
{
    return LeaveRequest::factory()->escalated()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, ...$attributes]);
}

it('is one of the sources of Pendientes, of Vacaciones', function (): void {
    expect(array_map(fn (PendingWork $source): string => $source::class, [...app()->tagged(PendingWork::TAG)]))->toContain(VacationsPendingWork::class)
        ->and($this->source->module())->toBe('vacations');
});

it('applies only to whoever manages vacations', function (): void {
    expect($this->source->appliesTo($this->hr))->toBeTrue()
        ->and($this->source->appliesTo(memberOf($this->tenant, TenantRole::Committee)))->toBeFalse();
});

it('brings the requests that reached RH, not those with the manager nor the answered ones', function (): void {
    escalatedLeave($this->ana, ['starts_on' => '2026-12-15', 'ends_on' => '2026-12-19', 'working_days' => 5, 'escalated_at' => '2026-11-06 03:00:00']);
    LeaveRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    LeaveRequest::factory()->escalated()->approved()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect($this->source->items($this->hr, 10))->toEqual([new PendingItem(
        'vacations',
        'Solicitud de 5 días (del 15 dic al 19 dic)',
        'Ana Solís',
        'Planta Apodaca',
        // 03:00 UTC is still the day before in Mexico City.
        '2026-11-05',
        '2026-12-15',
        '/admin/acme/vacations/requests?tab=attend',
        'Revisar',
    )])->and($this->source->count($this->hr))->toBe(1);
});

it('says one day in singular, and the months of a span that crosses them', function (): void {
    escalatedLeave($this->ana, ['starts_on' => '2026-12-31', 'ends_on' => '2026-12-31', 'working_days' => 1]);
    escalatedLeave($this->ana, ['starts_on' => '2027-01-29', 'ends_on' => '2027-02-02', 'working_days' => 3]);

    expect(array_map(fn (PendingItem $item): string => $item->title, $this->source->items($this->hr, 10)))
        ->toBe(['Solicitud de 1 día (del 31 dic al 31 dic)', 'Solicitud de 3 días (del 29 ene al 2 feb)']);
});

it('hands the one that starts soonest first, up to the limit, and counts them all', function (): void {
    escalatedLeave($this->ana, ['starts_on' => '2026-12-20', 'ends_on' => '2026-12-21']);
    escalatedLeave($this->ana, ['starts_on' => '2026-12-10', 'ends_on' => '2026-12-11']);

    expect(array_map(fn (PendingItem $item): ?string => $item->dueOn, $this->source->items($this->hr, 1)))->toBe(['2026-12-10'])
        ->and(array_map(fn (PendingItem $item): ?string => $item->dueOn, $this->source->items($this->hr, 2)))->toBe(['2026-12-10', '2026-12-20'])
        ->and($this->source->count($this->hr))->toBe(2);
});

it('never brings the requests of another company', function (): void {
    $other = Tenant::factory()->create();
    escalatedLeave(Employee::factory()->create(['tenant_id' => $other->id]));

    expect($this->source->items($this->hr, 10))->toBe([])
        ->and($this->source->count($this->hr))->toBe(0);
});

it('counts in one query', function (): void {
    foreach (range(1, 3) as $day) {
        escalatedLeave(Employee::factory()->create(['tenant_id' => $this->tenant->id]), ['starts_on' => "2026-12-0{$day}", 'ends_on' => "2026-12-0{$day}"]);
    }

    // Its roles and permissions, which a panel page has already read.
    $this->source->appliesTo($this->hr);

    $this->expectsDatabaseQueryCount(1);
    expect($this->source->count($this->hr))->toBe(3);
});

it('reads its rows in six queries whatever their number', function (): void {
    foreach (range(1, 3) as $day) {
        escalatedLeave(Employee::factory()->create(['tenant_id' => $this->tenant->id]), ['starts_on' => "2026-12-0{$day}", 'ends_on' => "2026-12-0{$day}"]);
    }

    // Its roles and permissions, which a panel page has already read.
    $this->source->appliesTo($this->hr);

    // The requests, the corrected start dates, the people and their areas, the work centers and the company's slug.
    $this->expectsDatabaseQueryCount(6);
    expect($this->source->items($this->hr, 10))->toHaveCount(3);
});

it('needs the page it links to: whoever may resolve but not view vacations gets nothing', function (): void {
    workIn($company = Tenant::factory()->create());
    $blind = memberHolding($company, ['manage-vacations']);
    escalatedLeave(Employee::factory()->create(['tenant_id' => $company->id]));

    expect($this->source->appliesTo($blind))->toBeFalse()
        ->and($this->source->count($blind))->toBe(0)
        ->and($this->source->items($blind, 10))->toBe([]);
});
