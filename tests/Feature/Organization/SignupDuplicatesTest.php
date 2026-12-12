<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\SubmitSignupRequest;
use App\Modules\Organization\Data\SignupData;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\SignupDuplicate;
use App\Modules\Organization\Support\SignupDuplicates;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;

mutates(SignupDuplicates::class, SignupDuplicate::class, SubmitSignupRequest::class);

// What a request may repeat is found once, when it arrives, and kept with it: RH sees it in the inbox. An email of someone
// of the company: they already exist. Their mobile, or their very name in the same center: maybe them. A request that
// still waits with the same email or mobile: the person sent it twice. A request is never overwritten.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    $this->tenant = Tenant::factory()->create();
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    workIn($this->tenant);
});

function arrivingSignup(SignupLink $link, string $name = 'Mariana López Treviño', ?string $email = 'mariana.lopez@example.com', ?string $mobile = '+528112345678'): SignupRequest
{
    return resolve(SubmitSignupRequest::class)->handle($link, new SignupData($name, Gender::Female, $email, $mobile, null));
}

/** @param  array<string, mixed>  $state */
function employeeOf(Tenant $tenant, WorkCenter $center, array $state = []): Employee
{
    return Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => 'Otra Persona', 'email' => null, 'mobile' => null, ...$state]);
}

it('arrives clean when nothing of the company looks like it', function (): void {
    employeeOf($this->tenant, $this->plant, ['email' => 'otra@example.com', 'mobile' => '+528199999999']);

    $request = arrivingSignup($this->link);

    expect($request->fresh()->duplicate_match)->toBeNull()->and($request->fresh()->matched_employee_id)->toBeNull();
});

it('already exists when someone of the company has that email, active or deactivated', function (bool $deactivated): void {
    $employee = employeeOf($this->tenant, $this->plant, ['email' => 'mariana.lopez@example.com', 'deactivated_at' => $deactivated ? now() : null]);

    $request = arrivingSignup($this->link, name: 'Mariana L.', mobile: null)->fresh();

    expect($request->duplicate_match)->toBe(SignupMatch::Exists)->and($request->matched_employee_id)->toBe($employee->id);
})->with(['active' => false, 'deactivated' => true]);

it('may be the same person when someone of the company has that mobile', function (): void {
    $employee = employeeOf($this->tenant, $this->plant, ['mobile' => '+528112345678']);

    $request = arrivingSignup($this->link, name: 'Mariana L.', email: null)->fresh();

    expect($request->duplicate_match)->toBe(SignupMatch::Possible)->and($request->matched_employee_id)->toBe($employee->id);
});

it('takes the email over the mobile when both point to someone', function (): void {
    employeeOf($this->tenant, $this->plant, ['mobile' => '+528112345678']);
    $byEmail = employeeOf($this->tenant, $this->plant, ['email' => 'mariana.lopez@example.com']);

    $request = arrivingSignup($this->link)->fresh();

    expect($request->duplicate_match)->toBe(SignupMatch::Exists)->and($request->matched_employee_id)->toBe($byEmail->id);
});

it('may be the same person when someone in the same center has that very name, whatever its accents, case or spaces', function (): void {
    $employee = employeeOf($this->tenant, $this->plant, ['name' => 'Mariana López Treviño']);

    $request = arrivingSignup($this->link, name: "MARIANA \t lopez  treviño", email: null, mobile: '+528100000001')->fresh();

    expect($request->duplicate_match)->toBe(SignupMatch::Possible)->and($request->matched_employee_id)->toBe($employee->id);
});

it('does not take the same name in another center for the same person', function (): void {
    employeeOf($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), ['name' => 'Mariana López Treviño']);

    expect(arrivingSignup($this->link, email: null, mobile: '+528100000001')->fresh()->duplicate_match)->toBeNull();
});

it('points to the active person first, then the one registered first', function (): void {
    employeeOf($this->tenant, $this->plant, ['mobile' => '+528112345678', 'deactivated_at' => now()]);
    $this->travel(1)->minutes();
    $first = employeeOf($this->tenant, $this->plant, ['mobile' => '+528112345678']);
    $this->travel(1)->minutes();
    employeeOf($this->tenant, $this->plant, ['mobile' => '+528112345678']);

    expect(arrivingSignup($this->link, email: null)->fresh()->matched_employee_id)->toBe($first->id);
});

it('is repeated when a request that still waits has that email or that mobile, and the first one stays as it was', function (?string $email, ?string $mobile): void {
    employeeOf($this->tenant, $this->plant, ['email' => 'mariana.lopez@example.com']);
    $first = SignupRequest::factory()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->link->id, 'name' => 'Mariana', 'email' => 'mariana.lopez@example.com', 'mobile' => '+528112345678']);
    $this->travel(5)->minutes();

    $again = arrivingSignup($this->link, name: 'Mariana López', email: $email, mobile: $mobile)->fresh();

    expect($again->duplicate_match)->toBe(SignupMatch::Repeated)
        ->and($again->matched_employee_id)->toBeNull()
        ->and($again->id)->not->toBe($first->id)
        ->and($first->fresh()->name)->toBe('Mariana')
        ->and($first->fresh()->updated_at->equalTo($first->updated_at))->toBeTrue()
        ->and(SignupRequest::query()->count())->toBe(2);
})->with([
    'same email' => ['mariana.lopez@example.com', '+528100000002'],
    'same mobile' => ['otra.vez@example.com', '+528112345678'],
]);

it('is not repeated by requests RH already decided', function (string $state): void {
    SignupRequest::factory()->{$state}()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->link->id, 'email' => 'mariana.lopez@example.com', 'mobile' => '+528112345678']);

    expect(arrivingSignup($this->link)->fresh()->duplicate_match)->toBeNull();
})->with(['approved', 'rejected']);

it('looks only inside the company of the link', function (): void {
    $other = Tenant::factory()->create();
    $otherCenter = WorkCenter::factory()->for($other)->create(['name' => 'Planta Apodaca']);
    Employee::factory()->create(['tenant_id' => $other->id, 'work_center_id' => $otherCenter->id, 'name' => 'Mariana López Treviño', 'email' => 'mariana.lopez@example.com', 'mobile' => '+528112345678']);
    SignupRequest::factory()->create(['tenant_id' => $other->id, 'email' => 'mariana.lopez@example.com', 'mobile' => '+528112345678']);

    expect(arrivingSignup($this->link)->fresh()->duplicate_match)->toBeNull();
});

it('never looks again once the request arrived', function (): void {
    $request = arrivingSignup($this->link);
    employeeOf($this->tenant, $this->plant, ['email' => 'mariana.lopez@example.com']);

    expect($request->fresh()->duplicate_match)->toBeNull();
});

it('is found with only an email or only a mobile, and with neither field matching what is empty', function (): void {
    employeeOf($this->tenant, $this->plant, ['email' => null, 'mobile' => null, 'name' => 'Nadie Igual']);
    SignupRequest::factory()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->link->id, 'name' => 'Otro', 'email' => null, 'mobile' => '+528100000009']);

    expect(arrivingSignup($this->link, mobile: null)->fresh()->duplicate_match)->toBeNull()
        ->and(arrivingSignup($this->link, name: 'Pedro Ruiz', email: null, mobile: '+528100000003')->fresh()->duplicate_match)->toBeNull();
});
