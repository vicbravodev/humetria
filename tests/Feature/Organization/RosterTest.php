<?php

declare(strict_types=1);

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\StaffGroup;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Organization\Support\CompanyRoster;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

mutates(CompanyRoster::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->production = Area::factory()->create(['tenant_id' => $this->tenant->id] + ['name' => 'Producción']);
});

function rosterEmployee(Tenant $tenant, WorkCenter $workCenter, Area $area, array $attributes = []): Employee
{
    return Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $workCenter->id, 'area_id' => $area->id, ...$attributes]);
}

it('lists the active people of a work center by name, with their area, gender and job title', function (): void {
    $zoe = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Zoé Ruiz', 'gender' => Gender::Female, 'email' => 'zoe@acme.mx', 'mobile' => '+525511112222', 'job_title' => 'Supervisora']);
    $ana = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Ana López', 'gender' => Gender::Other, 'email' => null, 'mobile' => '+525512345678', 'job_title' => 'Operadora']);
    workIn($this->tenant);

    expect(resolve(Roster::class)->activeIn($this->plant->id))->toEqual([
        new RosterEntry($ana->id, 'Ana López', null, 'other', $this->production->id, 'Producción', $this->plant->id, true, 'Operadora', mobile: '+525512345678'),
        new RosterEntry($zoe->id, 'Zoé Ruiz', 'zoe@acme.mx', 'female', $this->production->id, 'Producción', $this->plant->id, true, 'Supervisora', mobile: '+525511112222'),
    ]);
});

it('lists only the ids of the active people of a work center', function (): void {
    $kept = rosterEmployee($this->tenant, $this->plant, $this->production);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['deactivated_at' => now()]);
    rosterEmployee($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), $this->production);
    workIn($this->tenant);

    expect(resolve(Roster::class)->activeIdsIn($this->plant->id))->toBe([$kept->id]);
    workIn(Tenant::factory()->create());
    expect(resolve(Roster::class)->activeIdsIn($this->plant->id))->toBe([]);
});

it('lists the ids of the active people of several work centers at once, by center', function (): void {
    $other = WorkCenter::factory()->for($this->tenant)->create();
    $empty = WorkCenter::factory()->for($this->tenant)->create();
    $a = rosterEmployee($this->tenant, $this->plant, $this->production);
    $b = rosterEmployee($this->tenant, $other, $this->production);
    rosterEmployee($this->tenant, $other, $this->production, ['deactivated_at' => now()]);
    workIn($this->tenant);

    expect(resolve(Roster::class)->activeIdsInMany([$this->plant->id, $other->id, $empty->id]))->toBe([$this->plant->id => [$a->id], $other->id => [$b->id], $empty->id => []]);
    workIn(Tenant::factory()->create());
    expect(resolve(Roster::class)->activeIdsInMany([$this->plant->id]))->toBe([$this->plant->id => []]);
});

it('keeps of the people given those still active, wherever they work, inside the company only', function (): void {
    $active = rosterEmployee($this->tenant, $this->plant, $this->production);
    $moved = rosterEmployee($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), $this->production);
    $gone = rosterEmployee($this->tenant, $this->plant, $this->production, ['deactivated_at' => now()]);
    workIn($this->tenant);

    expect(resolve(Roster::class)->activeAmong([$active->id, $moved->id, $gone->id]))->toEqualCanonicalizing([$active->id, $moved->id])
        ->and(resolve(Roster::class)->activeAmong([]))->toBe([]);
    workIn(Tenant::factory()->create());
    expect(resolve(Roster::class)->activeAmong([$active->id]))->toBe([]);
});

it('leaves out deactivated people and other work centers', function (): void {
    rosterEmployee($this->tenant, $this->plant, $this->production, ['deactivated_at' => now()]);
    rosterEmployee($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), $this->production);
    workIn($this->tenant);

    expect(resolve(Roster::class)->activeIn($this->plant->id))->toBe([]);
});

it('never lists another company\'s people', function (): void {
    rosterEmployee($this->tenant, $this->plant, $this->production);
    workIn(Tenant::factory()->create());

    expect(resolve(Roster::class)->activeIn($this->plant->id))->toBe([]);
});

