<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\InstrumentStatus;
use App\Modules\Campaigns\Enums\Population;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Participant;
use App\Modules\Campaigns\Models\ParticipantInstrument;
use App\Modules\Campaigns\Support\CampaignClock;
use App\Modules\Campaigns\Support\CampaignPages;
use App\Modules\Campaigns\Support\InstrumentTally;
use App\Modules\Responses\Models\AnonymousResponse;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

mutates(CampaignPages::class, App\Modules\Campaigns\Support\CampaignPeople::class, CampaignClock::class, InstrumentTally::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
});

/** Whether `$key` appears as a key anywhere in `$value`. */
function hasKeyDeep(mixed $value, string $key): bool
{
    if (! is_array($value)) {
        return false;
    }

    foreach ($value as $name => $item) {
        if ($name === $key || hasKeyDeep($item, $key)) {
            return true;
        }
    }

    return false;
}

/** A launched campaign of the plant whose `$completed` of `$invited` people answered `$instrument`. */
function campaignWithAnswers(Tenant $tenant, WorkCenter $workCenter, string $instrument, int $invited, int $completed, array $attributes = []): Campaign
{
    $campaign = Campaign::factory()->active('2026-11-14')->create(['tenant_id' => $tenant->id, 'work_center_id' => $workCenter->id, ...$attributes]);

    foreach (range(1, $invited) as $index) {
        $participant = Participant::factory()->create(['campaign_id' => $campaign->id]);
        ParticipantInstrument::factory()->create([
            'participant_id' => $participant->id,
            'instrument' => $instrument,
            ...($index <= $completed ? ['status' => InstrumentStatus::Completed, 'completed_at' => now()] : []),
        ]);
    }

    return $campaign;
}

it('opens on the work centers and shows the Guía I by event and the history in their own tabs', function (?string $asked, string $tab): void {
    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.index', [$this->tenant, ...($asked === null ? [] : ['tab' => $asked])]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('campaigns/index')->where('tab', $tab));
})->with([
    'nothing asked: the work centers' => [null, 'centers'],
    'the work centers' => ['centers', 'centers'],
    'the Guía I by event' => ['events', 'events'],
    'the history' => ['history', 'history'],
    'unknown: the work centers' => ['everything', 'centers'],
]);

it('lists each work center with its open evaluation and progress, its last evaluation and next due date', function (): void {
    Carbon::setTestNow('2026-10-29 12:00:00');
    // Each participant brings their own person of the plant: 60 people.
    $open = campaignWithAnswers($this->tenant, $this->plant, 'nom035.guide-iii', 60, 21, [
        'instruments' => ['nom035.guide-i', 'nom035.guide-iii'], 'workers' => 60, 'population' => Population::Sample, 'sample_size' => 52, 'quotas' => ['female' => 52],
    ]);
    $warehouse = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Almacén', 'main_activity' => 'Almacenaje']);
    staffOf($this->tenant, $warehouse, 20);
    $last = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $warehouse->id, 'launched_at' => '2024-10-01 18:00:00', 'closed_at' => '2024-10-20 18:00:00']);
    WorkCenter::factory()->for($this->tenant)->archived()->create();

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaigns/index')
            ->where('events.total', 0)
            ->where('closed.total', 1)
            ->where('closed.data.0.status', 'closed')
            ->where('closed.data.0.launchedOn', '1 oct 2024')
            ->where('closed.data.0.closedOn', '20 oct 2024')
            ->where('workCenters.total', 2)
            ->where('workCenters.data', [
                [
                    'id' => $warehouse->id, 'name' => 'Almacén', 'activity' => 'Almacenaje', 'workers' => 20, 'guides' => ['I', 'II'],
                    'lastEvaluatedOn' => '20 oct 2024', 'dueOn' => '20 oct 2026', 'overdue' => true,
                    'lastCampaignId' => $last->id, 'openCampaign' => null, 'eligible' => true,
                ],
                [
                    'id' => $this->plant->id, 'name' => 'Planta Norte', 'activity' => 'Manufactura de autopartes', 'workers' => 60, 'guides' => ['I', 'III'],
                    'lastEvaluatedOn' => null, 'dueOn' => null, 'overdue' => false, 'lastCampaignId' => null,
                    'openCampaign' => [
                        'id' => $open->id,
                        'workCenter' => 'Planta Norte',
                        'kind' => 'nom035_evaluation',
                        'kindLabel' => 'Evaluación NOM-035',
                        'status' => 'active',
                        'statusLabel' => 'En curso',
                        'instruments' => ['Guía I', 'Guía III'],
                        'closesOn' => '14 nov 2026',
                        'closedOn' => null,
                        'launchedOn' => '29 oct 2026',
                        'progress' => ['completed' => 21, 'target' => 52, 'againstSample' => true, 'screeningPending' => 0, 'screeningTarget' => 0],
                    ],
                    'eligible' => false,
                ],
            ])
            ->where('centersBySize', ['small' => 0, 'medium' => 1, 'large' => 1])
            ->missing('minGroup'));
});

