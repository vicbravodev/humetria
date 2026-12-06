<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\SyncOvertimeDays;
use App\Modules\Attendance\Contracts\OvertimeAuthorization;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Http\Controllers\OvertimeController;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Support\OvertimePages;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Http\Middleware\AnswerPendingCount;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantModule;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\OvertimeDayFactory;
use Database\Factories\Attendance\OvertimeDecisionFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * «Horas extra» (criterio 2.10): the days with overtime of whoever's base center asks to authorize it, in two tabs (Pendientes
 * from the oldest, Decididas from the newest), a page at a time and searched by name on the server. Owner and hr decide;
 * the viewer reads the state, never the reason.
 */
mutates(OvertimePages::class, OvertimeController::class, OvertimeRules::class, ResolveTenant::class, AnswerPendingCount::class);

/** The queries of the page, the same with one day or a full page of them. */
const OVERTIME_PAGE_QUERIES = 22;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->policy = AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca', 'timezone' => 'America/Mexico_City']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** A day with `$minutes` of overtime of `$person` on `$date`, as SyncOvertimeDays leaves it. */
function otPageDay(Employee $person, string $date = '2026-11-02', int $minutes = 60, OvertimeStatus $status = OvertimeStatus::Pending): OvertimeDay
{
    return OvertimeDayFactory::new()->createOne(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'date' => $date, 'minutes' => $minutes, 'status' => $status]);
}

/** @param  array<string, string>  $query */
function otPageUrl(array $query = []): string
{
    return route('tenant.attendance.overtime.index', ['tenant' => 'acme', ...$query]);
}

it('splits the days in Pendientes and Decididas with their counts, the pending ones from the oldest', function (): void {
    otPageDay($this->ana, '2026-11-04');
    otPageDay($this->ana, '2026-11-02');
    otPageDay($this->ana, '2026-11-03', status: OvertimeStatus::Authorized);
    $this->actingAs($this->hr);

    $this->get(otPageUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('attendance/overtime')
        ->where('tab', 'pending')
        ->where('search', '')
        ->where('counts', ['pending' => 2, 'decided' => 1])
        ->where('required', true)
        ->where('canDecide', true)
        ->where('days.total', 2)
        ->where('days.data.0.date', '2026-11-02')
        ->where('days.data.1.date', '2026-11-04'));
});

it('sends what each row says: who, their center, the day, the minutes and the state', function (): void {
    otPageDay($this->ana, '2026-11-02', 75);
    $this->actingAs($this->hr);

    $this->get(otPageUrl())->assertInertia(fn (Assert $page) => $page->where('days.data.0', [
        'employeeId' => $this->ana->id,
        'name' => 'Ana López',
        'center' => 'Planta Apodaca',
        'date' => '2026-11-02',
        'minutes' => 75,
        'status' => 'pending',
        'reason' => null,
        'decidedBy' => null,
        'overInternalCap' => null,
    ]));
});

it('shows the decided days from the newest, with the reason and who decided the last time', function (): void {
    $boss = memberOf($this->tenant, TenantRole::Owner);
    otPageDay($this->ana, '2026-11-02', status: OvertimeStatus::Authorized);
    otPageDay($this->ana, '2026-11-03', status: OvertimeStatus::NotAuthorized);
    otPageDay($this->ana, '2026-11-04');
    OvertimeDecisionFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2026-11-02', 'decided_by' => $this->hr->id, 'reason' => 'Primero lo pidió el supervisor.']);
    OvertimeDecisionFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2026-11-02', 'decided_by' => $boss->id, 'reason' => 'Cierre de inventario.']);
    OvertimeDecisionFactory::new()->notAuthorized()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2026-11-03', 'decided_by' => $this->hr->id, 'reason' => 'No había pedido de trabajo.']);
    $this->actingAs($this->hr);

    $this->get(otPageUrl(['tab' => 'decided']))->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'decided')
        ->where('days.total', 2)
        ->where('days.data.0.date', '2026-11-03')
        ->where('days.data.0.status', 'not_authorized')
        ->where('days.data.0.reason', 'No había pedido de trabajo.')
        ->where('days.data.0.decidedBy', 'Miembro hr')
        ->where('days.data.1.date', '2026-11-02')
        ->where('days.data.1.reason', 'Cierre de inventario.')
        ->where('days.data.1.decidedBy', 'Miembro owner'));
});