it('finds a person by id, deactivated ones too, inside the company only', function (): void {
    $gone = rosterEmployee($this->tenant, $this->plant, $this->production, ['deactivated_at' => now(), 'gender' => Gender::Male]);
    workIn($this->tenant);

    expect(resolve(Roster::class)->find($gone->id)?->active)->toBeFalse()
        ->and(resolve(Roster::class)->find($gone->id)?->gender)->toBe('male')
        ->and(resolve(Roster::class)->find((string) Str::uuid()))->toBeNull();

    workIn(Tenant::factory()->create());

    expect(resolve(Roster::class)->find($gone->id))->toBeNull();
});

it('finds several people at once, by id', function (): void {
    $first = rosterEmployee($this->tenant, $this->plant, $this->production);
    $second = rosterEmployee($this->tenant, $this->plant, $this->production, ['deactivated_at' => now()]);
    workIn($this->tenant);

    $found = resolve(Roster::class)->findMany([$first->id, $second->id, (string) Str::uuid()]);

    expect(array_keys($found))->toEqualCanonicalizing([$first->id, $second->id])
        ->and($found[$second->id]->active)->toBeFalse();
});

it('returns the people found by name, not in the order they were registered', function (): void {
    $zoe = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Zoé Ruiz']);
    $ana = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Ana López']);
    workIn($this->tenant);

    expect(array_keys(resolve(Roster::class)->findMany([$zoe->id, $ana->id])))->toBe([$ana->id, $zoe->id]);
});

it('pages the given people by name, deactivated ones too, inside the company only', function (): void {
    $zoe = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Zoé Ruiz']);
    $ana = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Ana López', 'deactivated_at' => now()]);
    $luis = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Luis Mora']);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Berta, no pedida']);
    $other = Tenant::factory()->create();
    $outsider = rosterEmployee($other, WorkCenter::factory()->for($other)->create(), Area::factory()->create(['tenant_id' => $other->id]), ['name' => 'Alguien de otra empresa']);
    workIn($this->tenant);

    $page = resolve(Roster::class)->page(new RosterQuery(employeeIds: [$zoe->id, $ana->id, $luis->id, $outsider->id]), perPage: 2);

    expect($page->total())->toBe(3)
        ->and($page->lastPage())->toBe(2)
        ->and(array_map(fn (RosterEntry $person): string => $person->name, $page->items()))->toBe(['Ana López', 'Luis Mora']);
});

it('pages the active people of a work center when asked for one', function (): void {
    rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Ana López']);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Baja', 'deactivated_at' => now()]);
    rosterEmployee($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), $this->production, ['name' => 'Otro centro']);
    workIn($this->tenant);

    $page = resolve(Roster::class)->page(new RosterQuery(activeInWorkCenter: $this->plant->id));

    expect(array_map(fn (RosterEntry $person): string => $person->name, $page->items()))->toBe(['Ana López']);
});

it('narrows the page by name or number, and by area', function (): void {
    $sales = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ventas']);
    $ana = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Ana López', 'email' => 'ana@acme.mx']);
    $luis = rosterEmployee($this->tenant, $this->plant, $sales, ['name' => 'Luis Mora', 'email' => 'lmora@acme.mx', 'employee_number' => 'E-77']);
    $percent = rosterEmployee($this->tenant, $this->plant, $sales, ['name' => '100% Ventas', 'email' => null]);
    workIn($this->tenant);
    $names = fn (RosterQuery $query): array => array_map(fn (RosterEntry $person): string => $person->name, resolve(Roster::class)->page($query)->items());
    $ids = [$ana->id, $luis->id, $percent->id];

    expect($names(new RosterQuery(employeeIds: $ids, search: 'LÓP')))->toBe(['Ana López'])
        ->and($names(new RosterQuery(employeeIds: $ids, search: 'e-77')))->toBe(['Luis Mora'])
        ->and($names(new RosterQuery(employeeIds: $ids, search: '%')))->toBe(['100% Ventas'])
        ->and($names(new RosterQuery(employeeIds: $ids, areaId: $sales->id)))->toBe(['100% Ventas', 'Luis Mora'])
        ->and($names(new RosterQuery(employeeIds: [])))->toBe([]);
});