it('measures a Guía II evaluation against everyone invited, and a draft not at all', function (): void {
    campaignWithAnswers($this->tenant, $this->plant, 'nom035.guide-ii', 18, 7);
    $draft = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Almacén']);
    Campaign::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $draft->id]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('workCenters.data.0.openCampaign.status', 'draft')
            ->where('workCenters.data.0.openCampaign.progress', null)
            ->where('workCenters.data.1.openCampaign.progress', ['completed' => 7, 'target' => 18, 'againstSample' => false, 'screeningPending' => 0, 'screeningTarget' => 0]));
});

it('lists the open Guía I by event apart, as the history lists the closed ones', function (): void {
    $event = Campaign::factory()->trauma()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    Campaign::factory()->trauma()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.total', 1)
            ->where('events.data.0.id', $event->id)
            ->where('closed.total', 1)
            ->where('closed.data.0.kind', 'nom035_trauma'));
});

it('counts the work centers in use by the guides their size calls for', function (): void {
    staffOf($this->tenant, $this->plant, 15);
    staffOf($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), 16);
    staffOf($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), 50);
    staffOf($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), 51);
    staffOf($this->tenant, WorkCenter::factory()->for($this->tenant)->archived()->create(), 51);
    WorkCenter::factory()->for($this->tenant)->create();

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.index', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('centersBySize', ['small' => 1, 'medium' => 2, 'large' => 1]));
});

it('pages the Guía I by event, the closed evaluations and the work centers, each on its own', function (): void {
    foreach (range(1, 13) as $index) {
        $center = WorkCenter::factory()->for($this->tenant)->create(['name' => sprintf('Centro %02d', $index)]);
        Campaign::factory()->trauma()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]);
        Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]);
        Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]);
    }

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.index', [$this->tenant, 'events' => 2, 'closed' => 2, 'centers' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.total', 13)->has('events.data', 1)
            ->where('closed.total', 26)->has('closed.data', 1)
            ->where('workCenters.total', 14)->has('workCenters.data', 14)
            ->where('workCenters.data.0.name', 'Centro 01'));
});

it('opens the new evaluation on its own page: at the first step, or at the second with the work center it came from', function (): void {
    staffOf($this->tenant, $this->plant, 60);
    $other = WorkCenter::factory()->for(Tenant::factory()->create())->create();
    $archived = WorkCenter::factory()->for($this->tenant)->archived()->create();

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.create', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaigns/create')
            ->where('workCenter', null)
            ->where('minGroup', 5)
            ->missing('candidate'));

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.create', [$this->tenant, 'work_center' => $this->plant->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('workCenter.id', $this->plant->id)
            ->where('workCenter.workers', 60)
            ->where('workCenter.guides', ['I', 'III'])
            ->where('workCenter.eligible', true));

    foreach ([$other->id, $archived->id, 'not-a-uuid'] as $workCenter) {
        $this->actingAs($this->hr)
            ->get(route('tenant.campaigns.create', [$this->tenant, 'work_center' => $workCenter]))
            ->assertInertia(fn (Assert $page) => $page->where('workCenter', null));
    }
});

