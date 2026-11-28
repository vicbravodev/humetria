<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Actions\ChangePosition;
use App\Modules\Organization\Contracts\Moves;
use App\Modules\Organization\Data\PositionChangeData;
use App\Modules\Organization\Events\EmployeeMoved;
use App\Modules\Organization\Events\EmployeePositionChanged;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Organization\Support\ActionMoves;
use App\Modules\Organization\Support\Placement;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

mutates(ChangePosition::class, ActionMoves::class, Placement::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->office = WorkCenter::factory()->for($this->tenant)->create();
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create([
        'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'email' => 'ana@acme.mx', 'job_title' => 'Operadora',
        'area_id' => Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Producción'])->id, 'job_grade_id' => null,
    ]);
    $this->moves = resolve(Moves::class);
});

function moveTo(string $employeeId, array $changes = []): PositionChangeData
{
    return new PositionChangeData(...[
        'employeeId' => $employeeId, 'jobTitle' => 'Operadora', 'jobCategory' => null, 'jobLevel' => null,
        'workCenterId' => null, 'area' => null, 'effectiveOn' => CarbonImmutable::parse('2026-12-01'),
        ...$changes,
    ]);
}

it('changes title and grade without touching name, email or manager', function (): void {
    $this->moves->move(moveTo($this->ana->id, ['jobTitle' => 'Supervisora', 'jobCategory' => 'Supervisor', 'jobLevel' => 'B', 'area' => 'Almacén']));

    $ana = $this->ana->refresh();

    expect($ana->job_title)->toBe('Supervisora')
        ->and($ana->job_grade_id)->toBe(JobGrade::query()->where('category', 'Supervisor')->where('level', 'B')->sole()->id)
        ->and($ana->area_id)->toBe(Area::query()->where('name', 'Almacén')->sole()->id)
        ->and($ana->work_center_id)->toBe($this->plant->id)
        ->and($ana->name)->toBe('Ana López')
        ->and($ana->email)->toBe('ana@acme.mx')
        ->and($ana->manager_id)->toBe($this->boss->id);
});

it('leaves the area, grade and center as they are when they come empty', function (): void {
    $grade = JobGrade::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->ana->update(['job_grade_id' => $grade->id]);
    $area = $this->ana->area_id;

    $this->moves->move(moveTo($this->ana->id, ['jobTitle' => 'Supervisora', 'jobCategory' => 'Supervisor']));

    expect($this->ana->refresh()->only(['job_title', 'job_grade_id', 'area_id', 'work_center_id']))
        ->toBe(['job_title' => 'Supervisora', 'job_grade_id' => $grade->id, 'area_id' => $area, 'work_center_id' => $this->plant->id]);
});

it('fires EmployeePositionChanged even when the center stays', function (): void {
    Event::fake([EmployeePositionChanged::class, EmployeeMoved::class]);

    $this->moves->move(moveTo($this->ana->id, ['jobTitle' => 'Supervisora', 'workCenterId' => $this->plant->id]));

    Event::assertDispatchedTimes(EmployeePositionChanged::class, 1);
    Event::assertDispatched(EmployeePositionChanged::class, fn (EmployeePositionChanged $event): bool => $event->tenantId === $this->tenant->id && $event->employeeId === $this->ana->id);
    Event::assertNotDispatched(EmployeeMoved::class);
    expect(new EmployeePositionChanged('t', 'e'))->toBeInstanceOf(ShouldDispatchAfterCommit::class);
});

it('fires EmployeeMoved only when the center changes', function (): void {
    Event::fake([EmployeePositionChanged::class, EmployeeMoved::class]);

    $this->moves->move(moveTo($this->ana->id, ['workCenterId' => $this->office->id]));

    expect($this->ana->refresh()->work_center_id)->toBe($this->office->id);
    Event::assertDispatchedTimes(EmployeeMoved::class, 1);
    Event::assertDispatched(EmployeeMoved::class, fn (EmployeeMoved $event): bool => $event->tenantId === $this->tenant->id
        && $event->employeeId === $this->ana->id && $event->fromWorkCenterId === $this->plant->id && $event->toWorkCenterId === $this->office->id);
    Event::assertDispatchedTimes(EmployeePositionChanged::class, 1);
});

