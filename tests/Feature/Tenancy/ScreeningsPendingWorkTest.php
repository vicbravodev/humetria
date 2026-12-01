<?php

declare(strict_types=1);

use App\Data\PendingItem;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Models\Employee;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Results\Models\ScreeningReferral;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\Nom035Route;
use App\Modules\Tenancy\Support\PendingInbox;
use App\Modules\Tenancy\Support\ScreeningsPendingWork;
use Illuminate\Support\Carbon;

mutates(ScreeningsPendingWork::class, Nom035Route::class);

beforeEach(function (): void {
    // Friday 30 Oct 2026, noon in Mexico City.
    Carbon::setTestNow('2026-10-30 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Querétaro']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** `$count` people of `$campaign` whose Guía I asks for a clinical assessment, all named Rosa Elena Vázquez. */
function waitingAssessment(Campaign $campaign, int $count): void
{
    TraumaScreening::factory()->count($count)->create([
        'campaign_id' => $campaign->id,
        'requires_clinical_assessment' => true,
        'employee_id' => fn () => Employee::factory()->create(['tenant_id' => $campaign->tenant_id, 'work_center_id' => $campaign->work_center_id, 'name' => 'Rosa Elena Vázquez'])->id,
    ]);
}

function screeningsPending(): ScreeningsPendingWork
{
    return resolve(ScreeningsPendingWork::class);
}

it('belongs to NOM-035, joins the inbox and applies only to whoever sees the Guía I', function (): void {
    expect(screeningsPending()->module())->toBe('nom035')
        ->and(array_map(get_class(...), iterator_to_array(app()->tagged(App\Contracts\PendingWork::TAG), false)))->toContain(ScreeningsPendingWork::class)
        ->and(screeningsPending()->appliesTo($this->hr))->toBeTrue()
        ->and(screeningsPending()->appliesTo(memberOf($this->tenant, TenantRole::Viewer)))->toBeFalse();
});

it('keeps an older evaluation with people to channel after a newer one closes (N35-2)', function (): void {
    $older = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'launched_at' => '2024-09-01 18:00:00', 'closed_at' => '2024-10-01 18:00:00']);
    waitingAssessment($older, 1);
    Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'launched_at' => '2026-09-01 18:00:00', 'closed_at' => '2026-10-01 18:00:00']);

    expect(screeningsPending()->items($this->hr, 10))->toEqual([
        new PendingItem('screenings', '1 persona espera valoración clínica', null, 'Planta Querétaro', '2024-09-01', null, "/admin/acme/campaigns/{$older->id}/screenings", 'Canalizar'),
    ]);
});

it('leaves out whoever runs the evaluations but may not open the list of the Guía I', function (): void {
    $closed = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    waitingAssessment($closed, 2);
    $runner = memberHolding($this->tenant, ['view-nom035-route', 'manage-campaigns']);
    $inbox = resolve(PendingInbox::class);

    // The page a row opens answers 404 to them (RoutePermissions: view-trauma-screenings, hidden when refused).
    $this->actingAs($runner)->get(route('tenant.campaigns.screenings', ['tenant' => 'acme', 'campaign' => $closed->id]))->assertNotFound();

    expect(screeningsPending()->appliesTo($runner))->toBeFalse()
        ->and($inbox->counts($runner))->not->toHaveKey('screenings')
        ->and($inbox->page($runner, 'screenings', 1)->items())->toBe([]);
});

it('tells each evaluation with people to channel, the oldest first, without naming anyone', function (): void {
    $closed = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'launched_at' => '2026-09-01 18:00:00', 'closed_at' => '2026-10-29 18:00:00']);
    waitingAssessment($closed, 2);
    $offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Monterrey']);
    $active = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $offices->id]);
    waitingAssessment($active, 1);

    $items = screeningsPending()->items($this->hr, 10);

    expect($items)->toEqual([
        new PendingItem('screenings', '2 personas esperan valoración clínica', null, 'Planta Querétaro', '2026-09-01', null, "/admin/acme/campaigns/{$closed->id}/screenings", 'Canalizar'),
        new PendingItem('screenings', '1 persona espera valoración clínica', null, 'Oficinas Monterrey', '2026-10-30', null, "/admin/acme/campaigns/{$active->id}/screenings", 'Canalizar'),
    ])->and(json_encode($items))->not->toContain('Rosa')->not->toContain('Vázquez')
        ->and(screeningsPending()->count($this->hr))->toBe(2)
        ->and(screeningsPending()->items($this->hr, 1))->toHaveCount(1);
});

it('leaves out the people already channeled and an evaluation with nobody left', function (): void {
    $closed = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    waitingAssessment($closed, 2);
    $person = TraumaScreening::query()->where('campaign_id', $closed->id)->firstOrFail()->employee_id;
    ScreeningReferral::factory()->create(['tenant_id' => $this->tenant->id, 'campaign_id' => $closed->id, 'employee_id' => $person]);

    expect(screeningsPending()->items($this->hr, 10)[0]->title)->toBe('1 persona espera valoración clínica');

    $other = TraumaScreening::query()->where('campaign_id', $closed->id)->where('employee_id', '!=', $person)->firstOrFail()->employee_id;
    ScreeningReferral::factory()->create(['tenant_id' => $this->tenant->id, 'campaign_id' => $closed->id, 'employee_id' => $other]);

    expect(screeningsPending()->items($this->hr, 10))->toBe([])
        ->and(screeningsPending()->count($this->hr))->toBe(0);
});

it('has nothing without evaluations', function (): void {
    expect(screeningsPending()->items($this->hr, 10))->toBe([])
        ->and(screeningsPending()->count($this->hr))->toBe(0);
});

it('never brings the evaluations of another company', function (): void {
    $other = Tenant::factory()->create();
    waitingAssessment(Campaign::factory()->closed()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id]), 3);

    expect(screeningsPending()->items($this->hr, 10))->toBe([])
        ->and(screeningsPending()->count($this->hr))->toBe(0);
});

it('reaches the inbox counted as the tool of screenings', function (): void {
    waitingAssessment(Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]), 3);

    expect(resolve(PendingInbox::class)->counts($this->hr))->toMatchArray(['screenings' => 1]);
});

// Measured: 7 (the centers, what is on the go, the latest closed evaluations and the two counts of the Guía I). Campaigns,
// Responses and Results keep each part and no module joins another's tables: a fixed number of queries, not one.
it('counts in the same queries with one evaluation waiting as with several', function (int $evaluations): void {
    foreach (range(1, $evaluations) as $ignored) {
        $center = WorkCenter::factory()->for($this->tenant)->create();
        waitingAssessment(Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]), 2);
        waitingAssessment(Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]), 1);
    }

    $this->expectsDatabaseQueryCount(QUERIES_OF_THE_SCREENINGS_COUNT);

    expect(screeningsPending()->count($this->hr))->toBe(2 * $evaluations);
})->with([1, 4]);

// One more than with only the latest closed evaluation: every campaign that applied the Guía I is read (N35-2).
const QUERIES_OF_THE_SCREENINGS_COUNT = 8;