it('takes any other tab for Pendientes', function (): void {
    otPageDay($this->ana);
    $this->actingAs($this->hr);

    $this->get(otPageUrl(['tab' => 'all']))->assertInertia(fn (Assert $page) => $page->where('tab', 'pending')->where('days.total', 1));
});

it('searches by name and pages on the server, keeping the tab and the search in the links', function (): void {
    foreach (range(1, 26) as $day) {
        otPageDay(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => "Persona {$day}"]));
    }
    otPageDay($this->ana);
    $this->actingAs($this->hr);

    $this->get(otPageUrl())->assertInertia(fn (Assert $page) => $page->where('days.total', 27)->has('days.data', 25)->where('days.last_page', 2));
    $this->get(otPageUrl(['search' => 'lópez']))->assertInertia(fn (Assert $page) => $page
        ->where('search', 'lópez')
        ->where('days.total', 1)
        ->where('days.data.0.name', 'Ana López')
        ->where('counts', ['pending' => 27, 'decided' => 0]));
    $this->get(otPageUrl(['search' => 'Persona']))->assertInertia(fn (Assert $page) => $page
        ->where('days.next_page_url', fn (string $url): bool => str_contains($url, 'tab=pending') && str_contains($url, 'search=Persona')));
});

it('lets a viewer read the state, never the reason, and offers no action; the committee stays out', function (): void {
    otPageDay($this->ana, status: OvertimeStatus::NotAuthorized);
    OvertimeDecisionFactory::new()->notAuthorized()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'decided_by' => $this->hr->id, 'reason' => 'Motivo que solo lee RH.']);
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    $response = $this->get(otPageUrl(['tab' => 'decided']));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canDecide', false)
        ->where('days.data.0.status', 'not_authorized')
        ->where('days.data.0.reason', null));
    expect($response->getContent())->not->toContain('Motivo que solo lee RH.');

    $this->actingAs(memberOf($this->tenant, TenantRole::Committee));
    $this->get(otPageUrl())->assertForbidden();
});

it('leaves out the days of whoever\'s base center does not ask for it', function (): void {
    $this->policy->update(['overtime_requires_authorization' => false, 'centers_may_override' => true]);
    $store = WorkCenter::factory()->for($this->tenant)->create();
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $store->id, 'mode' => CenterMode::Company, 'overtime_requires_authorization' => true]);
    $luis = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $store->id]);
    otPageDay($this->ana);
    otPageDay($luis);
    $this->actingAs($this->hr);

    $this->get(otPageUrl())->assertInertia(fn (Assert $page) => $page
        ->where('required', true)
        ->where('counts', ['pending' => 1, 'decided' => 0])
        ->where('days.data.0.employeeId', $luis->id));
});

it('hides the days of a center when the owner stops letting centers change the rule, and keeps the rows (RF5)', function (): void {
    $this->policy->update(['overtime_requires_authorization' => false, 'centers_may_override' => true]);
    AttendanceCenterMode::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'mode' => CenterMode::Company, 'overtime_requires_authorization' => true]);
    otPageDay($this->ana);
    $this->actingAs($this->hr);

    $this->get(otPageUrl())->assertInertia(fn (Assert $page) => $page->where('days.total', 1));

    $this->policy->update(['centers_may_override' => false]);

    $this->get(otPageUrl())->assertInertia(fn (Assert $page) => $page
        ->where('required', false)
        ->where('counts', ['pending' => 0, 'decided' => 0])
        ->where('days.total', 0));
    expect(OvertimeDay::query()->count())->toBe(1);
});

it('says nobody asks for it, with nothing to list, when neither the company nor a center does', function (): void {
    $this->policy->update(['overtime_requires_authorization' => false]);
    otPageDay($this->ana);
    $this->actingAs($this->hr);

    $this->get(otPageUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('required', false)
        ->where('days.total', 0));
});

