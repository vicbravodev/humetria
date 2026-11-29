<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\InstrumentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Participant;
use App\Modules\Campaigns\Models\ParticipantInstrument;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Responses\Models\AnonymousResponse;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Results\Models\ReportShare;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\ExpectationFailedException;

// What every page HR sees receives: never one person's answers (CLAUDE.md, Privacidad).

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->evaluation = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'workers' => 30]);
    $this->active = Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'workers' => 30]);
    $this->trauma = Campaign::factory()->trauma()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    // Six people answered both guides of each NOM-035 campaign; their Guía I says yes to an event, so they need care.
    foreach ([$this->evaluation, $this->active, $this->trauma] as $campaign) {
        foreach (range(1, 6) as $ignored) {
            $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'area_id' => $this->area->id]);
            $participant = Participant::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => $employee->id]);

            foreach ($campaign->instruments as $instrument) {
                ParticipantInstrument::factory()->create(['participant_id' => $participant->id, 'instrument' => $instrument, 'status' => InstrumentStatus::Completed, 'completed_at' => now()]);
            }

            TraumaScreening::factory()->create(['campaign_id' => $campaign->id, 'employee_id' => $employee->id, 'answers' => guideOneAnswers([1, 7, 8, 9]), 'requires_clinical_assessment' => true]);

            if ($campaign->instruments !== ['nom035.guide-i']) {
                AnonymousResponse::factory()->create(['campaign_id' => $campaign->id, 'area_id' => $this->area->id, 'answers' => nom035Answers('nom035.guide-ii', 'almost_always')]);
            }
        }
    }
});

it('fails on answers hidden under an innocuous key, on a response id and on a yes/no Guía I', function (array $props): void {
    expect(fn () => expectNoIndividualResponses($props))->toThrow(ExpectationFailedException::class);
})->with([
    'a Guía II under "summary"' => fn (): array => ['campaign' => ['summary' => nom035Answers('nom035.guide-ii', 'never')]],
    'one answer of a list of people' => fn (): array => ['people' => ['data' => [['name' => 'Ana', 'detail' => ['12' => 'always']]]]],
    'a Guía I by item' => fn (): array => ['rows' => [guideOneAnswers([1, 7])]],
    'a gate' => fn (): array => ['row' => ['supervises' => 'yes']],
    'a map named answers' => fn (): array => ['answers' => []],
    'a response id' => fn (): array => ['link' => '/x/'.AnonymousResponse::query()->withoutGlobalScopes()->value('id')],
]);

it('lets aggregates through: counts, shares, levels and option catalogs', function (): void {
    expectNoIndividualResponses([
        'results' => ['answered' => 6, 'final' => [0, 0, 6, 0, 0], 'share' => ['always' => 0.5, 'never' => 0.5]],
        'options' => [['value' => 'always', 'label' => 'Siempre'], ['value' => 'never', 'label' => 'Nunca']],
        'status' => 'no',
        'days' => [['day' => '3 nov', 'answers' => 4]],
    ]);
});

