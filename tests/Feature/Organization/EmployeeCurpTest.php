<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\CreateEmployee;
use App\Modules\Organization\Actions\UpdateEmployee;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Http\Requests\EmployeeRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

mutates(CreateEmployee::class, UpdateEmployee::class, EmployeeRequest::class);

/*
 * RH writes each person's CURP in their file (Disposiciones de la STPS, Cuarta III: the record for the authority names
 * each person by it). It is kept encrypted with its hash, as when the person writes it in their portal.
 */
beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    $this->owner = ownerOf($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
});

/** The fields of Mariana, with `$overrides`. */
function curpForm(WorkCenter $workCenter, array $overrides = []): array
{
    return [
        'name' => 'Mariana Torres',
        'email' => 'mariana@acme.mx',
        'gender' => 'female',
        'work_center_id' => $workCenter->id,
        'area' => 'Producción',
        'job_title' => 'Operadora',
        ...$overrides,
    ];
}

function curpEmployeeOf(Tenant $tenant, WorkCenter $center, ?string $curp = null): Employee
{
    $employee = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'gender' => Gender::Female, 'email' => fake()->unique()->safeEmail()]);

    if ($curp !== null) {
        $employee->forceFill(['curp' => $curp, 'curp_hash' => hash_hmac('sha256', $curp, config()->string('app.key'))])->save();
    }

    return $employee;
}

