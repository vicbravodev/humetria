<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\ReissueAccess;
use App\Modules\WorkerAccess\Actions\SendProofCode;
use App\Modules\WorkerAccess\Data\InvitationOutcome;
use App\Modules\WorkerAccess\Jobs\SendRequestedLink;
use App\Modules\WorkerAccess\Notifications\AccessLinkRequested;
use App\Modules\WorkerAccess\Support\PortalPeople;
use App\Modules\WorkerAccess\Support\ProofSteps;
use App\Modules\WorkerAccess\Support\WorkerSessionStore;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

mutates(PortalPeople::class);

/*
 * A person just hired comes without gender (their CURP brings it in «Mi ingreso»), maybe without an area or a center. The
 * Roster leaves them out, since a tool cannot place them; their portal must not: it is where they complete themselves.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-16 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    $this->rh = ownerOf($this->tenant);
    workIn($this->tenant);
    Context::add('user_id', $this->rh->id);
    $this->hire = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Gerardo Treviño', 'email' => 'gerardo@acme.mx', 'gender' => null, 'area_id' => null, 'work_center_id' => null]);
    Notification::fake();
});

it('invites a hire without gender, area nor center, whose link opens a session that reaches their start', function (): void {
    $path = accessLinkPath($this->hire->id, $this->rh->id);

    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->component('worker-access/link')->where('opens', true)->etc());
    $this->post($path)->assertRedirect(route('worker.key.show', 'acme'));

    expect(resolve(WorkerSessionStore::class)->current()?->personName)->toBe('Gerardo Treviño');
    // The start is Marcar, the Inicio, where the company keeps the registro de jornada.
    $this->followingRedirects()->get(route('worker.home', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('attendance/punch')->etc());
});

it('lets a hire prove it is them with a code to their email, and RH reissue their access', function (): void {
    expect(resolve(ProofSteps::class)->mode($this->hire->id))->toBe('code')
        ->and(resolve(SendProofCode::class)->handle($this->hire->id, 'session-1'))->toBe('sent')
        ->and(resolve(ReissueAccess::class)->handle($this->hire->id, $this->rh->id)->status)->toBe(InvitationOutcome::SENT);
});

it('sends a hire the link they asked for', function (): void {
    app()->call([new SendRequestedLink($this->tenant->id, $this->hire->id), 'handle']);

    Notification::assertSentOnDemandTimes(AccessLinkRequested::class, 1);
});

it('still gives no portal to someone on a union\'s roster without a name', function (): void {
    $nameless = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => null, 'email' => 'nadie@acme.mx', 'employee_number' => 'S-001', 'gender' => null]);

    expect(resolve(App\Modules\WorkerAccess\Contracts\WorkerInvitations::class)->send($nameless->id, $this->rh->id)->status)->toBe(InvitationOutcome::UNAVAILABLE);
});

it('never fails a page of the portal for a hire without gender, area nor center: each one hides or degrades', function (): void {
    Exceptions::fake();
    enteredAs($this->hire->id);
    resolve(WorkerSessionStore::class)->prove();

    $paths = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RegisteredRoute $route): bool => in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'me/{tenant}')
            && array_diff($route->parameterNames(), ['tenant', 'start']) === [])
        ->map(fn (RegisteredRoute $route): string => (string) $route->getName());

    expect($paths)->not->toBeEmpty();

    foreach ($paths as $name) {
        expect($this->get(route($name, 'acme'))->status())->toBeLessThan(500, $name);
    }

    Exceptions::assertNothingReported();
});