it('gives the new evaluation the work center chosen at its first step, only when asked for it', function (): void {
    staffOf($this->tenant, $this->plant, 60);
    $other = WorkCenter::factory()->for(Tenant::factory()->create())->create();

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.create', [$this->tenant, 'evaluate' => $this->plant->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('candidate')
            ->reloadOnly('candidate', fn (Assert $reload) => $reload
                ->where('candidate.id', $this->plant->id)
                ->where('candidate.workers', 60)
                ->where('candidate.guides', ['I', 'III'])
                ->where('candidate.eligible', true)));

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.create', [$this->tenant, 'evaluate' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly('candidate', fn (Assert $reload) => $reload->where('candidate', null)));
});

it('lets only those who manage campaigns open a new evaluation, and only in their company', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
        ->get(route('tenant.campaigns.create', $this->tenant))
        ->assertForbidden();

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.create', Tenant::factory()->create()))
        ->assertNotFound();
});

it('reads the evaluations page in a fixed number of queries', function (int $centers): void {
    foreach (range(1, $centers) as $index) {
        $center = WorkCenter::factory()->for($this->tenant)->create();
        campaignWithAnswers($this->tenant, $center, 'nom035.guide-ii', 2, 1);
        Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]);
    }
    $this->actingAs($this->hr);
    $url = route('tenant.campaigns.index', $this->tenant);
    $this->get($url);

    $this->expectsDatabaseQueryCount(17);

    $this->get($url)->assertOk();
})->with([2, 20]);

it('shows a sampled draft with its quotas and who was drawn, to those who manage it only', function (): void {
    staffOf($this->tenant, $this->plant, female: 30, male: 30);
    $this->actingAs($this->hr)->post(route('tenant.campaigns.store', $this->tenant), ['work_center_id' => $this->plant->id, 'population' => 'sample']);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaigns/show')
            ->where('campaign.workers', 60)
            ->where('campaign.population', 'sample')
            ->where('campaign.populationLabel', 'Muestra')
            ->where('campaign.sampleSize', 53)
            ->where('campaign.quotas', [
                ['gender' => 'female', 'label' => 'Mujeres', 'count' => 27],
                ['gender' => 'male', 'label' => 'Hombres', 'count' => 26],
            ])
            ->where('sample.total', 53)
            ->has('sample.data', 25)
            ->has('sample.data.0', fn (Assert $person) => $person->hasAll(['id', 'name', 'area', 'gender'])));

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id, 'page' => 3]))
        ->assertInertia(fn (Assert $page) => $page->has('sample.data', 3));

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('sample', null)->where('launch', null));
});

it('offers to launch a draft from tomorrow in Mexico City, suggesting two weeks', function (): void {
    // 03:00 UTC on the 1st is still 31 October in Mexico City.
    Carbon::setTestNow('2026-11-01 03:00:00');
    $draft = Campaign::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $draft->id]))
        ->assertInertia(fn (Assert $page) => $page->where('launch', ['min' => '2026-11-01', 'suggested' => '2026-11-14']));
});

it('counts each guide of a launched campaign: answered, pending, without a link and cancelled', function (): void {
    $campaign = campaignWithAnswers($this->tenant, $this->plant, 'nom035.guide-ii', 4, 1);
    personIn($campaign, 'Sin correo', ['nom035.guide-i' => InstrumentStatus::Pending, 'nom035.guide-ii' => InstrumentStatus::Pending], ['invited_at' => null, 'invitation_status' => App\Modules\Campaigns\Enums\InvitationStatus::Unreachable], ['email' => null, 'mobile' => '+525512345678']);
    personIn($campaign, 'Baja', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Cancelled]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('instruments', [
            ['key' => 'nom035.guide-i', 'title' => 'Guía I', 'invited' => 2, 'completed' => 1, 'pending' => 0, 'unreachable' => 1, 'cancelled' => 0],
            ['key' => 'nom035.guide-ii', 'title' => 'Guía II', 'invited' => 5, 'completed' => 1, 'pending' => 3, 'unreachable' => 1, 'cancelled' => 1],
        ]));
});