it('gives HR no individual response on any page about campaigns, results or people', function (string $url, TenantRole $role): void {
    $this->actingAs(memberOf($this->tenant, $role))
        ->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => expectNoIndividualResponses($page->toArray()['props']));
})->with([
    'dashboard' => fn (): string => route('tenant.dashboard', $this->tenant),
    'campaigns' => fn (): string => route('tenant.campaigns.index', $this->tenant),
    'a closed evaluation' => fn (): string => route('tenant.campaigns.show', [$this->tenant, $this->evaluation->id]),
    'an active evaluation and its people' => fn (): string => route('tenant.campaigns.show', [$this->tenant, $this->active->id]),
    'a Guía I campaign' => fn (): string => route('tenant.campaigns.show', [$this->tenant, $this->trauma->id]),
    'a new evaluation' => fn (): string => route('tenant.campaigns.create', [$this->tenant, 'work_center' => $this->plant->id]),
    'a new Guía I campaign' => fn (): string => route('tenant.campaigns.trauma.create', $this->tenant),
    'results' => fn (): string => route('tenant.campaigns.results', [$this->tenant, $this->evaluation->id]),
    'Guía I results' => fn (): string => route('tenant.campaigns.results', [$this->tenant, $this->trauma->id]),
    'report' => fn (): string => route('tenant.campaigns.report', [$this->tenant, $this->evaluation->id]),
    'screenings' => fn (): string => route('tenant.campaigns.screenings', [$this->tenant, $this->evaluation->id]),
    'Programas de intervención' => fn (): string => route('tenant.interventions.index', $this->tenant),
    'Programa de intervención' => fn (): string => route('tenant.campaigns.program', [$this->tenant, $this->evaluation->id]),
    'Política de prevención' => fn (): string => route('tenant.disclosure.policy', $this->tenant),
    'Difusión de la política' => fn (): string => route('tenant.disclosure.dissemination', $this->tenant),
    'Resultados para las personas' => fn (): string => route('tenant.disclosure.results', $this->tenant),
    'Contenidos para las personas' => fn (): string => route('tenant.disclosure.contents', $this->tenant),
    'Página de las personas' => fn (): string => route('tenant.disclosure.page', $this->tenant),
    'Expediente de difusión' => fn (): string => route('tenant.disclosure.dossier', [$this->tenant, $this->plant->id]),
    'Compartir los resultados' => fn (): string => route('tenant.disclosure.results.share', [$this->tenant, $this->evaluation->id]),
    'Ruta de NOM-035' => fn (): string => route('tenant.nom035.route', [$this->tenant, $this->plant->id]),
    'Inspección de NOM-035' => fn (): string => route('tenant.nom035.inspection', [$this->tenant, $this->plant->id]),
    'Resumen de política y difusión' => fn (): string => route('tenant.disclosure.index', $this->tenant),
    'employees' => fn (): string => route('tenant.employees.index', $this->tenant),
    'Ley Silla' => fn (): string => route('tenant.seating.index', $this->tenant),
    'Ley Silla work center' => fn (): string => route('tenant.seating.center', [$this->tenant, $this->plant->id]),
    'Ley Silla documents' => fn (): string => route('tenant.seating.documents.index', [$this->tenant, $this->plant->id]),
    'Ley Silla regulation' => fn (): string => route('tenant.seating.regulation.show', [$this->tenant, $this->plant->id]),
    'Ley Silla plan' => fn (): string => route('tenant.seating.plan', [$this->tenant, $this->plant->id]),
    'Ley Silla reports' => fn (): string => route('tenant.seating.reports.index', [$this->tenant, $this->plant->id]),
    'Ley Silla assessments' => fn (): string => route('tenant.seating.assessments.index', [$this->tenant, $this->plant->id]),
    'Ley Silla seats' => fn (): string => route('tenant.seating.seats.index', [$this->tenant, $this->plant->id]),
    'Ley Silla position' => fn (): string => route('tenant.seating.positions.show', [$this->tenant, App\Modules\Seating\Models\StandingPosition::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id])->id]),
    'NOM-037' => fn (): string => route('tenant.telework.index', $this->tenant),
    'NOM-037 work center' => fn (): string => route('tenant.telework.center', [$this->tenant, $this->plant->id]),
    // The NOM-037 reviews show a checklist's answers to the Comisión that judges it, by name and by design (criterio
    // C-16): they are not HR's pages (a 403 for owner and hr) and their answers are not anonymous Guía II/III ones.
    'NOM-037 dossier' => fn (): string => route('tenant.telework.dossier', [$this->tenant, $this->plant->id]),
    'NOM-037 notices' => fn (): string => route('tenant.telework.notices.index', $this->tenant),
], [TenantRole::Owner, TenantRole::Hr]);

// The owner's pages of people and roles: who has access and what each role may do, never what anyone answered.
it('gives the owner no individual response on the pages of users, roles and permissions', function (Closure $url): void {
    $owner = ownerOf($this->tenant);
    $member = App\Modules\Tenancy\Models\TenantMembership::factory()->for($this->tenant)->for(App\Models\User::factory()->create())->viewer()->create();

    $this->actingAs($owner)
        ->get($url($member))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => expectNoIndividualResponses($page->toArray()['props']));
})->with([
    'Usuarios' => [fn (): string => route('tenant.members.index', test()->tenant)],
    'Invitar' => [fn (): string => route('tenant.members.invitations.create', test()->tenant)],
    'Permisos adicionales' => [fn ($member): string => route('tenant.members.permissions.edit', [test()->tenant, $member->id])],
    'Roles y permisos' => [fn (): string => route('tenant.roles.index', test()->tenant)],
    'Nuevo rol' => [fn (): string => route('tenant.roles.create', [test()->tenant, 'from' => 'hr'])],
]);

it('gives whoever opens a shared report no individual response', function (): void {
    $token = str_repeat('a', 64);
    ReportShare::factory()->create(['campaign_id' => $this->evaluation->id, 'token_hash' => hash('sha256', $token), 'created_at' => now(), 'expires_at' => now()->addHour()]);

    $this->get(route('report.shared', $token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => expectNoIndividualResponses($page->toArray()['props']));
});

it('gives HR no delivery data of any person on the pages of a campaign and of a survey', function (string $page): void {
    $survey = App\Modules\Engagement\Models\Survey::factory()->active()->create(['tenant_id' => $this->tenant->id, 'invited' => 40]);
    Participant::query()->withoutGlobalScopes()->where('campaign_id', $this->active->id)->update(['invited_via' => 'whatsapp']);
    foreach (range(1, 6) as $ignored) {
        Database\Factories\Messaging\DeliveryFactory::new()->create(['tenant_id' => $this->tenant->id, 'source_type' => 'campaign', 'source_id' => $this->active->id, 'status' => 'failed']);
        Database\Factories\Messaging\DeliveryFactory::new()->create(['tenant_id' => $this->tenant->id, 'source_type' => 'engagement_survey', 'source_id' => $survey->id, 'invitation_type' => 'engagement_invitation', 'status' => 'failed']);
    }
    $url = $page === 'campaign' ? route('tenant.campaigns.show', [$this->tenant, $this->active->id]) : route('tenant.climate.show', [$this->tenant, $survey]);

    $json = json_encode($this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get($url)->assertOk()->inertiaProps(), JSON_THROW_ON_ERROR);

    expect($json)->not->toContain('invited_via')->not->toContain('invitedVia')
        ->not->toContain('recipient_hash')->not->toContain('provider_message_id')->not->toContain('occurred_at');
})->with(['campaign', 'survey']);
