<?php

declare(strict_types=1);

use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Http\Controllers\SignupRequestController;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SignupRequestController::class);

// RH's inbox of the requests that came by a link: those to review, those sent twice, approved and rejected, newest first,
// searched by name, email or mobile, and filtered by the link they came from. Each row says what it may repeat and whether
// it can go in a batch (its link names an area and it has a job title, so the invitation reaches them).

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    $this->tenant = Tenant::factory()->create(['slug' => 'aceros']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->store = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Bodega Escobedo']);
    $this->warehouse = Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Almacén']);
    $this->plantLink = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'area_id' => $this->warehouse->id]);
    $this->storeLink = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->store->id]);
});

/** @param  array<string, mixed>  $state */
function signupRequestOf(SignupLink $link, array $state = []): SignupRequest
{
    return SignupRequest::factory()->create(['tenant_id' => $link->tenant_id, 'signup_link_id' => $link->id, ...$state]);
}

function signupInbox(array $query = []): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->hr)->get(route('tenant.employees.signup-requests.index', [test()->tenant, ...$query]));
}

it('lists the requests to review, newest first, with what RH needs to decide and how many there are in each tab', function (): void {
    resolve(CompanyLimits::class)->sync($this->tenant->id, ['seats' => 50]);
    $older = signupRequestOf($this->plantLink, ['name' => 'Juan Pérez', 'email' => null, 'mobile' => '+528145678901', 'gender' => Gender::Male, 'job_title' => 'Soldador', 'created_at' => now()->subDay()]);
    $newer = signupRequestOf($this->storeLink, ['name' => 'Mariana López', 'email' => 'mariana@example.com', 'mobile' => null, 'job_title' => null, 'created_at' => now()->subHour()]);
    signupRequestOf($this->plantLink, ['duplicate_match' => SignupMatch::Repeated]);
    SignupRequest::factory()->approved()->count(2)->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->plantLink->id]);
    SignupRequest::factory()->rejected()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->plantLink->id]);
    SignupRequest::factory()->create();

    signupInbox()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('organization/signup-requests')
        ->where('requests.total', 2)
        ->where('requests.per_page', 25)
        ->where('requests.data', [
            [
                'id' => $newer->id, 'name' => 'Mariana López', 'email' => 'mariana@example.com', 'mobile' => null, 'gender' => 'female', 'gender_label' => 'Mujer',
                'job_title' => null, 'work_center' => 'Bodega Escobedo', 'area' => null, 'link_id' => $this->storeLink->id, 'sent_at' => '2026-12-12T09:00:00+00:00',
                'status' => 'pending', 'decided_at' => null, 'notice' => null, 'batchable' => false,
            ],
            [
                'id' => $older->id, 'name' => 'Juan Pérez', 'email' => null, 'mobile' => '+528145678901', 'gender' => 'male', 'gender_label' => 'Hombre',
                'job_title' => 'Soldador', 'work_center' => 'Planta Apodaca', 'area' => 'Almacén', 'link_id' => $this->plantLink->id, 'sent_at' => '2026-12-11T10:00:00+00:00',
                'status' => 'pending', 'decided_at' => null, 'notice' => null, 'batchable' => true,
            ],
        ])
        ->where('counts', ['pending' => 2, 'repeated' => 1, 'approved' => 2, 'rejected' => 1])
        ->where('filters', ['tab' => 'pending', 'q' => '', 'link' => null])
        ->where('plan_limit', ['used' => 0, 'amount' => 50, 'remaining' => 50, 'over' => false])
        ->where('genders', [['value' => 'female', 'label' => 'Mujer'], ['value' => 'male', 'label' => 'Hombre'], ['value' => 'other', 'label' => 'Otro']]));
});

it('says nothing of the plan when the company has none', function (): void {
    signupInbox()->assertOk()->assertInertia(fn (Assert $page) => $page->where('plan_limit', null)->where('requests.total', 0));
});

it('shows each tab, the decided ones by when RH decided them, and an unknown tab as the one to review', function (string $tab, int $total): void {
    signupRequestOf($this->plantLink);
    signupRequestOf($this->plantLink, ['duplicate_match' => SignupMatch::Repeated]);
    SignupRequest::factory()->approved()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->plantLink->id]);
    $last = SignupRequest::factory()->rejected()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->plantLink->id, 'created_at' => now()->subDays(3), 'decided_at' => now()->subMinute()]);
    SignupRequest::factory()->rejected()->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->plantLink->id, 'created_at' => now()->subDay(), 'decided_at' => now()->subHour()]);

    signupInbox(['tab' => $tab])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('requests.total', $total)
        ->where('filters.tab', $tab === 'nope' ? 'pending' : $tab)
        ->when($tab === 'rejected', fn (Assert $page) => $page->where('requests.data.0.id', $last->id)->where('requests.data.0.status', 'rejected')->where('requests.data.0.decided_at', now()->subMinute()->toIso8601String())));
})->with([
    'to review' => ['pending', 1],
    'sent twice' => ['repeated', 1],
    'approved' => ['approved', 1],
    'rejected' => ['rejected', 2],
    'unknown' => ['nope', 1],
]);

