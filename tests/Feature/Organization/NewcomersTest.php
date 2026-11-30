<?php

declare(strict_types=1);

use App\Modules\Organization\Contracts\Newcomers;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Support\CompanyNewcomers;
use App\Modules\Tenancy\Models\Tenant;

mutates(CompanyNewcomers::class);

// What Ingreso reads of a person: a hire comes without gender (it arrives with their CURP) and maybe without an area, and a
// union's roster without a center, so the Roster (which only gives people a tool can place) leaves them out.

beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    workIn($this->a);
});

it('finds a hire without gender, area nor center, and tells whether they still work here', function (): void {
    $hire = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Gerardo Treviño Flores', 'email' => 'gerardo@example.com', 'job_title' => 'Técnico', 'gender' => null, 'area_id' => null, 'work_center_id' => null, 'hired_on' => '2026-12-01']);
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id]);
    $elsewhere = Employee::factory()->create();
    $people = resolve(Newcomers::class);

    expect($people->find($hire->id))->toMatchObject(['id' => $hire->id, 'name' => 'Gerardo Treviño Flores', 'email' => 'gerardo@example.com', 'jobTitle' => 'Técnico', 'workCenterId' => null, 'active' => true])
        ->and($people->find($hire->id)?->hiredOn?->toDateString())->toBe('2026-12-01')
        ->and($people->find($gone->id)?->active)->toBeFalse()
        ->and($people->find($elsewhere->id))->toBeNull()
        ->and($people->find('not-a-uuid'))->toBeNull()
        ->and(array_keys($people->findMany([$hire->id, $gone->id, $elsewhere->id])))->toEqualCanonicalizing([$hire->id, $gone->id]);
});

it('tells the day someone who left left, and none for whoever works here (I4: Reclutamiento runs its retention from it)', function (): void {
    $here = Employee::factory()->create(['tenant_id' => $this->a->id]);
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'terminated_on' => '2027-01-15']);
    $people = resolve(Newcomers::class);

    expect($people->find($here->id)?->leftOn)->toBeNull()
        ->and($people->find($gone->id)?->leftOn?->toDateString())->toBe('2027-01-15')
        ->and($people->findMany([$gone->id])[$gone->id]->leftOn?->toDateString())->toBe('2027-01-15');
});

it('searches by name, accents and case aside, and offers only the active ones', function (): void {
    $hire = Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Gerardo Treviño Flores', 'gender' => null]);
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->a->id, 'name' => 'Gerardo Baja']);
    Employee::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Karla Ibarra']);
    Employee::factory()->create(['name' => 'Gerardo de otra empresa']);
    $people = resolve(Newcomers::class);

    expect($people->matchingIds('gerardo trevino'))->toBe([$hire->id])
        ->and($people->matchingIds('gerardo'))->toEqualCanonicalizing([$hire->id, $gone->id])
        ->and(array_map(fn ($person): string => $person->id, $people->active('gerardo', 20)))->toBe([$hire->id])
        ->and($people->active('', 1))->toHaveCount(1);
});
