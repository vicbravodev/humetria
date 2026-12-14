<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Controllers\PendingController;
use App\Modules\Tenancy\Http\Middleware\AnswerPendingCount;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\PendingInbox;
use App\Modules\Tenancy\Support\PendingRows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

mutates(PendingController::class, PendingRows::class, PendingInbox::class, AnswerPendingCount::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 18:00', 'America/Mexico_City'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    // A person whose only permission opens the list of centers: no source of a real module applies to them, only the test's.
    $this->person = memberHolding($this->tenant, ['view-work-centers']);
});

it('lives at /admin/{company}/pending', function (): void {
    expect(route('tenant.pending.index', 'acme', absolute: false))->toBe('/admin/acme/pending');
});

it('sends guests to the login', function (): void {
    $this->get(route('tenant.pending.index', 'acme'))->assertRedirect(route('company.login', 'acme'));
});

it('shows what waits for the person, the soonest due first, with the count of each tool', function (): void {
    tagPendingWork(
        pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28', '2026-12-03', 'Solicitud de 5 días (15 al 19 dic)')]),
        pendingWorkSource('complaints', [pendingRow('complaints', '2026-11-29', '2026-11-30', 'Queja por acoso')]),
    );

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', $this->tenant))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tenancy/pending')
            ->where('tool', null)
            ->where('counts', ['vacations' => 1, 'complaints' => 1])
            ->where('items.total', 2)
            ->where('items.per_page', 25)
            ->where('items.data.0', [
                'tool' => 'complaints',
                'title' => 'Queja por acoso',
                'subject' => 'Mariana López',
                'detail' => 'Planta Apodaca',
                'since' => 'hoy',
                'dueOn' => 'Vence mañana',
                'href' => '/admin/acme/complaints',
                'action' => 'Revisar',
            ])
            ->where('items.data.1.since', 'ayer')
            ->where('items.data.1.dueOn', 'Vence el 3 dic'));
});

it('says how long a row has waited and when it falls due, in the company\'s day', function (string $since, ?string $dueOn, string $waited, ?string $due): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', $since, $dueOn)]));

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('items.data.0.since', $waited)->where('items.data.0.dueOn', $due)->etc());
})->with([
    'today, due today' => ['2026-11-29', '2026-11-29', 'hoy', 'Vence hoy'],
    'two days, past due' => ['2026-11-27', '2026-11-28', 'hace 2 días', 'Venció el 28 nov'],
    'a month, no due day' => ['2026-10-29', null, 'hace 31 días', null],
    'next year' => ['2026-11-29', '2027-01-04', 'hoy', 'Vence el 4 ene 2027'],
]);

it('never says a row waited a negative time when Asistencia dates it in a company east of Mexico City', function (): void {
    // 23:30 in Mexico City is already 00:30 of the 30th in Cancún, the day Asistencia gives the request.
    $this->travelTo(CarbonImmutable::parse('2026-11-29 23:30', 'America/Mexico_City'));
    $company = Tenant::factory()->create(['slug' => 'cancun'])->forceFill(['timezone' => 'America/Cancun']);
    $company->save();
    $hr = memberHolding($company, ['view-attendance', 'manage-attendance']);
    $center = WorkCenter::factory()->create(['tenant_id' => $company->id, 'timezone' => 'America/Cancun']);
    $person = Employee::factory()->create(['tenant_id' => $company->id, 'work_center_id' => $center->id]);
    CorrectionRequest::factory()->create(['tenant_id' => $company->id, 'employee_id' => $person->id, 'created_at' => now()]);

    $this->actingAs($hr)
        ->get(route('tenant.pending.index', ['tenant' => $company, 'tool' => 'attendance']))
        ->assertInertia(fn (Assert $page) => $page->where('items.data.0.since', 'hoy')->etc());
});

it('counts each source once for the page and the menu together', function (): void {
    $source = pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]);
    tagPendingWork($source);

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('pending', ['count' => 1])->where('counts', ['vacations' => 1])->etc());

    expect($source->counted)->toBe(1);
});

it('counts again on the next request', function (): void {
    $source = pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]);
    tagPendingWork($source);

    $this->actingAs($this->person)->get(route('tenant.pending.index', $this->tenant))->assertOk();
    $this->actingAs($this->person)->get(route('tenant.pending.index', $this->tenant))->assertOk();

    expect($source->counted)->toBe(2);
});

it('lists only the tool chosen', function (): void {
    tagPendingWork(
        pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]),
        pendingWorkSource('expenses', [pendingRow('expenses', '2026-11-28')]),
    );

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', [$this->tenant, 'tool' => 'expenses']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tool', 'expenses')
            ->where('items.total', 1)
            ->where('items.data.0.tool', 'expenses')
            ->where('counts', ['vacations' => 1, 'expenses' => 1]));
});

it('keeps the tool in the links to the other pages', function (): void {
    tagPendingWork(pendingWorkSource('expenses', array_map(fn (int $day): App\Data\PendingItem => pendingRow('expenses', sprintf('2026-10-%02d', $day)), range(1, 26))));

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', [$this->tenant, 'tool' => 'expenses']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.last_page', 2)
            ->where('items.next_page_url', fn (string $url): bool => str_contains($url, '/admin/acme/pending?') && str_contains($url, 'tool=expenses') && str_contains($url, 'page=2')));
});

it('shows an empty page after the last one', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', [$this->tenant, 'page' => 9]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('items.data', [])->where('items.total', 1)->etc());
});

it('refuses whoever no source applies to, before validating', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')], applies: false));

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', [$this->tenant, 'tool' => 'nonexistent']))
        ->assertForbidden();
});