it('searches by name without accents, by email and by mobile as people type it, and keeps the counts of the whole tab', function (string $search): void {
    signupRequestOf($this->plantLink, ['name' => 'José Luis Garza', 'email' => 'jose.garza@example.com', 'mobile' => '+528145678901']);
    signupRequestOf($this->plantLink, ['name' => 'Ana Ruiz', 'email' => 'ana@example.com', 'mobile' => '+528100000000']);

    signupInbox(['q' => $search])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('requests.total', 1)
        ->where('requests.data.0.name', 'José Luis Garza')
        ->where('filters.q', $search)
        ->where('counts.pending', 2));
})->with(['jose', 'JOSÉ luis', 'jose.garza@', '81 4567 8901']);

it('shows the requests of one link, saying which, and counts only that link', function (): void {
    signupRequestOf($this->plantLink);
    signupRequestOf($this->storeLink);
    signupRequestOf($this->storeLink, ['duplicate_match' => SignupMatch::Repeated]);

    signupInbox(['link' => $this->storeLink->id])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('requests.total', 1)
        ->where('requests.data.0.link_id', $this->storeLink->id)
        ->where('filters.link', ['value' => $this->storeLink->id, 'label' => 'Bodega Escobedo'])
        ->where('counts', ['pending' => 1, 'repeated' => 1, 'approved' => 0, 'rejected' => 0]));
});

it('ignores a link filter that is no link of the company', function (string $link): void {
    signupRequestOf($this->plantLink);

    signupInbox(['link' => $link])->assertOk()->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('filters.link', null));
})->with([
    'not an id' => ['abc'],
    'another company' => [fn () => SignupLink::factory()->create()->id],
]);

it('says what a request may repeat, with whom', function (SignupMatch $match, array $person, array $state, array $notice): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Juan Pérez Salazar', ...$person]);
    signupRequestOf($this->plantLink, ['email' => 'juan@example.com', 'mobile' => '+528145678901', 'duplicate_match' => $match, 'matched_employee_id' => $employee->id, ...$state]);

    signupInbox(['tab' => $match === SignupMatch::Repeated ? 'repeated' : 'pending'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.notice', $notice)
        ->where('requests.data.0.batchable', false));
})->with([
    'same email' => [SignupMatch::Exists, ['email' => 'juan@example.com'], [], ['kind' => 'exists', 'field' => 'email', 'name' => 'Juan Pérez Salazar', 'deactivated' => false]],
    'same email, deactivated' => [SignupMatch::Exists, ['email' => 'juan@example.com', 'deactivated_at' => now()], [], ['kind' => 'exists', 'field' => 'email', 'name' => 'Juan Pérez Salazar', 'deactivated' => true]],
    'same mobile' => [SignupMatch::Possible, ['mobile' => '+528145678901'], [], ['kind' => 'possible', 'field' => 'mobile', 'name' => 'Juan Pérez Salazar', 'deactivated' => false]],
    'same name' => [SignupMatch::Possible, ['mobile' => null], [], ['kind' => 'possible', 'field' => 'name', 'name' => 'Juan Pérez Salazar', 'deactivated' => false]],
    'sent twice' => [SignupMatch::Repeated, [], ['matched_employee_id' => null], ['kind' => 'repeated', 'field' => null, 'name' => null, 'deactivated' => false]],
]);

it('says a request may repeat someone even when that person was later deleted', function (): void {
    signupRequestOf($this->plantLink, ['duplicate_match' => SignupMatch::Possible, 'matched_employee_id' => null]);

    signupInbox()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.notice', ['kind' => 'possible', 'field' => null, 'name' => null, 'deactivated' => false]));
});

it('reads a page of requests in a fixed number of queries', function (): void {
    $other = WorkCenter::factory()->for($this->tenant)->create();
    $link = SignupLink::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $other->id, 'area_id' => $this->warehouse->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    foreach ([$this->plantLink, $this->storeLink, $link] as $each) {
        signupRequestOf($each, ['duplicate_match' => SignupMatch::Possible, 'matched_employee_id' => $employee->id]);
        signupRequestOf($each);
    }

    $this->actingAs($this->hr);
    $url = route('tenant.employees.signup-requests.index', $this->tenant);
    $this->get($url)->assertOk();
    $queries = 0;
    Illuminate\Support\Facades\DB::listen(function () use (&$queries): void {
        $queries++;
    });
    $this->get($url)->assertOk();
    $few = $queries;

    foreach (range(1, 4) as $more) {
        signupRequestOf($this->storeLink, ['duplicate_match' => SignupMatch::Possible, 'matched_employee_id' => Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id])->id]);
    }

    $queries = 0;
    $this->get($url)->assertOk();

    expect($queries)->toBe($few);
});

it('paginates 25 at a time and keeps the search and the tab in the links of its pages', function (): void {
    SignupRequest::factory()->count(26)->create(['tenant_id' => $this->tenant->id, 'signup_link_id' => $this->plantLink->id, 'name' => 'Persona Ruiz']);

    signupInbox(['q' => 'ruiz', 'tab' => 'pending'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('requests.total', 26)
        ->has('requests.data', 25)
        ->where('requests.next_page_url', fn (string $url): bool => str_contains($url, 'q=ruiz') && str_contains($url, 'tab=pending')));
});

it('keeps the inbox to whoever manages the organization', function (TenantRole $role): void {
    signupRequestOf($this->plantLink);

    $this->actingAs(memberOf($this->tenant, $role))->get(route('tenant.employees.signup-requests.index', $this->tenant))->assertForbidden();
})->with([TenantRole::Viewer]);
