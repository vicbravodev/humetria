<?php

declare(strict_types=1);

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\SignupRequestsPendingWork;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\PendingInbox;
use Carbon\CarbonImmutable;

mutates(SignupRequestsPendingWork::class);

// Pendientes shows RH each request that came by a link and waits for review, the oldest first, in the tab «Solicitudes de
// alta». Every company has Empleados, so it needs no module; a request sent twice waits apart (Repetidas) and is not counted.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    $this->tenant = Tenant::factory()->create(['slug' => 'aceros']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
});

/** @param  array<string, mixed>  $state */
function pendingSignup(SignupLink $link, array $state = []): SignupRequest
{
    return SignupRequest::factory()->create(['tenant_id' => $link->tenant_id, 'signup_link_id' => $link->id, ...$state]);
}

it('belongs to Empleados and applies only to whoever manages the organization', function (): void {
    workIn($this->tenant);
    $source = resolve(SignupRequestsPendingWork::class);

    expect($source->module())->toBe(PendingWork::ORGANIZATION)
        ->and($source->appliesTo($this->hr))->toBeTrue()
        ->and($source->appliesTo(memberOf($this->tenant, TenantRole::Viewer)))->toBeFalse();
});

it('lists each request to review with the person, the work center and the day it came, the oldest first', function (): void {
    pendingSignup($this->link, ['name' => 'Rosa Aguilar', 'created_at' => '2026-12-11 03:00:00']);
    pendingSignup($this->link, ['name' => 'Luis Pérez', 'created_at' => '2026-12-10 16:00:00']);
    workIn($this->tenant);

    $items = resolve(SignupRequestsPendingWork::class)->items($this->hr, 10);

    // 03:00 UTC of the 11th is still the 10th in Monterrey.
    expect($items)->toEqual([
        new PendingItem('signups', 'Solicitud de alta', 'Luis Pérez', 'Planta Apodaca', '2026-12-10', null, '/admin/aceros/employees/signup-requests', 'Revisar'),
        new PendingItem('signups', 'Solicitud de alta', 'Rosa Aguilar', 'Planta Apodaca', '2026-12-10', null, '/admin/aceros/employees/signup-requests', 'Revisar'),
    ]);
});

it('counts only what waits for review, as the page does', function (): void {
    pendingSignup($this->link);
    pendingSignup($this->link, ['created_at' => '2026-12-01 10:00:00']);
    pendingSignup($this->link, ['duplicate_match' => SignupMatch::Repeated]);
    SignupRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->link->id]);
    SignupRequest::factory()->rejected()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->link->id]);
    workIn($this->tenant);
    $source = resolve(SignupRequestsPendingWork::class);

    expect($source->count($this->hr))->toBe(2)
        ->and($source->items($this->hr, 10))->toHaveCount(2)
        ->and($source->items($this->hr, 1))->toHaveCount(1);
});

it('never shows the requests of another company', function (): void {
    $other = Tenant::factory()->create();
    pendingSignup(SignupLink::factory()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id]));
    workIn($this->tenant);
    $source = resolve(SignupRequestsPendingWork::class);

    expect($source->count($this->hr))->toBe(0)
        ->and($source->items($this->hr, 10))->toBe([]);
});

it('lists its rows in three queries (the requests, the work centers and the company), whatever their number', function (): void {
    pendingSignup($this->link);
    pendingSignup($this->link);
    pendingSignup($this->link);
    workIn($this->tenant);
    $source = resolve(SignupRequestsPendingWork::class);

    $this->expectsDatabaseQueryCount(3);

    expect($source->items($this->hr, 10))->toHaveCount(3);
});

it('reaches the inbox of Pendientes whatever modules the company has, in a tab of its own', function (): void {
    pendingSignup($this->link);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['pulse'], CarbonImmutable::now(config()->string('app.display_timezone')));
    // Reloaded: the company in memory still says it has no module rows, which would give it every module.
    workIn($this->tenant->refresh());

    expect(resolve(PendingInbox::class)->counts($this->hr))->toBe(['signups' => 1]);
});