it('never gives the pages an answer', function (): void {
    $campaign = campaignWithAnswers($this->tenant, $this->plant, 'nom035.guide-ii', 3, 3);
    AnonymousResponse::factory()->create(['campaign_id' => $campaign->id]);

    foreach ([route('tenant.campaigns.index', $this->tenant), route('tenant.campaigns.show', [$this->tenant, $campaign->id])] as $url) {
        $this->actingAs($this->hr)->get($url)->assertInertia(function (Assert $page): void {
            expect(hasKeyDeep($page->toArray()['props'], 'answers'))->toBeFalse();
            expectNoIndividualResponses($page->toArray()['props']);
        });
    }
});

/**
 * A person of the plant in `$campaign` with one guide per entry of `$guides` (instrument → status).
 *
 * @param  array<string, InstrumentStatus>  $guides
 */
function personIn(Campaign $campaign, string $name, array $guides, array $participant = [], array $employee = []): Participant
{
    // The email follows the name (plus hex, which spells no name): a random one could match a search for someone else.
    $person = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $campaign->tenant_id, 'work_center_id' => $campaign->work_center_id, 'name' => $name, 'email' => Illuminate\Support\Str::slug($name).'.'.bin2hex(random_bytes(3)).'@example.test', ...$employee]);
    $invited = Participant::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => $person->id, ...$participant]);

    foreach ($guides as $instrument => $status) {
        ParticipantInstrument::factory()->create(['participant_id' => $invited->id, 'instrument' => $instrument, 'status' => $status, ...match ($status) {
            InstrumentStatus::Completed => ['completed_at' => now()],
            InstrumentStatus::Cancelled => ['cancelled_at' => now()],
            InstrumentStatus::Pending => [],
        }]);
    }

    return $invited;
}

/** The names on the people page of `$campaign` for `$query`, as `$user` sees it. */
function peopleNames(Tests\TestCase $test, App\Models\User $user, Campaign $campaign, array $query = []): array
{
    $names = [];
    $test->actingAs($user)
        ->get(route('tenant.campaigns.show', ['tenant' => $test->tenant, 'campaign' => $campaign->id, ...$query]))
        ->assertInertia(function (Assert $page) use (&$names): void {
            $names = array_column($page->toArray()['props']['people']['data'], 'name');
        });

    return $names;
}

it('lists who still has a guide pending, by name, with where each stands, only to those who manage it', function (): void {
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $production = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Producción']);
    $ana = personIn($campaign, 'Ana López', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Pending], employee: ['area_id' => $production->id]);
    personIn($campaign, 'Beatriz Soto', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Completed]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['status' => 'pending', 'guide' => 'nom035.guide-ii', 'area' => null, 'q' => ''])
            ->where('people.total', 1)
            ->where('people.data', [[
                'id' => $ana->id, 'name' => 'Ana López', 'area' => 'Producción', 'reachable' => true, 'channel' => 'mail', 'inSample' => false,
                'guides' => [
                    ['key' => 'nom035.guide-i', 'title' => 'Guía I', 'status' => 'completed', 'statusLabel' => 'Contestó'],
                    ['key' => 'nom035.guide-ii', 'title' => 'Guía II', 'status' => 'pending', 'statusLabel' => 'Pendiente'],
                ],
            ]])
            ->where('minDeadline', now()->setTimezone('America/Mexico_City')->addDay()->format('Y-m-d')));

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('people', null)->where('standings', null)->where('minDeadline', null)->has('instruments', 2));
});