it('refuses a tool that does not exist, and a page that is not one', function (array $query): void {
    tagPendingWork(pendingWorkSource('vacations', []));

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', [$this->tenant, ...$query]))
        ->assertInvalid(array_keys($query));
})->with([
    'unknown tool' => [['tool' => 'nonexistent']],
    'a module that is not a tool' => [['tool' => 'nom035']],
    'page zero' => [['page' => 0]],
    'not a number' => [['page' => 'two']],
    'past the last page any inbox can have' => [['page' => 1001]],
    'a page that would overflow' => [['page' => PHP_INT_MAX]],
]);

it('accepts up to page 1000', function (): void {
    tagPendingWork(pendingWorkSource('vacations', []));

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', [$this->tenant, 'page' => 1000]))
        ->assertOk();
});

it('accepts every tool of the inbox', function (string $tool): void {
    tagPendingWork(pendingWorkSource('vacations', []));

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', [$this->tenant, 'tool' => $tool]))
        ->assertOk();
})->with(['vacations', 'expenses', 'attendance', 'onboarding', 'recruitment', 'complaints', 'telework', 'screenings', 'signups']);

it('answers 404 for a company the person is not in', function (): void {
    tagPendingWork(pendingWorkSource('vacations', []));
    Tenant::factory()->create(['slug' => 'other']);

    $this->actingAs($this->person)->get(route('tenant.pending.index', 'other'))->assertNotFound();
});

/** The reload the browser makes after a page for some of its props (`$only`), with the headers Inertia's client sends. */
function reloadOf(string $url, string $component, string $only): Illuminate\Testing\TestResponse
{
    return test()->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => $only,
    ]);
}

it('loads the count of what waits after every page of the panel, so the page itself asks no source', function (): void {
    $vacations = pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28'), pendingRow('vacations', '2026-11-27')]);
    tagPendingWork($vacations, pendingWorkSource('expenses', [pendingRow('expenses', '2026-11-28')]));
    $url = route('tenant.work-centers.index', $this->tenant);

    $this->actingAs($this->person)->get($url)->assertInertia(fn (Assert $page) => $page->missing('pending')->etc());
    expect($vacations->counted)->toBe(0);

    reloadOf($url, 'tenancy/work-centers', 'pending')->assertOk()->assertJsonPath('props.pending', ['count' => 3]);
});

it('tells with the page whether Pendientes applies, so the menu draws it before its count arrives', function (): void {
    $vacations = pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]);
    tagPendingWork($vacations);

    $this->actingAs($this->person)
        ->get(route('tenant.work-centers.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('pending_inbox', true)->missing('pending')->etc());

    expect($vacations->counted)->toBe(0);
});

it('tells with the page that Pendientes does not apply to whoever no source applies to', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')], applies: false));

    $this->actingAs($this->person)
        ->get(route('tenant.work-centers.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('pending_inbox', false)->etc());
});

it('loads no count for whoever no source applies to', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')], applies: false));

    $this->actingAs($this->person);

    reloadOf(route('tenant.work-centers.index', $this->tenant), 'tenancy/work-centers', 'pending')->assertOk()->assertJsonPath('props.pending', null);
});

it('loads the count without opening the page again, so a page that is audited when seen is audited once', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id]);
    $url = route('tenant.campaigns.screenings', [$this->tenant, $campaign->id]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get($url)->assertOk();
    reloadOf($url, 'results/screenings', 'pending')->assertOk()->assertJsonPath('props.pending', ['count' => 1]);

    expect(AuditEntry::query()->where('event', 'results.screenings_viewed')->count())->toBe(1);
});

it('still opens the page for a reload that asks for anything besides the count', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id]);
    $url = route('tenant.campaigns.screenings', [$this->tenant, $campaign->id]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get($url)->assertOk();
    reloadOf($url, 'results/screenings', 'pending,counts')->assertOk()->assertJsonPath('props.pending', ['count' => 1])->assertJsonPath('props.counts.requiring', 0);

    expect(AuditEntry::query()->where('event', 'results.screenings_viewed')->count())->toBe(2);
});

it('opens the page for a request that is not Inertia\'s, even with the headers of the count', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))
        ->get(route('tenant.campaigns.screenings', [$this->tenant, $campaign->id]), ['X-Inertia-Partial-Component' => 'results/screenings', 'X-Inertia-Partial-Data' => 'pending'])
        ->assertOk();

    expect(AuditEntry::query()->where('event', 'results.screenings_viewed')->count())->toBe(1);
});

it('lets a write through to its controller, even with the headers of the count', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));
    $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    // Its FormRequest refuses the empty body: the write reached the page's own route.
    $this->put(route('tenant.campaigns.screenings.update', [$this->tenant, $campaign->id, Str::uuid()->toString()]), [], [
        'X-Inertia' => 'true',
        'X-Inertia-Partial-Component' => 'results/screenings',
        'X-Inertia-Partial-Data' => 'pending',
    ])->assertSessionHasErrors();
});

it('shares nothing of Pendientes outside a company', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));

    $this->actingAs($this->person)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->missing('pending')->missing('pending_inbox')->etc());
});

it('sends the page only what each row says, never an answer or anything else of a person', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));

    $this->actingAs($this->person)
        ->get(route('tenant.pending.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->has('items.data.0', fn (Assert $row) => $row->hasAll(['tool', 'title', 'subject', 'detail', 'since', 'dueOn', 'href', 'action']))
            ->has('counts', 1)
            ->missing('answers')
            ->missing('responses')
            ->etc());
});
