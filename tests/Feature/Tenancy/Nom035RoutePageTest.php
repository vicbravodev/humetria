<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\InstrumentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Participant;
use App\Modules\Campaigns\Models\ParticipantInstrument;
use App\Modules\Disclosure\Models\DocumentCenter;
use App\Modules\Disclosure\Models\PageLink;
use App\Modules\Disclosure\Models\ResultPublication;
use App\Modules\Interventions\Models\Program;
use App\Modules\Organization\Models\Employee;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Results\Models\ReportDetails;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\Nom035Rows;
use App\Modules\Tenancy\Support\RoutePage;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

mutates(RoutePage::class, Nom035Rows::class);

// Rediseño v2, board V2-Ruta-N035: the NOM-035 route of one center after evaluating, its six stages each with what the norm
// asks for in plain words and its way to do it, who waits to be channeled first (only for whoever may see the Guía I), and
// how ready the center is for an inspection (V3-Inspeccion).

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-04 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficina']);
    staffOf($this->tenant, $this->center, 30);
    $this->closed = Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'closed_at' => '2026-11-02 18:00:00']);
});

function nom035Route(?WorkCenter $center = null): Illuminate\Testing\TestResponse
{
    return test()->get(route('tenant.nom035.route', [test()->tenant, ($center ?? test()->center)->id]));
}

it('shows the six stages of the center, each with what it asks in plain words and its way to do it', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page->component('tenancy/nom035-route')
        ->where('workCenter', ['id' => $this->center->id, 'name' => 'Oficina'])
        ->where('people', 30)
        ->where('evaluation', ['closedOn' => '2 nov 2026', 'answered' => 0, 'target' => 0])
        ->where('route.done', [false, true, true, false, true, false])
        ->has('rows', 6)
        ->where('rows', fn ($rows): bool => collect($rows)->pluck('stage')->all() === [1, 2, 3, 4, 5, 6])
        ->where('rows.0', [
            'numeral' => '5.1',
            'title' => 'Política de prevención por escrito',
            'detail' => 'Aún no hay una política vigente en este centro',
            'state' => 'missing',
            'stage' => 1,
            'href' => route('tenant.disclosure.write', [$this->tenant, 'policy', 'center' => $this->center->id]),
            'action' => 'Escribir la política',
        ])
        ->where('rows.1', [
            'numeral' => '7.1 y 7.9',
            'title' => 'Evaluación de los factores de riesgo, vigente',
            'detail' => 'Cerrada el 2 nov 2026: contestaron 0 de 0',
            'state' => 'done',
            'stage' => 2,
            'href' => route('tenant.campaigns.results', [$this->tenant, $this->closed->id]),
            'action' => 'Ver resultados',
        ])
        ->where('rows.3.state', 'missing')
        ->where('rows.3.detail', 'Aún no compartes los resultados de la última evaluación')
        ->where('rows.3.href', route('tenant.disclosure.results.share', [$this->tenant, $this->closed->id]))
        ->where('rows.3.action', 'Preparar el resumen')
        // Closed with nothing in Medio or more: no Programa is needed (num. 8.3).
        ->where('rows.4.state', 'not_applicable')
        ->where('rows.5', [
            'numeral' => '7.7',
            'title' => 'Informe de resultados',
            'detail' => 'Le faltan conclusiones, recomendaciones y responsable',
            'state' => 'missing',
            'stage' => 6,
            'href' => route('tenant.campaigns.report', [$this->tenant, $this->closed->id]),
            'action' => 'Completar el informe',
        ])
        ->where('urgencies', [])
        ->where('inspectionHref', route('tenant.nom035.inspection', [$this->tenant, $this->center->id])));
});

it('says with how many answers the evaluation closed, in the route and in the inspection', function (int $answered, int $invited): void {
    foreach (range(1, $invited) as $index) {
        ParticipantInstrument::factory()->create([
            'participant_id' => Participant::factory()->create(['campaign_id' => $this->closed->id])->id,
            'instrument' => 'nom035.guide-ii',
            ...($index <= $answered ? ['status' => InstrumentStatus::Completed, 'completed_at' => now()] : []),
        ]);
    }

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
    $detail = "Cerrada el 2 nov 2026: contestaron {$answered} de {$invited}";

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('rows.1.state', 'done')
        ->where('rows.1.detail', $detail));
    $this->get(route('tenant.nom035.inspection', [$this->tenant, $this->center->id]))
        ->assertInertia(fn (Assert $page) => $page->where('ready', fn ($rows): bool => collect($rows)->firstWhere('numeral', '7.1 y 7.9')['detail'] === $detail));
})->with([
    'half of them' => [10, 20],
    'everyone' => [20, 20],
]);