it('says by which channel each person got their link: the one it went through, or the one that would reach them', function (): void {
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $pending = ['nom035.guide-i' => InstrumentStatus::Pending];
    personIn($campaign, 'Ana López', $pending, ['invited_via' => 'whatsapp']);
    personIn($campaign, 'Beatriz Soto', $pending, ['invited_via' => null]);
    personIn($campaign, 'Carla Ruiz', $pending, ['invited_via' => null], ['email' => null, 'mobile' => null]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', ['tenant' => $this->tenant, 'campaign' => $campaign->id, 'status' => 'all', 'guide' => 'all']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('people.data.0.channel', 'whatsapp')
            ->where('people.data.1.channel', 'mail')
            ->where('people.data.2.channel', null));
});

it('narrows the people by where they stand, counting each standing', function (): void {
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $waiting = ['nom035.guide-i' => InstrumentStatus::Pending, 'nom035.guide-ii' => InstrumentStatus::Pending];
    personIn($campaign, 'Pendiente', $waiting);
    personIn($campaign, 'Sin correo', $waiting, ['invited_at' => null, 'invitation_status' => App\Modules\Campaigns\Enums\InvitationStatus::Unreachable], ['email' => null, 'mobile' => '+525512345678']);
    personIn($campaign, 'Contestó', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Completed]);
    personIn($campaign, 'Baja', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Cancelled]);
    personIn($campaign, 'Falló', $waiting, ['invitation_status' => App\Modules\Campaigns\Enums\InvitationStatus::Failed]);
    personIn($campaign, 'En cola', $waiting, ['invitation_status' => App\Modules\Campaigns\Enums\InvitationStatus::Queued, 'invited_at' => null]);

    expect(peopleNames($this, $this->hr, $campaign, ['status' => 'unreachable']))->toBe(['Sin correo'])
        ->and(peopleNames($this, $this->hr, $campaign, ['status' => 'failed']))->toBe(['Falló'])
        ->and(peopleNames($this, $this->hr, $campaign, ['status' => 'answered']))->toBe(['Contestó'])
        ->and(peopleNames($this, $this->hr, $campaign, ['status' => 'cancelled']))->toBe(['Baja'])
        ->and(peopleNames($this, $this->hr, $campaign, ['status' => 'all']))->toBe(['Baja', 'Contestó', 'En cola', 'Falló', 'Pendiente', 'Sin correo'])
        // Something else is the default: who has a link sent or on its way.
        ->and(peopleNames($this, $this->hr, $campaign, ['status' => 'nadie']))->toBe(['En cola', 'Pendiente']);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('standings', [
            ['value' => 'pending', 'label' => 'Pendientes', 'count' => 2],
            ['value' => 'unreachable', 'label' => 'Sin contacto', 'count' => 1],
            ['value' => 'failed', 'label' => 'Envío fallido', 'count' => 1],
            ['value' => 'answered', 'label' => 'Contestaron', 'count' => 1],
            ['value' => 'cancelled', 'label' => 'Canceladas', 'count' => 1],
            ['value' => 'all', 'label' => 'Todas', 'count' => 6],
        ]));
});

it('narrows the people by guide, area and text, and keeps the standing counts to the guide', function (): void {
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $sales = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id]);
    personIn($campaign, 'Ana López', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Pending], employee: ['area_id' => $sales->id]);
    personIn($campaign, 'Luis Mora', ['nom035.guide-i' => InstrumentStatus::Pending, 'nom035.guide-ii' => InstrumentStatus::Pending]);

    expect(peopleNames($this, $this->hr, $campaign, ['guide' => 'nom035.guide-i']))->toBe(['Luis Mora'])
        ->and(peopleNames($this, $this->hr, $campaign, ['guide' => 'nom035.guide-i', 'status' => 'answered']))->toBe(['Ana López'])
        ->and(peopleNames($this, $this->hr, $campaign, ['guide' => 'nom035.guide-iii']))->toBe(['Ana López', 'Luis Mora'])
        ->and(peopleNames($this, $this->hr, $campaign, ['area' => $sales->id]))->toBe(['Ana López'])
        ->and(peopleNames($this, $this->hr, $campaign, ['q' => 'MORA']))->toBe(['Luis Mora']);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id, 'guide' => 'nom035.guide-i', 'area' => $sales->id, 'q' => ' ana ']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['status' => 'pending', 'guide' => 'nom035.guide-i', 'area' => ['value' => $sales->id, 'label' => $sales->name], 'q' => 'ana'])
            ->where('standings.0.count', 1)
            ->where('standings.3.count', 1));
});