it('gives the ids of everyone a query matches, without paging', function (): void {
    // Fixed emails: the search also reads them, and a random one could contain «mora».
    $ana = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Ana López', 'email' => 'ana@acme.mx']);
    $luis = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Luis Mora', 'email' => 'luis@acme.mx']);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Baja', 'email' => 'baja@acme.mx', 'deactivated_at' => now()]);
    workIn($this->tenant);

    expect(resolve(Roster::class)->matchingIds(new RosterQuery(activeInWorkCenter: $this->plant->id)))->toBe([$ana->id, $luis->id])
        ->and(resolve(Roster::class)->matchingIds(new RosterQuery(activeInWorkCenter: $this->plant->id, search: 'mora')))->toBe([$luis->id]);
});

it('searches ignoring accents and case', function (): void {
    $jose = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'José Núñez']);
    workIn($this->tenant);

    expect(resolve(Roster::class)->matchingIds(new RosterQuery(employeeIds: [$jose->id], search: 'jose nunez')))->toBe([$jose->id])
        ->and(resolve(Roster::class)->matchingIds(new RosterQuery(employeeIds: [$jose->id], search: 'NÚÑ')))->toBe([$jose->id]);
});

it('takes any number of ids, past what Postgres binds one by one', function (): void {
    $ana = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Ana López']);
    workIn($this->tenant);
    $ids = [...array_map(fn (): string => (string) Str::uuid(), range(1, 70_000)), $ana->id, 'not-a-uuid'];

    expect(resolve(Roster::class)->page(new RosterQuery(employeeIds: $ids))->total())->toBe(1)
        ->and(resolve(Roster::class)->matchingIds(new RosterQuery(employeeIds: $ids)))->toBe([$ana->id])
        ->and(array_keys(resolve(Roster::class)->findMany($ids)))->toBe([$ana->id]);
});

it('tells whether a person is trusted staff, and no one else is', function (?StaffGroup $group, bool $trusted): void {
    $person = rosterEmployee($this->tenant, $this->plant, $this->production, ['staff_group' => $group]);
    workIn($this->tenant);

    expect(resolve(Roster::class)->find($person->id)?->trusted)->toBe($trusted);
})->with([
    'trusted' => [StaffGroup::Trusted, true],
    'unionized' => [StaffGroup::Unionized, false],
    'no group' => [null, false],
]);

it('tells the staff group and the job grade of a person, and null without them', function (): void {
    $grade = JobGrade::factory()->create(['tenant_id' => $this->tenant->id, 'category' => 'Operador', 'level' => 'G3']);
    $unionized = rosterEmployee($this->tenant, $this->plant, $this->production, ['staff_group' => StaffGroup::Unionized, 'job_grade_id' => $grade->id]);
    $trusted = rosterEmployee($this->tenant, $this->plant, $this->production, ['staff_group' => StaffGroup::Trusted]);
    $plain = rosterEmployee($this->tenant, $this->plant, $this->production);
    workIn($this->tenant);

    $people = resolve(Roster::class)->findMany([$unionized->id, $trusted->id, $plain->id]);

    expect([$people[$unionized->id]->staffGroup, $people[$unionized->id]->jobGradeId])->toBe(['unionized', $grade->id])
        ->and([$people[$trusted->id]->staffGroup, $people[$trusted->id]->jobGradeId])->toBe(['trusted', null])
        ->and([$people[$plain->id]->staffGroup, $people[$plain->id]->jobGradeId])->toBe([null, null]);
});

it('looks people up by their employee number, whatever its case, deactivated ones too, inside the company only', function (): void {
    $ana = rosterEmployee($this->tenant, $this->plant, $this->production, ['employee_number' => 'A-001']);
    $gone = rosterEmployee($this->tenant, $this->plant, $this->production, ['employee_number' => 'b-002', 'deactivated_at' => now()]);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['employee_number' => 'C-003']);
    rosterEmployee($this->tenant, $this->plant, $this->production);
    $other = Tenant::factory()->create();
    Employee::factory()->create(['tenant_id' => $other->id, 'employee_number' => 'A-001']);
    workIn($this->tenant);

    expect(resolve(Roster::class)->idsByEmployeeNumber(['a-001', 'B-002', 'Z-999', '']))->toBe(['a-001' => $ana->id, 'B-002' => $gone->id])
        ->and(resolve(Roster::class)->idsByEmployeeNumber([]))->toBe([]);

    workIn(Tenant::factory()->create());
    expect(resolve(Roster::class)->idsByEmployeeNumber(['A-001']))->toBe([]);
});