it('an inactive employee cannot be moved', function (): void {
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'job_title' => 'Operadora']);

    expect(fn () => $this->moves->move(moveTo($gone->id, ['jobTitle' => 'Supervisora'])))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('employeeId'));
    expect($gone->refresh()->job_title)->toBe('Operadora');
});

it('refuses a work center that is not one of the company', function (): void {
    $elsewhere = WorkCenter::factory()->for(Tenant::factory())->create();

    expect(fn () => $this->moves->move(moveTo($this->ana->id, ['workCenterId' => $elsewhere->id])))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('workCenterId'));
    expect($this->ana->refresh()->work_center_id)->toBe($this->plant->id);
});

it('writes employee.position_changed and an audit entry', function (): void {
    Log::spy();

    $this->moves->move(moveTo($this->ana->id, ['jobTitle' => 'Supervisora', 'workCenterId' => $this->office->id]));

    $metadata = [
        'employee_id' => $this->ana->id,
        'effective_on' => '2026-12-01',
        'changes' => [
            'work_center_id' => ['before' => $this->plant->id, 'after' => $this->office->id],
            'job_title' => ['before' => 'Operadora', 'after' => 'Supervisora'],
        ],
    ];
    $entry = AuditEntry::query()->where('event', 'employee.position_changed')->sole();

    expect($entry->subject_id)->toBe($this->ana->id)
        ->and($entry->tenant_id)->toBe($this->tenant->id)
        ->and($entry->metadata)->toEqual($metadata)
        ->and(auditContent($entry))->not->toContain('Ana')->not->toContain('ana@acme.mx');
    Log::shouldHaveReceived('info')->with('employee.position_changed', ['employee_id' => $this->ana->id, 'changed' => ['job_title', 'work_center_id'], 'effective_on' => '2026-12-01'])->once();
});

it('another company\'s employee is not found', function (string $id): void {
    expect(fn () => $this->moves->move(moveTo($id, ['jobTitle' => 'Supervisora'])))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('employeeId'));
})->with([
    'other company' => fn (): string => Employee::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'job_title' => 'Operadora'])->id,
    'not an id' => 'nope',
]);

it('leaves another company\'s employee as it was', function (): void {
    $luis = Employee::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'job_title' => 'Operador']);

    rescue(fn () => $this->moves->move(moveTo($luis->id, ['jobTitle' => 'Supervisor'])), report: false);

    expect(DB::table('employees')->where('id', $luis->id)->value('job_title'))->toBe('Operador');
});

it('gives the person the manager the move names', function (): void {
    $lead = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    $this->moves->move(moveTo($this->ana->id, ['jobTitle' => 'Supervisora', 'managerId' => $lead->id]));

    expect($this->ana->refresh()->manager_id)->toBe($lead->id)
        ->and(AuditEntry::query()->where('event', 'employee.manager_changed')->where('subject_id', $this->ana->id)->exists())->toBeTrue();
});

it('refuses a manager who left, and one who reports to the person, and changes nothing', function (string $who, string $message): void {
    $manager = match ($who) {
        'left' => Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id]),
        'reports' => Employee::factory()->reportingTo($this->ana)->create(),
    };

    expect(fn () => $this->moves->move(moveTo($this->ana->id, ['jobTitle' => 'Supervisora', 'managerId' => $manager->id])))
        ->toThrow(fn (ValidationException $refused) => expect($refused->errors())->toBe(['managerId' => [$message]]));

    expect($this->ana->refresh()->only(['job_title', 'manager_id']))->toBe(['job_title' => 'Operadora', 'manager_id' => $this->boss->id]);
})->with([
    'who left' => ['left', 'Esa persona está dada de baja.'],
    'a cycle' => ['reports', 'Esa persona le reporta, directa o indirectamente. Elige a alguien más.'],
]);
