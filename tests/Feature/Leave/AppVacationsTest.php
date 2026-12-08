<?php

declare(strict_types=1);

use App\Modules\Leave\Http\Controllers\AppVacationsController;
use App\Modules\Leave\Http\Requests\AppLeaveRequest;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveEntry;
use App\Modules\Leave\Models\LeaveHoliday;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Support\PortalVacationsPages;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(AppVacationsController::class, AppLeaveRequest::class, PortalVacationsPages::class);

/* «Vacaciones» in the app (contract docs/api/jornada.md §3): the person of the app's session reads and asks for their days. */
beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']));
    // 18:00 UTC is noon in Mexico City.
    $this->travelTo('2026-11-02 18:00:00');
    Notification::fake();
    LeaveSetting::factory()->create(['tenant_id' => $this->tenant->id, 'tracking_since' => '2025-01-01']);
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz']);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Ana Solís']);
    $older = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'years_of_service' => 1, 'anniversary_on' => '2025-03-15', 'statutory_days' => 12, 'extra_days' => 0]);
    LeaveEntry::factory()->of($older)->taken(9)->create();
    LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'years_of_service' => 2, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14, 'extra_days' => 0]);
    $this->key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => (new SoftDeviceKey)->publicKey()]);
    $this->token = AppSessions::open($this->key)['token'];
});

/** @return array<string, string> */
function appVacationsHeaders(): array
{
    return ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token];
}

/** @param  array<string, mixed>  $body */
function appVacationsPost(string $path, array $body = []): TestResponse
{
    return test()->postJson("/api/worker/v1/companies/acme/vacations/{$path}", $body, appVacationsHeaders());
}

/** @param  array<string, mixed>  $attributes */
function appVacationsRequest(string $state = 'requested', array $attributes = []): LeaveRequest
{
    $factory = $state === 'approved' ? LeaveRequest::factory()->approved() : LeaveRequest::factory();

    return $factory->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'approver_employee_id' => test()->boss->id, ...$attributes]);
}

it('reads the person\'s days by period, their requests and the holidays of the year ahead', function (): void {
    LeaveHoliday::factory()->create(['tenant_id' => $this->tenant->id, 'date' => '2026-12-12']);
    $asked = appVacationsRequest(attributes: ['starts_on' => '2026-12-21', 'ends_on' => '2026-12-23', 'working_days' => 3]);

    $page = $this->getJson('/api/worker/v1/companies/acme/vacations', appVacationsHeaders())->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect($page->json('today'))->toBe('2026-11-02')
        ->and($page->json('periods'))->toBe([
            ['year' => 2025, 'granted' => 12, 'available' => 3, 'enjoyBy' => '2025-09-15', 'mayPrescribe' => true],
            ['year' => 2026, 'granted' => 14, 'available' => 14, 'enjoyBy' => '2026-09-15', 'mayPrescribe' => false],
        ])
        ->and($page->json('requests.data.0.id'))->toBe($asked->id)
        ->and($page->json('requests.data.0.canCancel'))->toBeTrue()
        ->and($page->json('requests'))->toMatchArray(['page' => 1, 'lastPage' => 1, 'total' => 1])
        ->and($page->json('holidays'))->toContain('2026-12-12', '2026-12-25')
        ->and(array_keys($page->json()))->toBe(['today', 'periods', 'advanced', 'waiting', 'requests', 'types', 'holidays']);
});

it('reads nothing of somebody else\'s requests', function (): void {
    LeaveRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->boss->id]);

    expect($this->getJson('/api/worker/v1/companies/acme/vacations', appVacationsHeaders())->json('requests.total'))->toBe(0);
});

it('says what the dates would be, writing nothing', function (): void {
    appVacationsPost('preview', ['startsOn' => '2026-11-09', 'endsOn' => '2026-11-11'])
        ->assertOk()->assertJsonPath('workingDays', 3)->assertJsonPath('hadBalance', true);

    expect(LeaveRequest::query()->count())->toBe(0);
});