it('pages the people 25 at a time', function (): void {
    $campaign = campaignWithAnswers($this->tenant, $this->plant, 'nom035.guide-ii', 26, 0);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->where('people.total', 26)->where('people.current_page', 2)->has('people.data', 1));
});

it('reads the progress of a campaign of any size in a fixed number of queries', function (int $people): void {
    $campaign = campaignWithAnswers($this->tenant, $this->plant, 'nom035.guide-ii', $people, 1);
    $this->actingAs($this->hr);
    $url = route('tenant.campaigns.show', [$this->tenant, $campaign->id]);
    $this->get($url);

    // The same with 3 or 30 people: nothing is read person by person. Four of them count who «Invitar a quien falte» reaches.
    $this->expectsDatabaseQueryCount(30);

    $this->get($url)->assertOk();
})->with([3, 30]);

it('offers replacements for each gender that has people left outside the sample', function (): void {
    staffOf($this->tenant, $this->plant, female: 40, male: 20);
    Illuminate\Support\Facades\Notification::fake();
    $this->actingAs($this->hr)->post(route('tenant.campaigns.store', $this->tenant), ['work_center_id' => $this->plant->id, 'population' => 'sample']);
    $campaign = Campaign::query()->withoutGlobalScopes()->sole();
    $this->actingAs($this->hr)->post(route('tenant.campaigns.launch', [$this->tenant, $campaign->id]), ['closes_on' => now()->addWeek()->toDateString()]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('replacementPool', [
            ['gender' => 'female', 'label' => 'Mujeres', 'available' => 5],
            ['gender' => 'male', 'label' => 'Hombres', 'available' => 2],
        ]));
});

it('counts the people whose Guía I is still pending apart from the answers of the measuring guide', function (): void {
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'workers' => 20]);

    foreach (range(1, 20) as $index) {
        personIn($campaign, "Persona {$index}", [
            'nom035.guide-i' => $index <= 11 ? InstrumentStatus::Completed : InstrumentStatus::Pending,
            'nom035.guide-ii' => $index <= 10 ? InstrumentStatus::Completed : InstrumentStatus::Pending,
        ]);
    }

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('campaign.progress', ['completed' => 10, 'target' => 20, 'againstSample' => false, 'screeningPending' => 9, 'screeningTarget' => 20]));
});

it('says how the sending of the last batch of links goes, while it goes', function (): void {
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'invitation_batch' => 'a31a4b00-0000-4000-8000-000000000001']);
    $batch = ['invitation_batch' => $campaign->invitation_batch];
    personIn($campaign, 'Enviada', ['nom035.guide-i' => InstrumentStatus::Pending], $batch);
    personIn($campaign, 'Falló', ['nom035.guide-i' => InstrumentStatus::Pending], [...$batch, 'invitation_status' => App\Modules\Campaigns\Enums\InvitationStatus::Failed]);
    $queued = personIn($campaign, 'En cola', ['nom035.guide-i' => InstrumentStatus::Pending], [...$batch, 'invitation_status' => App\Modules\Campaigns\Enums\InvitationStatus::Queued]);
    personIn($campaign, 'De antes', ['nom035.guide-i' => InstrumentStatus::Pending]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('sending', ['done' => 2, 'total' => 3]));

    $queued->update(['invitation_status' => App\Modules\Campaigns\Enums\InvitationStatus::Sent]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('sending', null));
});

