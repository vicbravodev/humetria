<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Organization\Actions\CloseSignupLink;
use App\Modules\Organization\Actions\CreateSignupLink;
use App\Modules\Organization\Actions\PauseSignupLink;
use App\Modules\Organization\Actions\RenewSignupLink;
use App\Modules\Organization\Actions\ResumeSignupLink;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Http\Controllers\SignupLinkCenterOptionsController;
use App\Modules\Organization\Http\Controllers\SignupLinkController;
use App\Modules\Organization\Http\Requests\SignupLinkRequest;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SignupLinkController::class, SignupLinkCenterOptionsController::class, SignupLinkRequest::class, CreateSignupLink::class, PauseSignupLink::class, ResumeSignupLink::class, CloseSignupLink::class, RenewSignupLink::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->store = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Bodega Escobedo']);
    $this->warehouse = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Almacén']);
});

/** A link of the company of the test, open unless the state says otherwise. */
function signupLinkOf(Tenant $tenant, WorkCenter $center, array $state = []): SignupLink
{
    return SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, ...$state]);
}

it('lists the live links of the company with what each one collected, to whoever manages the organization', function (): void {
    $open = signupLinkOf($this->tenant, $this->plant, ['keyword' => 'LOBO', 'expires_at' => now()->addDays(7)]);
    $paused = signupLinkOf($this->tenant, $this->store, ['area_id' => $this->warehouse->id, 'status' => SignupLinkStatus::Paused, 'expires_at' => now()->subDay()]);
    signupLinkOf($this->tenant, $this->plant, ['status' => SignupLinkStatus::Closed, 'closed_at' => now()->subWeek()]);
    SignupLink::factory()->create();
    SignupRequest::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $open->id]);
    SignupRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $open->id]);
    SignupRequest::factory()->rejected()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $paused->id]);

    $this->actingAs($this->hr)->get(route('tenant.employees.signup-links.index', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organization/signup-links')
            ->where('links.total', 2)
            ->where('links.data', [
                [
                    'id' => $paused->id, 'work_center' => 'Bodega Escobedo', 'area' => 'Almacén', 'status' => 'expired', 'status_label' => 'Vencido',
                    'paused' => true, 'expires_on' => '2026-12-11', 'url' => url('alta/'.$paused->token()), 'keyword' => null, 'pending' => 0, 'approved' => 0,
                ],
                [
                    'id' => $open->id, 'work_center' => 'Planta Apodaca', 'area' => null, 'status' => 'open', 'status_label' => 'Activo',
                    'paused' => false, 'expires_on' => '2026-12-19', 'url' => url('alta/'.$open->token()), 'keyword' => 'LOBO', 'pending' => 2, 'approved' => 1,
                ],
            ])
            ->where('pending', ['total' => 2, 'centers' => [['name' => 'Planta Apodaca', 'count' => 2]]])
            ->where('days', 14)
            ->where('invites_by_whatsapp', false));
});

it('counts as waiting only what RH has to review: a request sent twice waits apart, under Repetidas', function (): void {
    $open = signupLinkOf($this->tenant, $this->plant);
    SignupRequest::factory()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $open->id]);
    SignupRequest::factory()->matching(SignupMatch::Possible)->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $open->id]);
    SignupRequest::factory()->matching(SignupMatch::Repeated)->count(2)->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $open->id]);

    $this->actingAs($this->hr)->get(route('tenant.employees.signup-links.index', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('links.data.0.pending', 2)
            ->where('pending', ['total' => 2, 'centers' => [['name' => 'Planta Apodaca', 'count' => 2]]]));
});