// N35-4 (criterio C-57): an evaluation that closed with no answers measured nothing; it stays in amber until one is answered.
it('does not take as in force an evaluation that closed with no answers', function (): void {
    foreach (range(1, 10) as $ignored) {
        ParticipantInstrument::factory()->create(['participant_id' => Participant::factory()->create(['campaign_id' => $this->closed->id])->id, 'instrument' => 'nom035.guide-ii']);
    }
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('route.done.1', false)
        ->where('rows.1', [
            'numeral' => '7.1 y 7.9',
            'title' => 'Evaluación de los factores de riesgo, vigente',
            'detail' => 'Cerrada el 2 nov 2026 sin respuestas: contestaron 0 de 10',
            'state' => 'partial',
            'stage' => 2,
            'href' => route('tenant.campaigns.index', $this->tenant),
            'action' => 'Evaluar',
        ])
        // Sharing, the Programa and the report wait for an evaluation in force, as for a center that grew (C-58).
        ->where('route.done', fn ($done): bool => collect($done)->slice(3)->values()->all() === [false, false, false])
        ->where('rows', fn ($rows): bool => collect($rows)->slice(3)->every(fn (array $row): bool => $row['state'] === 'missing' && $row['detail'] === 'Llega al cerrar la evaluación' && $row['href'] === null)));
    $this->get(route('tenant.nom035.inspection', [$this->tenant, $this->center->id]))
        ->assertInertia(fn (Assert $page) => $page->where('ready', fn ($rows): bool => ! collect($rows)->contains('numeral', '7.1 y 7.9')));
});

it('asks to evaluate again an overdue evaluation that closed with no answers, as any overdue one', function (): void {
    $this->closed->update(['closed_at' => '2024-11-02 18:00:00']);
    foreach (range(1, 10) as $ignored) {
        ParticipantInstrument::factory()->create(['participant_id' => Participant::factory()->create(['campaign_id' => $this->closed->id])->id, 'instrument' => 'nom035.guide-ii']);
    }
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('rows.1.state', 'missing')
        ->where('rows.1.detail', fn (string $detail): bool => str_starts_with($detail, 'Venció el ')));
});

// R2-nom035-01: who has not answered the Guía I stays visible after closing, amber while it is under everyone.
it('keeps who has not answered the Guía I visible after closing, in amber below everyone', function (int $answered, int $invited, string $state): void {
    foreach (range(1, $invited) as $index) {
        ParticipantInstrument::factory()->create([
            'participant_id' => Participant::factory()->create(['campaign_id' => $this->closed->id])->id,
            'instrument' => 'nom035.guide-i',
            ...($index <= $answered ? ['status' => InstrumentStatus::Completed, 'completed_at' => now()] : []),
        ]);
    }
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('rows.2.state', $state)
        ->where('rows.2.detail', "Guía I: {$answered} de {$invited}"));
})->with([
    'a part' => [11, 20, 'partial'],
    'everyone' => [20, 20, 'done'],
]);

it('puts first the people who wait to be channeled, only for whoever may see the Guía I', function (TenantRole $role, string $state, string $detail, int $urgencies): void {
    TraumaScreening::factory()->count(2)->create(['campaign_id' => $this->closed->id, 'requires_clinical_assessment' => true]);
    $this->actingAs(memberOf($this->tenant, $role));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('rows.2.state', $state)
        ->where('rows.2.detail', $detail)
        ->has('urgencies', $urgencies));
})->with([
    'HR' => [TenantRole::Hr, 'missing', '2 personas esperan valoración clínica', 1],
    // C-28: the viewer does not see the list, not even counted; the stage reads as done, as in the panel, and says why.
    'a viewer' => [TenantRole::Viewer, 'done', 'Solo lo ve quien puede ver la Guía I', 0],
]);

it('says how many people wait and opens the list where they are channeled', function (): void {
    TraumaScreening::factory()->count(2)->create(['campaign_id' => $this->closed->id, 'requires_clinical_assessment' => true]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Owner));

    nom035Route()->assertInertia(fn (Assert $page) => $page->where('rows.2', [
        'numeral' => '5.5 y 5.8 c',
        'title' => 'Quien lo requiere según la Guía I, canalizado',
        'detail' => '2 personas esperan valoración clínica',
        'state' => 'missing',
        'stage' => 3,
        'href' => route('tenant.campaigns.screenings', [$this->tenant, $this->closed->id]),
        'action' => 'Canalizar',
    ]));
});