it('lists the pending day of a person who left, and RH decides it (RF4)', function (): void {
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    foreach ([[MarkType::Start, '09:00'], [MarkType::End, '18:00']] as [$type, $time]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id,
            'type' => $type, 'marked_at' => CarbonImmutable::parse("2026-11-02 {$time}", 'America/Mexico_City')->utc(),
        ]);
    }
    resolve(SyncOvertimeDays::class)->handle([$this->ana->id], CarbonImmutable::parse('2026-11-02'));
    $this->ana->update(['deactivated_at' => now(), 'terminated_on' => '2026-11-06']);
    $this->actingAs($this->hr);

    $this->get(otPageUrl(['search' => 'Ana']))->assertInertia(fn (Assert $page) => $page
        ->where('days.total', 1)
        ->where('days.data.0', fn (mixed $row): bool => $row['employeeId'] === $this->ana->id && $row['minutes'] === 60));

    $this->post(route('tenant.attendance.overtime.decide', 'acme'), [
        'days' => [['employee_id' => $this->ana->id, 'date' => '2026-11-02', 'minutes' => 60]],
        'decision' => 'authorized',
        'reason' => 'Lo pidió el supervisor.',
    ])->assertSessionHasNoErrors();

    $this->get(otPageUrl(['tab' => 'decided']))->assertInertia(fn (Assert $page) => $page
        ->where('counts', ['pending' => 0, 'decided' => 1])
        ->where('days.data.0.status', 'authorized'));
});

it('searches only among the people of the queue, whoever left included, narrowed with one bound array', function (): void {
    otPageDay($this->ana);
    otPageDay($this->ana, '2026-11-03');
    $this->ana->update(['deactivated_at' => now(), 'terminated_on' => '2026-11-06']);
    // Namesakes with no day in the queue: the roster is not asked for them, nor are they bound one parameter each.
    EmployeeFactory::new()->count(3)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana Ruiz']);
    $this->actingAs($this->hr);
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
    });

    $this->get(otPageUrl(['search' => 'Ana']))->assertInertia(fn (Assert $page) => $page
        ->where('days.total', 2)
        ->where('days.data.0.employeeId', $this->ana->id));

    $search = array_values(array_filter($queries, fn (array $query): bool => str_contains($query['sql'], 'from "employees"') && in_array('%Ana%', $query['bindings'], true)));
    expect($search)->toHaveCount(1)
        ->and($search[0]['bindings'])->toContain('{'.$this->ana->id.'}');
    // With no internal cap and the pending tab, the only narrowing of the days by person is the search's.
    foreach ($queries as $query) {
        expect($query['sql'])->not->toContain('"employee_id" in (');
    }
});

it('says a week whose overtime went past the internal cap of the base center, strictly past it', function (): void {
    $this->policy->update(['internal_overtime_cap_hours' => 6]);
    $luis = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Luis Ramírez']);
    // Ana: 6:00 in the week of 2 November (four days of 90 minutes) is not past 6.
    foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05'] as $date) {
        otPageDay($this->ana, $date, 90);
    }
    // Luis: 6:01 in the same week, one of its days already decided, still counts; his next week stays under.
    otPageDay($luis, '2026-11-02', 300, OvertimeStatus::Authorized);
    otPageDay($luis, '2026-11-06', 61);
    otPageDay($luis, '2026-11-09', 30);
    $this->actingAs($this->hr);

    $this->get(otPageUrl(['search' => 'Ana']))->assertInertia(fn (Assert $page) => $page
        ->where('days.data', fn (mixed $rows): bool => collect($rows)->pluck('overInternalCap')->all() === [null, null, null, null]));
    $this->get(otPageUrl(['search' => 'Luis']))->assertInertia(fn (Assert $page) => $page
        ->where('days.data.0.date', '2026-11-06')
        ->where('days.data.0.overInternalCap', 6)
        ->where('days.data.1.date', '2026-11-09')
        ->where('days.data.1.overInternalCap', null));
});

it('never shows the days of another company', function (): void {
    $other = Tenant::factory()->create();
    $stranger = EmployeeFactory::new()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id]);
    OvertimeDayFactory::new()->createOne(['tenant_id' => $other->id, 'employee_id' => $stranger->id]);
    $this->actingAs($this->hr);

    $this->get(otPageUrl())->assertInertia(fn (Assert $page) => $page->where('counts', ['pending' => 0, 'decided' => 0])->where('days.total', 0));
});