it('asks for days, and gives back the request as the list shows it', function (): void {
    $asked = appVacationsPost('requests', ['startsOn' => '2026-11-09', 'endsOn' => '2026-11-10', 'note' => 'Viaje familiar'])->assertCreated();

    $request = LeaveRequest::query()->sole();
    expect($request->employee_id)->toBe($this->ana->id)
        ->and($asked->json('request'))->toMatchArray(['id' => $request->id, 'type' => null, 'startsOn' => '2026-11-09', 'endsOn' => '2026-11-10', 'workingDays' => 2, 'canCancel' => true]);
});

it('refuses dates the portal refuses, by their reason', function (array $dates, string $reason): void {
    appVacationsPost('requests', $dates)->assertUnprocessable()->assertExactJson(['code' => 'leave_refused', 'reason' => $reason]);
    appVacationsPost('preview', $dates)->assertUnprocessable()->assertExactJson(['code' => 'leave_refused', 'reason' => $reason]);

    expect(LeaveRequest::query()->count())->toBe(0);
})->with([
    'in the past' => [['startsOn' => '2026-10-30', 'endsOn' => '2026-11-03'], 'in_the_past'],
    'only a weekend' => [['startsOn' => '2026-11-07', 'endsOn' => '2026-11-08'], 'no_working_days'],
]);

it('cancels a request of the person', function (): void {
    $request = appVacationsRequest('approved', ['starts_on' => '2026-11-09', 'ends_on' => '2026-11-10']);

    appVacationsPost("requests/{$request->id}/cancel")->assertOk()->assertJsonPath('request.status', 'cancelled')->assertJsonPath('request.canCancel', false);

    expect($request->refresh()->status->value)->toBe('cancelled');
});

it('does not find a request of somebody else, and says when one can no longer be cancelled', function (): void {
    $his = LeaveRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->boss->id]);
    appVacationsPost("requests/{$his->id}/cancel")->assertNotFound();

    $past = appVacationsRequest('approved', ['starts_on' => '2026-10-26', 'ends_on' => '2026-10-27']);
    appVacationsPost("requests/{$past->id}/cancel")->assertUnprocessable()->assertExactJson(['code' => 'already_decided']);
});

it('asks for a recent proof to ask for days and to cancel', function (): void {
    $request = appVacationsRequest(attributes: ['starts_on' => '2026-11-16', 'ends_on' => '2026-11-17']);
    $this->travel(6)->minutes();

    appVacationsPost('requests', ['startsOn' => '2026-11-09', 'endsOn' => '2026-11-10'])->assertForbidden()->assertExactJson(['code' => 'proof_required']);
    appVacationsPost("requests/{$request->id}/cancel")->assertForbidden()->assertExactJson(['code' => 'proof_required']);
    appVacationsPost('preview', ['startsOn' => '2026-11-09', 'endsOn' => '2026-11-10'])->assertOk();
});

it('rejects a body that is not one', function (array $body): void {
    appVacationsPost('requests', $body)->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);
})->with([
    'no dates' => [[]],
    'the end before the start' => [['startsOn' => '2026-11-10', 'endsOn' => '2026-11-09']],
    'a type that is not an id' => [['startsOn' => '2026-11-09', 'endsOn' => '2026-11-10', 'leaveTypeId' => '12']],
    'a note too long' => [['startsOn' => '2026-11-09', 'endsOn' => '2026-11-10', 'note' => str_repeat('a', 501)]],
]);

it('is not there for a company without Vacaciones, nor without a session', function (): void {
    $this->getJson('/api/worker/v1/companies/acme/vacations', ['X-App-Version' => '1.0.0'])->assertUnauthorized();

    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config()->string('app.display_timezone')));
    $this->getJson('/api/worker/v1/companies/acme/vacations', appVacationsHeaders())->assertNotFound();
});