it('keeps the CURP RH writes when correcting a person, uppercased, encrypted and with its hash, and logs only that it changed', function (): void {
    Log::spy();
    $mariana = curpEmployeeOf($this->tenant, $this->plant);

    $this->actingAs($this->owner)
        ->put(route('tenant.employees.update', [$this->tenant, $mariana->id]), curpForm($this->plant, ['curp' => ' hegg560427mvzrrl04 ']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $stored = Employee::query()->withoutGlobalScopes()->findOrFail($mariana->id);

    expect($stored->curp)->toBe('HEGG560427MVZRRL04')
        ->and($stored->curp_hash)->toBe(hash_hmac('sha256', 'HEGG560427MVZRRL04', config()->string('app.key')))
        ->and(DB::table('employees')->where('id', $mariana->id)->value('curp'))->not->toContain('HEGG');
    Log::shouldHaveReceived('info')->with('organization.identity_recorded', ['employee_id' => $mariana->id, 'fields' => ['curp'], 'gender_filled' => false])->once();
});

it('keeps the CURP of a person RH adds', function (): void {
    $this->actingAs($this->owner)
        ->post(route('tenant.employees.store', $this->tenant), curpForm($this->plant, ['curp' => 'HEGG560427MVZRRL04']))
        ->assertSessionHasNoErrors();

    expect(Employee::query()->withoutGlobalScopes()->sole()->curp)->toBe('HEGG560427MVZRRL04');
});

it('leaves the CURP on file when the field comes empty or is not sent', function (?string $curp): void {
    $mariana = curpEmployeeOf($this->tenant, $this->plant, 'HEGG560427MVZRRL04');

    $this->actingAs($this->owner)
        ->put(route('tenant.employees.update', [$this->tenant, $mariana->id]), curpForm($this->plant, $curp === null ? [] : ['curp' => $curp]))
        ->assertSessionHasNoErrors();

    expect(Employee::query()->withoutGlobalScopes()->findOrFail($mariana->id)->curp)->toBe('HEGG560427MVZRRL04');
})->with(['empty' => '', 'not sent' => null]);

it('changes the CURP on file for another one', function (): void {
    $mariana = curpEmployeeOf($this->tenant, $this->plant, 'HEGG560427MVZRRL04');

    $this->actingAs($this->owner)
        ->put(route('tenant.employees.update', [$this->tenant, $mariana->id]), curpForm($this->plant, ['curp' => 'MAGA850704MNERRN06']))
        ->assertSessionHasNoErrors();

    expect(Employee::query()->withoutGlobalScopes()->findOrFail($mariana->id)->curp)->toBe('MAGA850704MNERRN06');
});

it('rejects a CURP that is not one, and saves nothing of the form', function (string $curp): void {
    $mariana = curpEmployeeOf($this->tenant, $this->plant);

    $this->actingAs($this->owner)
        ->put(route('tenant.employees.update', [$this->tenant, $mariana->id]), curpForm($this->plant, ['curp' => $curp, 'job_title' => 'Supervisora']))
        ->assertSessionHasErrors(['curp' => 'La CURP no tiene un formato válido.']);

    expect(Employee::query()->withoutGlobalScopes()->findOrFail($mariana->id))
        ->curp->toBeNull()
        ->job_title->not->toBe('Supervisora');
})->with([
    'wrong check digit' => 'HEGG560427MVZRRL05',
    'too short' => 'HEGG560427MVZRRL0',
    'too long' => 'HEGG560427MVZRRL044',
]);

it('rejects a CURP that is already another person\'s of the company, but not one of another company nor the person\'s own', function (): void {
    $mariana = curpEmployeeOf($this->tenant, $this->plant);
    $ana = curpEmployeeOf($this->tenant, $this->plant, 'HEGG560427MVZRRL04');
    $other = Tenant::factory()->create();
    curpEmployeeOf($other, WorkCenter::factory()->for($other)->create(), 'MAGA850704MNERRN06');

    $this->actingAs($this->owner)
        ->put(route('tenant.employees.update', [$this->tenant, $mariana->id]), curpForm($this->plant, ['curp' => 'HEGG560427MVZRRL04']))
        ->assertSessionHasErrors(['curp' => 'Esta CURP ya está registrada en tu empresa.']);
    $this->actingAs($this->owner)
        ->put(route('tenant.employees.update', [$this->tenant, $ana->id]), curpForm($this->plant, ['curp' => 'HEGG560427MVZRRL04', 'email' => 'ana@acme.mx']))
        ->assertSessionHasNoErrors();
    $this->actingAs($this->owner)
        ->put(route('tenant.employees.update', [$this->tenant, $mariana->id]), curpForm($this->plant, ['curp' => 'MAGA850704MNERRN06']))
        ->assertSessionHasNoErrors();

    expect(Employee::query()->withoutGlobalScopes()->findOrFail($mariana->id)->curp)->toBe('MAGA850704MNERRN06');
});

it('lists only whether each person has a CURP and its last four characters, never the CURP', function (): void {
    curpEmployeeOf($this->tenant, $this->plant, 'HEGG560427MVZRRL04');
    curpEmployeeOf($this->tenant, $this->plant);

    $response = $this->actingAs($this->owner)->get(route('tenant.employees.index', $this->tenant));

    $response->assertInertia(fn ($page) => $page->has('employees.data', 2));
    $tails = collect($response->inertiaProps('employees.data'))->pluck('curp_tail')->sort()->values()->all();

    expect($tails)->toBe([null, 'RL04'])
        ->and(json_encode($response->inertiaProps(), JSON_THROW_ON_ERROR))->not->toContain('HEGG560427');
});

it('gives the page the day the record asks for the CURP, by the size of the company, and none up to ten people', function (int $people, ?array $due): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-17 12:00', 'America/Mexico_City'));
    Employee::factory()->count($people)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    $this->actingAs($this->owner)->get(route('tenant.employees.index', $this->tenant))
        ->assertInertia(fn ($page) => $page->where('curp_due', $due));
})->with([
    'ten people' => [10, null],
    'eleven people' => [11, ['day' => '2030-01-01', 'daysLeft' => 1111]],
]);

it('counts the active people without a CURP and lists only them with the filter, never of another company', function (): void {
    curpEmployeeOf($this->tenant, $this->plant, 'HEGG560427MVZRRL04')->update(['name' => 'Ana Con']);
    curpEmployeeOf($this->tenant, $this->plant)->update(['name' => 'Beto Sin']);
    curpEmployeeOf($this->tenant, $this->plant)->update(['name' => 'Carla Sin']);
    curpEmployeeOf($this->tenant, $this->plant)->update(['name' => 'Dora Baja', 'deactivated_at' => now()]);
    $other = Tenant::factory()->create();
    curpEmployeeOf($other, WorkCenter::factory()->for($other)->create());

    $this->actingAs($this->owner)->get(route('tenant.employees.index', $this->tenant))
        ->assertInertia(fn ($page) => $page
            ->where('counts.without_curp', 2)
            ->where('filters.without_curp', false)
            ->where('employees.total', 3));

    $this->actingAs($this->owner)->get(route('tenant.employees.index', ['tenant' => $this->tenant, 'without_curp' => 1]))
        ->assertInertia(fn ($page) => $page
            ->where('counts.without_curp', 2)
            ->where('filters.without_curp', true)
            ->where('employees.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === ['Beto Sin', 'Carla Sin']));
});