// N35-2: whoever no longer works for the company does not wait to be channeled.
it('does not count who left the company among those who wait to be channeled', function (): void {
    $people = TraumaScreening::factory()->count(2)->create(['campaign_id' => $this->closed->id, 'requires_clinical_assessment' => true]);
    Employee::query()->whereKey($people[0]->employee_id)->update(['deactivated_at' => now()]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('rows.2.detail', '1 persona espera valoración clínica')
        ->where('urgencies.0.title', '1 persona espera valoración clínica'));
});

// N35-2 (num. 5.5): who waits to be channeled is counted from every campaign of the center that applied the Guía I, of any kind
// and age (a Guía I by event, the evaluation that runs, an earlier one), not only from its latest closed evaluation.
it('counts who waits to be channeled in every campaign of the center that applied the Guía I', function (string $case): void {
    $campaign = match ($case) {
        'a Guía I by event closed long ago' => Campaign::factory()->trauma()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'launched_at' => '2026-11-03 15:00:00', 'closed_at' => '2026-11-03 18:00:00']),
        'the evaluation that runs' => Campaign::factory()->active()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]),
        'an earlier evaluation' => Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'launched_at' => '2024-09-01 15:00:00', 'closed_at' => '2024-10-01 18:00:00']),
    };
    TraumaScreening::factory()->count(2)->create(['campaign_id' => $campaign->id, 'requires_clinical_assessment' => true]);
    Carbon::setTestNow('2027-01-15 18:00:00');
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('route.done.2', false)
        ->where('rows.2.state', 'missing')
        ->where('rows.2.detail', '2 personas esperan valoración clínica')
        ->where('rows.2.href', route('tenant.campaigns.screenings', [$this->tenant, $campaign->id]))
        ->where('urgencies.0.href', route('tenant.campaigns.screenings', ['tenant' => $this->tenant, 'campaign' => $campaign->id], false)));
    $this->get(route('tenant.nom035.dossier', [$this->tenant, $this->center->id]))
        ->assertInertia(fn (Assert $page) => $page->where('rows.2.fact', null));
})->with(['a Guía I by event closed long ago', 'the evaluation that runs', 'an earlier evaluation']);

it('adds up who waits in each campaign, and leaves out the campaigns of another center', function (): void {
    $event = Campaign::factory()->trauma()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    TraumaScreening::factory()->create(['campaign_id' => $this->closed->id, 'requires_clinical_assessment' => true]);
    TraumaScreening::factory()->create(['campaign_id' => $event->id, 'requires_clinical_assessment' => true]);
    $elsewhere = Campaign::factory()->trauma()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id]);
    TraumaScreening::factory()->count(3)->create(['campaign_id' => $elsewhere->id, 'requires_clinical_assessment' => true]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('rows.2.detail', '2 personas esperan valoración clínica')
        ->has('urgencies', 2));
});

it('says who waits to be channeled in a center never evaluated, with the way to channel them', function (): void {
    $new = WorkCenter::factory()->for($this->tenant)->create();
    staffOf($this->tenant, $new, 20);
    $event = Campaign::factory()->trauma()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $new->id]);
    TraumaScreening::factory()->create(['campaign_id' => $event->id, 'requires_clinical_assessment' => true]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route($new)->assertInertia(fn (Assert $page) => $page
        ->where('rows.2.state', 'missing')
        ->where('rows.2.detail', '1 persona espera valoración clínica')
        ->where('rows.2.href', route('tenant.campaigns.screenings', [$this->tenant, $event->id]))
        ->where('rows.2.action', 'Canalizar'));
});

it('reads the Programa where it stands, and the stages met with the way to see them', function (): void {
    DocumentCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    ResultPublication::factory()->create(['tenant_id' => $this->tenant->id, 'campaign_id' => $this->closed->id]);
    PageLink::factory()->create(['tenant_id' => $this->tenant->id]);
    ReportDetails::factory()->create(['tenant_id' => $this->tenant->id, 'campaign_id' => $this->closed->id]);
    Program::factory()->create(['tenant_id' => $this->tenant->id, 'campaign_id' => $this->closed->id]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        // R2-nom035-03: published, but nobody confirmed it: it says so, amber, and is not shown as met.
        ->where('rows.0.state', 'partial')
        ->where('rows.0.detail', 'Publicada · 0 de 30 la leyeron')
        ->where('rows.0.action', 'Ver')
        ->where('rows.0.href', route('tenant.disclosure.policy', $this->tenant))
        ->where('rows.3.state', 'done')
        ->where('rows.4', [
            'numeral' => '8.3 a 8.5',
            'title' => 'Programa de intervención con acciones, responsables y fechas',
            'detail' => 'Aún no tiene acciones',
            'state' => 'missing',
            'stage' => 5,
            'href' => route('tenant.campaigns.program', [$this->tenant, $this->closed->id]),
            'action' => 'Armar el programa',
        ])
        ->where('rows.5.state', 'done'));
});