it('never searches the contact data of the people: an email or a mobile finds nobody', function (): void {
    $juan = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Juan Pérez', 'email' => 'jp@acme.mx', 'mobile' => '+525512345678']);
    workIn($this->tenant);
    $ids = fn (string $search): array => resolve(Roster::class)->matchingIds(new RosterQuery(search: $search));

    expect($ids('jp@acme'))->toBe([])
        ->and($ids('5512345678'))->toBe([])
        ->and($ids('juan'))->toBe([$juan->id]);
});

it('searches the roster by words in any order', function (): void {
    $juan = rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Juan Pérez', 'email' => 'jp@acme.mx', 'mobile' => '+525512345678']);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Juan Gómez', 'email' => 'jg@acme.mx', 'mobile' => '+525598765432']);
    workIn($this->tenant);
    $ids = fn (string $search): array => resolve(Roster::class)->matchingIds(new RosterQuery(search: $search));

    expect($ids('perez juan'))->toBe([$juan->id])
        ->and($ids('juan lopez'))->toBe([]);
});

it('finds the active people of the company by email, whatever the case or the spaces it is written with', function (): void {
    $ana = rosterEmployee($this->tenant, $this->plant, $this->production, ['email' => 'ana@acme.mx']);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['email' => 'gone@acme.mx', 'deactivated_at' => now()]);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['email' => null]);
    $other = Tenant::factory()->create();
    rosterEmployee($other, WorkCenter::factory()->for($other)->create(), Area::factory()->create(['tenant_id' => $other->id]), ['email' => 'ana@acme.mx']);
    workIn($this->tenant);

    expect(resolve(Roster::class)->idsByEmail(' ana@ACME.mx '))->toBe([$ana->id])
        ->and(resolve(Roster::class)->idsByEmail('gone@acme.mx'))->toBe([])
        ->and(resolve(Roster::class)->idsByEmail(''))->toBe([])
        ->and(resolve(Roster::class)->idsByEmail('nobody@acme.mx'))->toBe([]);
});

it('gives the date a person was hired, or null when the company did not capture it', function (): void {
    $hired = rosterEmployee($this->tenant, $this->plant, $this->production, ['hired_on' => '2026-11-04']);
    $unknown = rosterEmployee($this->tenant, $this->plant, $this->production, ['hired_on' => null]);
    workIn($this->tenant);

    expect(resolve(Roster::class)->find($hired->id)?->hiredOn?->toDateString())->toBe('2026-11-04')
        ->and(resolve(Roster::class)->find($unknown->id)?->hiredOn)->toBeNull();
});

it('lists the names of everyone in the company, deactivated ones included, and never those of another company', function (): void {
    rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Ana López']);
    rosterEmployee($this->tenant, $this->plant, $this->production, ['name' => 'Beto Ruiz', 'deactivated_at' => now()]);
    $other = Tenant::factory()->create();
    rosterEmployee($other, WorkCenter::factory()->for($other)->create(), Area::factory()->create(['tenant_id' => $other->id]), ['name' => 'Carla Ajena']);
    workIn($this->tenant);

    expect(resolve(Roster::class)->names())->toEqualCanonicalizing(['Ana López', 'Beto Ruiz']);
    workIn($other);
    expect(resolve(Roster::class)->names())->toBe(['Carla Ajena']);
});

it('gives the day a person left, or null while they work here', function (): void {
    $left = rosterEmployee($this->tenant, $this->plant, $this->production, ['deactivated_at' => now(), 'terminated_on' => '2026-11-04']);
    $works = rosterEmployee($this->tenant, $this->plant, $this->production, []);

    workIn($this->tenant);

    expect(resolve(Roster::class)->find($left->id)?->terminatedOn?->toDateString())->toBe('2026-11-04')
        ->and(resolve(Roster::class)->find($works->id)?->terminatedOn)->toBeNull();
});