it('dates the history of an evaluation and links its work center', function (): void {
    Carbon::setTestNow('2026-10-08 18:00:00');
    $campaign = Campaign::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $campaign->update(['status' => App\Modules\Campaigns\Enums\CampaignStatus::Closed, 'launched_at' => '2026-10-10 16:00:00', 'closes_on' => '2026-10-29', 'closed_at' => '2026-10-30 03:00:00']);

    // Closed at 21:00 of the 29th in Mexico City: the next one is due two years after that day.
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('campaign.workCenterId', $this->plant->id)
            ->where('campaign.createdOn', '8 oct 2026')
            ->where('campaign.launchedOn', '10 oct 2026')
            ->where('campaign.closedOn', '29 oct 2026')
            ->where('campaign.nextDueBy', '29 oct 2028'));

    $draft = Campaign::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $draft->id]))
        ->assertInertia(fn (Assert $page) => $page->where('campaign.nextDueBy', null));
});

it('tells a draft how many of its people the links reach, only to those who manage it', function (): void {
    $people = staffOf($this->tenant, $this->plant, 20);
    $people[0]->update(['email' => null, 'mobile' => '+525512345678']);
    staffOf($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), 3);
    $draft = Campaign::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $draft->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contact', ['reachable' => 19, 'unreachable' => 1, 'whatsapp' => 0]));

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
        ->get(route('tenant.campaigns.show', [$this->tenant, $draft->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contact', null));

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, campaignWithAnswers($this->tenant, WorkCenter::factory()->for($this->tenant)->create(), 'nom035.guide-ii', 1, 0)->id]))
        ->assertInertia(fn (Assert $page) => $page->where('contact', null));
});

it('counts who answered in each area, of everyone still in the campaign, only to those who manage it', function (): void {
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $sales = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ventas']);
    $board = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Dirección']);
    $done = ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Completed];
    $half = ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Pending];
    personIn($campaign, 'Ana', $done, employee: ['area_id' => $sales->id]);
    personIn($campaign, 'Beto', $half, employee: ['area_id' => $sales->id]);
    personIn($campaign, 'Ceci', $half, ['invitation_status' => App\Modules\Campaigns\Enums\InvitationStatus::Failed], ['area_id' => $sales->id]);
    personIn($campaign, 'Dora', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Cancelled], employee: ['area_id' => $sales->id]);
    personIn($campaign, 'Eva', $done, employee: ['area_id' => $board->id]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('areas', [
            ['id' => $board->id, 'name' => 'Dirección', 'answered' => 1, 'pending' => 0, 'total' => 1],
            ['id' => $sales->id, 'name' => 'Ventas', 'answered' => 1, 'pending' => 1, 'total' => 3],
        ]));

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('areas', null));
});

it('counts who answered the same way in the meter, the standing tabs, the areas and the days', function (): void {
    Carbon::setTestNow('2026-10-29 18:00:00');
    $campaign = Campaign::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $campaign->update(['status' => App\Modules\Campaigns\Enums\CampaignStatus::Active, 'launched_at' => '2026-10-27 15:00:00', 'closes_on' => '2026-10-31']);
    $sales = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ventas']);
    $ops = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Operaciones']);
    // Guía II is the one that measures the evaluation: «Contestó» is having answered it, whatever happened with Guía I.
    $onlyTwo = ['nom035.guide-i' => InstrumentStatus::Pending, 'nom035.guide-ii' => InstrumentStatus::Completed];
    $both = ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Completed];
    $onlyOne = ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Pending];

    foreach (['Ana', 'Beto', 'Ceci', 'Dora'] as $name) {
        personIn($campaign, $name, $onlyTwo, employee: ['area_id' => $sales->id]);
    }

    personIn($campaign, 'Eva', $both, employee: ['area_id' => $sales->id]);
    personIn($campaign, 'Fer', $onlyOne, employee: ['area_id' => $ops->id]);
    personIn($campaign, 'Gus', $onlyTwo, employee: ['area_id' => $ops->id]);
    personIn($campaign, 'Baja', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Cancelled], employee: ['area_id' => $ops->id]);
    $url = route('tenant.campaigns.show', [$this->tenant, $campaign->id]);

    // Six people answered Guía II; only one of them also Guía I.
    $this->actingAs($this->hr)->get($url)
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];
            $answered = collect($props['standings'])->firstWhere('value', 'answered')['count'];

            expect($props['campaign']['progress']['completed'])->toBe(6)
                ->and($answered)->toBe(6)
                ->and(array_sum(array_column($props['areas'], 'answered')))->toBe(6)
                ->and(array_sum(array_column($props['answersByDay']['days'], 'answers')))->toBe(6)
                ->and($props['filters']['guide'])->toBe('nom035.guide-ii');
        });

    // Choosing «Todas las guías» asks for who answered every one of them.
    $this->actingAs($this->hr)->get("{$url}?guide=all&status=answered")
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.guide', 'all')
            ->where('standings.3.count', 1)
            ->where('people.total', 1));
});