it('takes the same queries with one day or a full page of them, in each tab', function (int $people, string $tab): void {
    $this->policy->update(['internal_overtime_cap_hours' => 6]);
    $status = $tab === 'pending' ? OvertimeStatus::Pending : OvertimeStatus::Authorized;
    foreach (EmployeeFactory::new()->count($people)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]) as $person) {
        otPageDay($person, status: $status);
        OvertimeDecisionFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'decided_by' => $this->hr->id]);
    }
    $this->actingAs($this->hr);

    $this->expectsDatabaseQueryCount(OVERTIME_PAGE_QUERIES + ($tab === 'decided' ? 2 : 0));
    $this->get(otPageUrl(['tab' => $tab]))->assertOk();
})->with(['one' => [1], 'a full page' => [30]])->with(['pending', 'decided']);

/** The reload the browser makes after a page for the menu's deferred props (`$only`), with the headers Inertia's client sends. */
function otMenuReload(string $url, string $component, string $only): Illuminate\Testing\TestResponse
{
    return test()->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => $only,
    ]);
}

describe('the menu\'s entry', function (): void {
    it('is the contract of whether anyone asks to authorize overtime', function (): void {
        expect(resolve(OvertimeAuthorization::class))->toBeInstanceOf(OvertimeRules::class)
            ->and(resolve(OvertimeAuthorization::class)->required())->toBeTrue();

        $this->policy->update(['overtime_requires_authorization' => false]);

        expect(resolve(OvertimeAuthorization::class)->required())->toBeFalse();
    });

    it('loads after every page with the count of Pendientes, never with the page itself', function (): void {
        $url = route('tenant.work-centers.index', $this->tenant);
        $this->actingAs($this->hr);

        $this->get($url)->assertInertia(fn (Assert $page) => $page->missing('attendance_overtime')->etc());
        otMenuReload($url, 'tenancy/work-centers', 'pending,attendance_overtime')->assertOk()
            ->assertJsonPath('props.attendance_overtime', true)
            ->assertJsonPath('props.pending', ['count' => 0]);
        otMenuReload($url, 'tenancy/work-centers', 'attendance_overtime')->assertOk()->assertJsonPath('props.attendance_overtime', true);
    });

    it('answers both props of the group without opening the page again, so a page audited when seen is audited once', function (): void {
        $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $url = route('tenant.campaigns.screenings', [$this->tenant, $campaign->id]);
        $this->actingAs($this->hr);

        $this->get($url)->assertOk();
        otMenuReload($url, 'results/screenings', 'attendance_overtime,pending')->assertOk()
            ->assertJsonPath('props.attendance_overtime', true)
            ->assertJsonMissingPath('props.counts');

        expect(AuditEntry::query()->where('event', 'results.screenings_viewed')->count())->toBe(1);
    });

    it('still opens the page for a reload that asks for anything else besides the menu', function (): void {
        $campaign = Campaign::factory()->trauma()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
        $url = route('tenant.campaigns.screenings', [$this->tenant, $campaign->id]);
        $this->actingAs($this->hr);

        $this->get($url)->assertOk();
        otMenuReload($url, 'results/screenings', 'attendance_overtime,counts')->assertOk()->assertJsonPath('props.counts.requiring', 0);

        expect(AuditEntry::query()->where('event', 'results.screenings_viewed')->count())->toBe(2);
    });

    it('is off when nobody asks for it, for whoever cannot view attendance and without the module, those two without a query', function (): void {
        $url = route('tenant.work-centers.index', $this->tenant);
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));
        otMenuReload($url, 'tenancy/work-centers', 'attendance_overtime')->assertJsonPath('props.attendance_overtime', true);

        $this->actingAs(memberHolding($this->tenant, ['view-work-centers']));
        $this->mock(OvertimeAuthorization::class)->shouldNotReceive('required');
        otMenuReload($url, 'tenancy/work-centers', 'attendance_overtime')->assertJsonPath('props.attendance_overtime', false);

        $this->actingAs($this->hr);
        TenantModule::factory()->for($this->tenant)->create(['module' => 'attendance', 'source' => 'revoke', 'reason' => 'Prueba']);
        otMenuReload($url, 'tenancy/work-centers', 'attendance_overtime')->assertJsonPath('props.attendance_overtime', false);
    });

    it('is off when neither the company nor a center asks for it', function (): void {
        $this->policy->update(['overtime_requires_authorization' => false]);
        $this->actingAs($this->hr);

        otMenuReload(route('tenant.work-centers.index', $this->tenant), 'tenancy/work-centers', 'attendance_overtime')->assertJsonPath('props.attendance_overtime', false);
    });
});