it('does not read 7.8 as done while the published results are not in front of the people (C-52)', function (): void {
    ResultPublication::factory()->create(['tenant_id' => $this->tenant->id, 'campaign_id' => $this->closed->id]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page->where('rows.3.state', 'missing'));

    PageLink::factory()->create(['tenant_id' => $this->tenant->id]);
    nom035Route()->assertInertia(fn (Assert $page) => $page->where('rows.3.state', 'done'));
});

// H-02: published results that nobody can reach say what is missing (the people's page or a physical means), not «Aún no compartes».
it('says to turn on the page of the people when the results are published but nobody can see them', function (): void {
    ResultPublication::factory()->create(['tenant_id' => $this->tenant->id, 'campaign_id' => $this->closed->id]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('rows.3.state', 'missing')
        ->where('rows.3.detail', 'Ya publicaste los resultados, pero las personas aún no pueden verlos: activa su página o registra un medio físico')
        ->where('rows.3.href', route('tenant.disclosure.page', $this->tenant))
        ->where('rows.3.action', 'Activar la página de las personas'));
});

it('waits for the evaluation before what follows it, and asks a small center only for the Guía I', function (): void {
    $small = WorkCenter::factory()->for($this->tenant)->create();
    staffOf($this->tenant, $small, 15);
    $new = WorkCenter::factory()->for($this->tenant)->create();
    staffOf($this->tenant, $new, 20);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route($new)->assertInertia(fn (Assert $page) => $page
        ->where('evaluation', null)
        ->where('rows.1.state', 'missing')
        ->where('rows.1.detail', 'El centro no se ha evaluado')
        ->where('rows.1.href', route('tenant.campaigns.index', $this->tenant))
        ->where('rows.1.action', 'Evaluar')
        ->where('rows', fn ($rows): bool => collect($rows)->slice(2)->every(fn (array $row): bool => $row['state'] === 'missing' && $row['detail'] === 'Llega al cerrar la evaluación' && $row['href'] === null)));
    // Num. 2 a: up to 15 people, the Guía I only; there is nothing to share, no Programa and no report to write.
    nom035Route($small)->assertInertia(fn (Assert $page) => $page
        ->where('rows', fn ($rows): bool => collect($rows)->slice(3)->every(fn (array $row): bool => $row['state'] === 'not_applicable' && $row['detail'] === 'No aplica: hasta 15 personas solo contestan la Guía I')));
});

// N35-1 (criterio C-58): the evaluation in force applied the guides of a smaller center. Not met, in amber, until the guide the
// center owes today is applied; what follows it waits for that evaluation, and nothing says the results ask for no Programa.
it('does not take as in force an evaluation that missed the guide the center owes since it grew', function (int $people, array $applied, string $guide): void {
    $grown = WorkCenter::factory()->for($this->tenant)->create();
    staffOf($this->tenant, $grown, $people);
    Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $grown->id, 'instruments' => $applied, 'closed_at' => '2026-11-02 18:00:00']);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route($grown)->assertInertia(fn (Assert $page) => $page
        ->where('route.done', [false, false, true, false, false, false])
        ->where('route.status', 'define tu política de prevención')
        ->where('rows.1', [
            'numeral' => '7.1 y 7.9',
            'title' => 'Evaluación de los factores de riesgo, vigente',
            'detail' => "Tu centro creció: hoy le toca la Guía {$guide}",
            'state' => 'partial',
            'stage' => 2,
            'href' => route('tenant.campaigns.index', $this->tenant),
            'action' => 'Evaluar',
        ])
        ->where('rows', fn ($rows): bool => collect($rows)->slice(3)->every(fn (array $row): bool => $row['state'] === 'missing' && $row['detail'] === 'Llega al cerrar la evaluación' && $row['href'] === null)));
    $this->get(route('tenant.nom035.inspection', [$this->tenant, $grown->id]))
        ->assertInertia(fn (Assert $page) => $page->where('ready', fn ($rows): bool => collect($rows)->pluck('numeral')->all() === ['5.5 y 5.8 c']));
})->with([
    'from 15 to 16' => [16, ['nom035.guide-i'], 'II'],
    'from 50 to 51' => [51, ['nom035.guide-i', 'nom035.guide-ii'], 'III'],
]);