it('counts the people who finished each day from launch to the last day, once enough of them did', function (): void {
    Carbon::setTestNow('2026-10-29 18:00:00');
    $campaign = Campaign::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $campaign->update(['status' => App\Modules\Campaigns\Enums\CampaignStatus::Active, 'launched_at' => '2026-10-27 15:00:00', 'closes_on' => '2026-10-31']);
    $finish = function (string $first, string $last) use ($campaign): void {
        $person = personIn($campaign, 'Persona', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Completed]);
        ParticipantInstrument::query()->withoutGlobalScopes()->where('participant_id', $person->id)->where('instrument', 'nom035.guide-i')->update(['completed_at' => $first]);
        ParticipantInstrument::query()->withoutGlobalScopes()->where('participant_id', $person->id)->where('instrument', 'nom035.guide-ii')->update(['completed_at' => $last]);
    };
    // Each counts on the day of their last guide, in Mexico City: 02:00 UTC on the 28th is still the 27th there.
    $finish('2026-10-27 16:00:00', '2026-10-28 02:00:00');
    $finish('2026-10-27 16:00:00', '2026-10-27 20:00:00');
    $finish('2026-10-27 16:00:00', '2026-10-28 18:00:00');
    $finish('2026-10-28 16:00:00', '2026-10-29 16:00:00');
    personIn($campaign, 'A medias', ['nom035.guide-i' => InstrumentStatus::Completed, 'nom035.guide-ii' => InstrumentStatus::Pending]);
    $url = route('tenant.campaigns.show', [$this->tenant, $campaign->id]);

    // Four people: a day with one of them could tell who answered when.
    $this->actingAs($this->hr)->get($url)
        ->assertInertia(fn (Assert $page) => $page->where('answersByDay', ['minimum' => 5, 'days' => null]));

    $finish('2026-10-29 17:00:00', '2026-10-29 17:30:00');

    $this->actingAs($this->hr)->get($url)
        ->assertInertia(fn (Assert $page) => $page->where('answersByDay', ['minimum' => 5, 'days' => [
            ['date' => '2026-10-27', 'answers' => 2],
            ['date' => '2026-10-28', 'answers' => 1],
            ['date' => '2026-10-29', 'answers' => 2],
            ['date' => '2026-10-30', 'answers' => null],
            ['date' => '2026-10-31', 'answers' => null],
        ]]));

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($url)
        ->assertInertia(fn (Assert $page) => $page->where('answersByDay', null));
});

it('offers no extension once the last day has passed, even before the hourly close runs', function (): void {
    $campaign = Campaign::factory()->active()->create([
        'tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'closes_on' => now()->subDays(2)->toDateString(),
    ]);

    $this->actingAs($this->hr)
        ->get(route('tenant.campaigns.show', [$this->tenant, $campaign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('minDeadline', null));
});