it('keeps the links to whoever manages the organization', function (TenantRole $role): void {
    $this->actingAs(memberOf($this->tenant, $role))->get(route('tenant.employees.signup-links.index', $this->tenant))->assertForbidden();
    $this->actingAs(memberOf($this->tenant, $role))->post(route('tenant.employees.signup-links.store', $this->tenant), ['work_center_id' => $this->plant->id])->assertForbidden();

    expect(SignupLink::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([TenantRole::Viewer]);

it('creates an open link for fourteen days for a center in use, with its area and keyword', function (): void {
    Log::spy();

    $this->actingAs($this->hr)
        ->post(route('tenant.employees.signup-links.store', $this->tenant), ['work_center_id' => $this->plant->id, 'area_id' => $this->warehouse->id, 'keyword' => '  Lobo '])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Enlace creado.']);

    workIn($this->tenant);
    $link = SignupLink::query()->sole();

    expect($link->status)->toBe(SignupLinkStatus::Open)
        ->and($link->work_center_id)->toBe($this->plant->id)
        ->and($link->area_id)->toBe($this->warehouse->id)
        ->and($link->keyword)->toBe('LOBO')
        ->and($link->expires_at->equalTo(now()->addDays(14)))->toBeTrue()
        ->and($link->created_by_user_id)->toBe($this->hr->id)
        ->and($link->token())->toMatch('/^[A-Za-z0-9]{32}$/')
        ->and($link->token_hash)->toBe(hash('sha256', $link->token()))
        ->and(AuditEntry::query()->where('event', 'signup_link.created')->sole()->metadata)->toBe(['work_center_id' => $this->plant->id]);
    Log::shouldHaveReceived('info')->with('signup_link.created', ['signup_link_id' => $link->id])->once();
});

it('creates a link with no area and no keyword', function (): void {
    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.store', $this->tenant), ['work_center_id' => $this->plant->id, 'area_id' => '', 'keyword' => ''])->assertSessionHasNoErrors();

    workIn($this->tenant);
    expect(SignupLink::query()->sole())->area_id->toBeNull()->keyword->toBeNull();
});

it('refuses a center that cannot have a new link', function (Closure $center): void {
    $id = $center->call($this);

    $this->actingAs($this->hr)
        ->post(route('tenant.employees.signup-links.store', $this->tenant), ['work_center_id' => $id])
        ->assertSessionHasErrors(['work_center_id' => 'Elige un centro de trabajo en uso que no tenga un enlace activo.']);
})->with([
    'archived' => [fn () => WorkCenter::factory()->for($this->tenant)->archived()->create()->id],
    'of another company' => [fn () => WorkCenter::factory()->create()->id],
    'with an open link' => [fn () => signupLinkOf($this->tenant, $this->plant)->work_center_id],
    'with a paused link' => [fn () => signupLinkOf($this->tenant, $this->plant, ['status' => SignupLinkStatus::Paused])->work_center_id],
    'with an expired link' => [fn () => signupLinkOf($this->tenant, $this->plant, ['expires_at' => now()->subDay()])->work_center_id],
    'not a uuid' => [fn () => 'planta'],
]);

it('gives a center whose link was closed a new one', function (): void {
    signupLinkOf($this->tenant, $this->plant, ['status' => SignupLinkStatus::Closed, 'closed_at' => now()]);

    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.store', $this->tenant), ['work_center_id' => $this->plant->id])->assertSessionHasNoErrors();

    workIn($this->tenant);
    expect(SignupLink::query()->whereNull('closed_at')->count())->toBe(1);
});

it('checks the area and the keyword', function (array $data, string $field): void {
    $this->actingAs($this->hr)
        ->post(route('tenant.employees.signup-links.store', $this->tenant), ['work_center_id' => $this->plant->id, ...$data])
        ->assertSessionHasErrors($field);
})->with([
    'area of another company' => [fn () => ['area_id' => Area::factory()->create()->id], 'area_id'],
    'area not a uuid' => [['area_id' => 'almacen'], 'area_id'],
    'two words' => [['keyword' => 'lobo gris'], 'keyword'],
    'too short' => [['keyword' => 'lo'], 'keyword'],
    'too long' => [['keyword' => str_repeat('a', 21)], 'keyword'],
    'a sign' => [['keyword' => 'lobo!'], 'keyword'],
]);

it('takes a keyword with accents and digits', function (): void {
    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.store', $this->tenant), ['work_center_id' => $this->plant->id, 'keyword' => 'Águila7'])->assertSessionHasNoErrors();

    workIn($this->tenant);
    expect(SignupLink::query()->sole()->keyword)->toBe('ÁGUILA7');
});

it('pauses an open link and opens it again', function (): void {
    $link = signupLinkOf($this->tenant, $this->plant);
    Log::spy();

    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.pause', [$this->tenant, $link]))
        ->assertRedirect()->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Enlace pausado.']);
    expect($link->refresh()->status)->toBe(SignupLinkStatus::Paused);

    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.resume', [$this->tenant, $link]))
        ->assertRedirect()->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Enlace reanudado.']);
    expect($link->refresh()->status)->toBe(SignupLinkStatus::Open);

    Log::shouldHaveReceived('info')->with('signup_link.paused', ['signup_link_id' => $link->id])->once();
    Log::shouldHaveReceived('info')->with('signup_link.resumed', ['signup_link_id' => $link->id])->once();
});

it('pauses only an open link and resumes only a paused one', function (): void {
    $paused = signupLinkOf($this->tenant, $this->plant, ['status' => SignupLinkStatus::Paused]);
    $open = signupLinkOf($this->tenant, $this->store);

    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.pause', [$this->tenant, $paused]))->assertConflict();
    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.resume', [$this->tenant, $open]))->assertConflict();

    expect($paused->refresh()->status)->toBe(SignupLinkStatus::Paused)->and($open->refresh()->status)->toBe(SignupLinkStatus::Open);
});

it('closes a live link for good, and records it', function (array $state): void {
    $link = signupLinkOf($this->tenant, $this->plant, $state);
    Log::spy();

    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.close', [$this->tenant, $link]))
        ->assertRedirect()->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Enlace cerrado. Ya no recibe registros.']);

    $link->refresh();
    expect($link->status)->toBe(SignupLinkStatus::Closed)
        ->and($link->closed_at?->equalTo(now()))->toBeTrue()
        ->and(AuditEntry::query()->where('event', 'signup_link.closed')->sole()->subject_id)->toBe($link->id);
    Log::shouldHaveReceived('info')->with('signup_link.closed', ['signup_link_id' => $link->id])->once();
})->with([
    'open' => [[]],
    'paused' => [['status' => SignupLinkStatus::Paused]],
    'expired' => [['expires_at' => now()->subDay()]],
]);

it('renews a live link for fourteen days from today, with the same address', function (): void {
    $link = signupLinkOf($this->tenant, $this->plant, ['status' => SignupLinkStatus::Paused, 'expires_at' => now()->subDays(3)]);
    $token = $link->token();
    Log::spy();

    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.renew', [$this->tenant, $link]))
        ->assertRedirect()->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Enlace renovado hasta el 26 de diciembre.']);

    $link->refresh();
    expect($link->expires_at->equalTo(now()->addDays(14)))->toBeTrue()
        ->and($link->status)->toBe(SignupLinkStatus::Paused)
        ->and($link->token())->toBe($token);
    Log::shouldHaveReceived('info')->with('signup_link.renewed', ['signup_link_id' => $link->id])->once();
});

it('leaves a closed link closed', function (string $action): void {
    $link = signupLinkOf($this->tenant, $this->plant, ['status' => SignupLinkStatus::Closed, 'closed_at' => now()->subDay()]);

    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.'.$action, [$this->tenant, $link]))->assertConflict();

    expect($link->refresh()->status)->toBe(SignupLinkStatus::Closed)->and($link->closed_at?->equalTo(now()->subDay()))->toBeTrue();
})->with(['pause', 'resume', 'close', 'renew']);

it('does not find another company\'s link', function (string $action): void {
    $link = SignupLink::factory()->create();

    $this->actingAs($this->hr)->post(route('tenant.employees.signup-links.'.$action, [$this->tenant, $link]))->assertNotFound();

    expect($link->refresh()->status)->toBe(SignupLinkStatus::Open);
})->with(['pause', 'resume', 'close', 'renew']);

it('offers the centers in use without a live link, by what was typed', function (): void {
    signupLinkOf($this->tenant, $this->plant);
    WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Guadalupe']);
    WorkCenter::factory()->for($this->tenant)->archived()->create(['name' => 'Planta vieja']);
    $closed = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Santa Catarina']);
    signupLinkOf($this->tenant, $closed, ['status' => SignupLinkStatus::Closed, 'closed_at' => now()]);
    WorkCenter::factory()->create(['name' => 'Planta de otra empresa']);

    $this->actingAs($this->hr)->getJson(route('tenant.employees.signup-links.centers', [$this->tenant, 'q' => 'planta']))
        ->assertOk()
        ->assertExactJson([
            ['value' => WorkCenter::query()->withoutGlobalScopes()->where('name', 'Planta Guadalupe')->value('id'), 'label' => 'Planta Guadalupe'],
            ['value' => $closed->id, 'label' => 'Planta Santa Catarina'],
        ]);

    $this->actingAs($this->hr)->getJson(route('tenant.employees.signup-links.centers', $this->tenant))->assertJsonCount(3);
});

it('offers up to twenty centers even when many have a link', function (): void {
    WorkCenter::factory()->for($this->tenant)->count(25)->sequence(fn ($sequence) => ['name' => sprintf('Centro %02d', $sequence->index)])->create()
        ->take(10)->each(fn (WorkCenter $center) => signupLinkOf($this->tenant, $center));

    $this->actingAs($this->hr)->getJson(route('tenant.employees.signup-links.centers', [$this->tenant, 'q' => 'centro']))
        ->assertJsonCount(15)
        ->assertJsonPath('0.label', 'Centro 10');

    WorkCenter::factory()->for($this->tenant)->count(10)->sequence(fn ($sequence) => ['name' => sprintf('Centro %02d', $sequence->index + 25)])->create();

    $this->actingAs($this->hr)->getJson(route('tenant.employees.signup-links.centers', [$this->tenant, 'q' => 'centro']))->assertJsonCount(20);
});