it('asks to evaluate again a center that grew when its evaluation is overdue anyway', function (): void {
    $grown = WorkCenter::factory()->for($this->tenant)->create();
    staffOf($this->tenant, $grown, 16);
    Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $grown->id, 'instruments' => ['nom035.guide-i'], 'closed_at' => '2024-11-02 18:00:00']);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route($grown)->assertInertia(fn (Assert $page) => $page
        ->where('rows.1.state', 'missing')
        ->where('rows.1.detail', fn (string $detail): bool => str_starts_with($detail, 'Venció el ')));
});

it('keeps in force the evaluation of a center whose size still asks for the guides it applied', function (int $people, array $applied): void {
    $same = WorkCenter::factory()->for($this->tenant)->create();
    staffOf($this->tenant, $same, $people);
    Campaign::factory()->closed()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $same->id, 'instruments' => $applied, 'closed_at' => '2026-11-02 18:00:00']);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route($same)->assertInertia(fn (Assert $page) => $page
        ->where('route.done.1', true)
        ->where('rows.1.state', 'done')
        ->where('rows.1.detail', fn (string $detail): bool => str_starts_with($detail, 'Cerrada el 2 nov 2026')));
})->with([
    'fifteen with the Guía I' => [15, ['nom035.guide-i']],
    'fifty with the Guía II' => [50, ['nom035.guide-i', 'nom035.guide-ii']],
    'fifty-one with the Guía III' => [51, ['nom035.guide-i', 'nom035.guide-iii']],
    'forty after the Guía III' => [40, ['nom035.guide-i', 'nom035.guide-iii']],
]);

it('shows the viewer the stages without a way into them', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    nom035Route()->assertInertia(fn (Assert $page) => $page
        ->where('rows', fn ($rows): bool => collect($rows)->every(fn (array $row): bool => $row['href'] === null && $row['action'] === null)));
});

it('reads the page in a fixed number of queries', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));
    nom035Route()->assertOk();

    // +2 (N35-2): the campaigns of the center that applied the Guía I, and who answered them.
    $this->expectsDatabaseQueryCount(29);
    nom035Route()->assertOk();
});

// Board V3-Inspeccion for NOM-035: what the center can show and what is missing, from the same requirements as its route.
it('splits what an inspector would ask for into what the center can show and what is missing', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    $this->get(route('tenant.nom035.inspection', [$this->tenant, $this->center->id]))
        ->assertInertia(fn (Assert $page) => $page->component('tenancy/nom035-inspection')
            ->where('workCenter', ['id' => $this->center->id, 'name' => 'Oficina'])
            // The Programa does not apply: nothing reached Medio.
            ->where('applicable', 5)
            ->where('ready', fn ($rows): bool => collect($rows)->pluck('numeral')->all() === ['7.1 y 7.9', '5.5 y 5.8 c'])
            ->where('missing', fn ($rows): bool => collect($rows)->pluck('numeral')->all() === ['5.1', '7.8', '7.7'])
            ->missing('missing.0.stage')
            ->where('dossierHref', route('tenant.nom035.dossier', [$this->tenant, $this->center->id])));
});

it('gives the viewer the inspection without the dossier, and answers 404 for a center of another company', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    $this->get(route('tenant.nom035.inspection', [$this->tenant, $this->center->id]))
        ->assertInertia(fn (Assert $page) => $page->where('dossierHref', null));
    $this->get(route('tenant.nom035.inspection', [$this->tenant, WorkCenter::factory()->create()->id]))->assertNotFound();
    $this->get(route('tenant.nom035.inspection', [$this->tenant, WorkCenter::factory()->for($this->tenant)->archived()->create()->id]))->assertNotFound();
});

it('opens the NOM-035 route from the route of a center, the panel\'s way in', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    $this->get(route('tenant.work-centers.route', [$this->tenant, $this->center->id, 'nom035']))
        ->assertRedirect(route('tenant.nom035.route', [$this->tenant, $this->center->id]));
    nom035Route(WorkCenter::factory()->create())->assertNotFound();
    $this->get("/admin/acme/campaigns/centers/{$this->center->id}x/route")->assertNotFound();
});

it('counts the policy as met once everyone confirmed it', function (): void {
    $small = WorkCenter::factory()->for($this->tenant)->create();
    $person = staffOf($this->tenant, $small, 1)->firstOrFail();
    $link = DocumentCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $small->id]);
    Database\Factories\Disclosure\AcknowledgmentFactory::new()->portal()->create(['tenant_id' => $this->tenant->id, 'document_id' => $link->document_id, 'employee_id' => $person->id]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr));

    nom035Route($small)->assertInertia(fn (Assert $page) => $page->where('rows.0.state', 'done')->where('rows.0.detail', null));
});
