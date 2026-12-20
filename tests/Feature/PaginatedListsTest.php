<?php

declare(strict_types=1);

use App\Modules\Assistant\Models\ConversationParticipant;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Demos\Models\DemoRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Every list of records reaches its page as a Laravel paginator, never as a whole array (CLAUDE.md, «Listas»).
 * tests/Unit/PaginatedListsTest.php makes each page that takes a Paginated prop appear here.
 */

/** The keys of a LengthAwarePaginator as Inertia sends it. */
const PAGINATOR_KEYS = ['data', 'current_page', 'last_page', 'per_page', 'total', 'prev_page_url', 'next_page_url', 'links'];

/** A company with an owner signed in, a work center with people and a launched evaluation of it. */
function listsCompany(): array
{
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    test()->actingAs(memberOf($tenant, TenantRole::Owner));
    $plant = WorkCenter::factory()->for($tenant)->create();
    staffOf($tenant, $plant, 3);
    $campaign = Campaign::factory()->active()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

    return [$tenant, $plant, $campaign];
}

it('sends each list of records as a paginator', function (string $component, Closure $url, array $lists): void {
    $this->get($url())->assertOk()->assertInertia(function (Assert $page) use ($component, $lists): void {
        $page->component($component);

        foreach ($lists as $prop) {
            $page->has($prop, fn (Assert $list) => $list->hasAll(PAGINATOR_KEYS)->etc());
        }
    });
})->with([
    'Humi' => ['assistant/index', function () {
        [$tenant] = listsCompany();
        assistantConversation(ConversationParticipant::factory()->for(auth()->user())->create(['tenant_id' => $tenant->id]));

        return route('tenant.assistant.index', $tenant);
    }, ['conversations']],
    'the panel' => ['dashboard', fn () => route('tenant.dashboard', listsCompany()[0]), ['centers']],
    // Sin búsqueda de texto: pocas filas, por nombre, solo para ver qué registro patronal usa cada centro.
    'Datos legales' => ['tenancy/legal', fn () => route('tenant.legal.edit', listsCompany()[0]), ['centers']],
    // Sin búsqueda de texto: se filtra por herramienta; las filas vienen de varias fuentes.
    'Pendientes' => ['tenancy/pending', function () {
        tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-28')]));

        return route('tenant.pending.index', listsCompany()[0]);
    }, ['items']],
    'the first-time setup' => ['tenancy/onboarding', fn () => route('tenant.work-centers.onboarding', listsCompany()[0]), ['centers']],
    'NOM-035' => ['campaigns/index', fn () => route('tenant.campaigns.index', listsCompany()[0]), ['events', 'closed', 'workCenters']],
    'an evaluation' => ['campaigns/show', function () {
        [$tenant, , $campaign] = listsCompany();

        return route('tenant.campaigns.show', [$tenant, $campaign->id]);
    }, ['people']],
    'a sampled draft' => ['campaigns/show', function () {
        [$tenant] = listsCompany();
        $large = WorkCenter::factory()->for($tenant)->create();
        staffOf($tenant, $large, 60);
        test()->post(route('tenant.campaigns.store', $tenant), ['work_center_id' => $large->id, 'population' => 'sample']);

        return route('tenant.campaigns.show', [$tenant, Campaign::query()->withoutGlobalScopes()->where('status', 'draft')->sole()->id]);
    }, ['sample']],
    'Guía I by event' => ['campaigns/trauma', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.campaigns.trauma.create', [$tenant, 'work_center' => $plant->id]);
    }, ['people']],
    'Guía I channeling list' => ['results/screenings', function () {
        [$tenant, , $campaign] = listsCompany();

        return route('tenant.campaigns.screenings', [$tenant, $campaign->id]);
    }, ['people']],
    'the 7.7 report and its links' => ['results/report', function () {
        [$tenant, $plant] = listsCompany();
        $closed = Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

        return route('tenant.campaigns.report', [$tenant, $closed->id]);
    }, ['shares']],
    'the Programas de intervención' => ['interventions/index', fn () => route('tenant.interventions.index', listsCompany()[0]), ['evaluations']],
    'a Programa de intervención' => ['interventions/show', function () {
        [$tenant] = listsCompany();
        $closed = closedEvaluationWith($tenant, nom035Answers('nom035.guide-ii', 'always'));
        workIn($tenant);
        resolve(App\Modules\Interventions\Actions\CreateProgram::class)->handle($closed->id, null);

        return route('tenant.campaigns.program', [$tenant, $closed->id]);
    }, ['actions']],
    'Ley Silla centers' => ['seating/index', function () {
        [$tenant] = listsCompany();

        return route('tenant.seating.index', $tenant);
    }, ['centers']],
    'Ley Silla positions of a center' => ['seating/center', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.seating.center', [$tenant, $plant->id]);
    }, ['positions']],
    'Ley Silla documents of a center' => ['seating/documents', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.seating.documents.index', [$tenant, $plant->id]);
    }, ['documents']],
    'Ley Silla plan of a center' => ['seating/plan', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.seating.plan', [$tenant, $plant->id]);
    }, ['measures', 'agreements']],
    'the people\'s access: the people with their keys and invitations' => ['worker-access/access', fn () => route('tenant.worker-access.index', listsCompany()[0]), ['people']],
    'time clock correction requests' => ['attendance/corrections', fn () => route('tenant.attendance.corrections.index', listsCompany()[0]), ['requests']],
    'time clock offline marks' => ['attendance/corrections', fn () => route('tenant.attendance.corrections.index', [listsCompany()[0], 'status' => 'offline']), ['offlineMarks']],
    'time clock offline marks not accepted' => ['attendance/corrections', fn () => route('tenant.attendance.corrections.index', [listsCompany()[0], 'status' => 'not_accepted']), ['offlineMarks']],
    'time clock overview: the people of a week' => ['attendance/index', fn () => route('tenant.attendance.index', listsCompany()[0]), ['people']],
    'time clock centers: their zones and screens' => ['attendance/centers', fn () => route('tenant.attendance.centers', listsCompany()[0]), ['centers']],
    'time clock center: its zones and its QR screens' => ['attendance/center', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.attendance.center', [$tenant, $plant->id]);
    }, ['zones', 'kiosks']],
    'time clock overtime: the days to authorize' => ['attendance/overtime', fn () => route('tenant.attendance.overtime.index', listsCompany()[0]), ['days']],
    'time clock schedules: the people with their agreed schedules' => ['attendance/schedules', fn () => route('tenant.attendance.schedules.index', listsCompany()[0]), ['people']],
    'time clock person: their requests to correct the record' => ['attendance/person', function () {
        [$tenant, $plant] = listsCompany();
        workIn($tenant);

        return route('tenant.attendance.people.show', [$tenant, Employee::query()->where('work_center_id', $plant->id)->firstOrFail()->id]);
    }, ['corrections']],
    'time clock report for the authority: the people of a center\'s period with their days' => ['attendance/report', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.attendance.report', [$tenant, 'center' => $plant->id]);
    }, ['people']],
    'Ley Silla seat reports of a center' => ['seating/reports', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.seating.reports.index', [$tenant, $plant->id]);
    }, ['reports']],
    'Ley Silla assessments of a center' => ['seating/assessments', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.seating.assessments.index', [$tenant, $plant->id]);
    }, ['people']],
    'Ley Silla seats of a center' => ['seating/seats', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.seating.seats.index', [$tenant, $plant->id]);
    }, ['seats']],
    'Ley Silla people of a position' => ['seating/position', function () {
        [$tenant, $plant] = listsCompany();
        $position = App\Modules\Seating\Models\StandingPosition::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

        return route('tenant.seating.positions.show', [$tenant, $position->id]);
    }, ['people']],
    'NOM-037 centers' => ['telework/index', function () {
        [$tenant] = listsCompany();

        return route('tenant.telework.index', $tenant);
    }, ['centers']],
    'NOM-037 roster of a center' => ['telework/center', function () {
        [$tenant, $plant] = listsCompany();

        return route('tenant.telework.center', [$tenant, $plant->id]);
    }, ['people']],
    'checklists to review' => ['telework/reviews', function () {
        [$tenant, $plant] = listsCompany();
        App\Modules\Telework\Models\CommitteeAssignment::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'user_id' => auth()->id()]);

        return route('tenant.telework.reviews.index', [$tenant, $plant->id]);
    }, ['applications']],
    'NOM-037 documents' => ['telework/documents', function () {
        [$tenant] = listsCompany();

        return route('tenant.telework.documents.index', $tenant);
    }, ['documents']],
    'NOM-037 acknowledgements' => ['telework/acknowledgements', function () {
        [$tenant] = listsCompany();
        $document = App\Modules\Telework\Models\TeleworkDocument::factory()->create(['tenant_id' => $tenant->id]);

        return route('tenant.telework.documents.acknowledgements.index', [$tenant, $document->id]);
    }, ['people']],
    'NOM-037 trainings and who is due' => ['telework/trainings', function () {
        [$tenant] = listsCompany();

        return route('tenant.telework.trainings.index', $tenant);
    }, ['trainings', 'people']],
    'NOM-037 notices to review' => ['telework/notices', function () {
        [$tenant] = listsCompany();
        Database\Factories\Telework\WorkerNoticeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('tenant.telework.notices.index', $tenant);
    }, ['notices']],
    'complaints assigned to a handler' => ['complaints/index', function () {
        [$tenant] = listsCompany();
        $channel = App\Modules\Complaints\Models\ComplaintChannel::factory()->forTenant($tenant->id)->active()->create();
        $complaint = App\Modules\Complaints\Models\Complaint::factory()->create(['tenant_id' => $tenant->id, 'channel_id' => $channel->id]);
        App\Modules\Complaints\Models\ComplaintAssignment::factory()->create(['tenant_id' => $tenant->id, 'complaint_id' => $complaint->id, 'user_id' => auth()->id()]);

        return route('tenant.complaints.index', $tenant);
    }, ['cases']],
    'a complaint\'s thread' => ['complaints/show', function () {
        [$tenant] = listsCompany();
        $channel = App\Modules\Complaints\Models\ComplaintChannel::factory()->forTenant($tenant->id)->active()->create();
        $complaint = App\Modules\Complaints\Models\Complaint::factory()->create(['tenant_id' => $tenant->id, 'channel_id' => $channel->id]);
        App\Modules\Complaints\Models\ComplaintAssignment::factory()->create(['tenant_id' => $tenant->id, 'complaint_id' => $complaint->id, 'user_id' => auth()->id()]);

        return route('tenant.complaints.cases.show', [$tenant, $complaint->id]);
    }, ['conversation', 'notes', 'log']],
    'notices a person sent' => ['telework/portal-notices', function () {
        [$tenant] = listsCompany();
        $employee = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);
        $teleworker = Database\Factories\Telework\TeleworkerFactory::new()->active()->create(['tenant_id' => $tenant->id, 'employee_id' => $employee->id]);
        Database\Factories\Telework\WorkerNoticeFactory::new()->create(['tenant_id' => $tenant->id, 'teleworker_id' => $teleworker->id]);

        return route('portal.notices.show', asPerson($employee->id));
    }, ['notices']],
    'my team in the portal' => ['organization/portal-team', function () {
        [$tenant] = listsCompany();
        $employee = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('portal.team.show', asPerson($employee->id));
    }, ['peers', 'reports']],
    'my vacations in the portal' => ['leave/portal', function () {
        [$tenant] = listsCompany();
        Database\Factories\Leave\LeaveSettingFactory::new()->create(['tenant_id' => $tenant->id]);
        $employee = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('portal.vacations.show', asPerson($employee->id));
    }, ['requests']],
    'the requests a manager answers in the portal' => ['leave/portal-team', function () {
        [$tenant] = listsCompany();
        Database\Factories\Leave\LeaveSettingFactory::new()->create(['tenant_id' => $tenant->id]);
        $employee = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('portal.vacations.team.show', asPerson($employee->id));
    }, ['requests']],
    'my expenses in the portal' => ['expenses/portal', function () {
        [$tenant] = listsCompany();
        $employee = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);
        Database\Factories\Expenses\ExpenseCenterFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $employee->work_center_id]);

        return route('portal.expenses.show', asPerson($employee->id));
    }, ['requests']],
    'the expenses a manager answers in the portal' => ['expenses/portal-team', function () {
        [$tenant] = listsCompany();
        $employee = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('portal.expenses.team.show', asPerson($employee->id));
    }, ['requests']],
    'Clima' => ['engagement/index', fn () => route('tenant.climate.index', listsCompany()[0]), ['surveys']],
    'a draft of Clima' => ['engagement/show', function () {
        [$tenant] = listsCompany();
        $survey = App\Modules\Engagement\Models\Survey::factory()->create(['tenant_id' => $tenant->id]);

        return route('tenant.climate.show', [$tenant, $survey]);
    }, ['unreachable']],
    'Pulso' => ['engagement/index', fn () => route('tenant.pulse.index', listsCompany()[0]), ['surveys']],
    'the vacations overview' => ['leave/index', fn () => route('tenant.vacations.index', listsCompany()[0]), ['people']],
    'the vacations balances' => ['leave/balances', fn () => route('tenant.vacations.balances.index', listsCompany()[0]), ['people']],
    'the vacations record of a person' => ['leave/employee', function () {
        [$tenant] = listsCompany();
        $person = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('tenant.vacations.employees.show', [$tenant, $person]);
    }, ['entries', 'requests']],
    'the vacations policies' => ['leave/policies', fn () => route('tenant.vacations.policies.index', listsCompany()[0]), ['policies']],
    'the vacations settings' => ['leave/settings', fn () => route('tenant.vacations.settings.show', listsCompany()[0]), ['types', 'holidays']],
    'the expenses dashboard' => ['expenses/index', fn () => route('tenant.expenses.index', listsCompany()[0]), ['lines']],
    'the expenses requests' => ['expenses/requests', fn () => route('tenant.expenses.requests.index', listsCompany()[0]), ['requests']],
    'the expenses settings' => ['expenses/settings', fn () => route('tenant.expenses.settings.show', listsCompany()[0]), ['centers', 'approvers']],
    'the expenses catalogs' => ['expenses/catalogs', fn () => route('tenant.expenses.catalogs.show', listsCompany()[0]), ['categories', 'projects']],
    'the expenses policies' => ['expenses/policies', fn () => route('tenant.expenses.policies.index', listsCompany()[0]), ['policies']],
    'the vacancies' => ['recruitment/vacancies', fn () => route('tenant.recruitment.vacancies.index', listsCompany()[0]), ['vacancies']],
    'the offers' => ['recruitment/offers', fn () => route('tenant.recruitment.offers.index', listsCompany()[0]), ['offers']],
    'the ARCO requests of the candidates' => ['recruitment/privacy', fn () => route('tenant.recruitment.privacy.index', listsCompany()[0]), ['requests']],
    'the requisitions' => ['recruitment/requisitions', fn () => route('tenant.recruitment.requisitions.index', [listsCompany()[0], 'tab' => 'all']), ['requisitions']],
    'the recruitment catalogs' => ['recruitment/settings', fn () => route('tenant.recruitment.settings.show', [listsCompany()[0], 'tab' => 'catalogs']), ['reasons', 'sources']],
    'the onboardings' => ['onboarding/index', fn () => route('tenant.onboarding.index', listsCompany()[0]), ['files']],
    'the catalog of onboarding documents' => ['onboarding/settings', fn () => route('tenant.onboarding.settings.show', listsCompany()[0]), ['requirements']],
    'the public careers page' => ['recruitment/public/careers', fn () => route('careers.index', listsCompany()[0]->slug), ['vacancies']],
    'the hiring managers' => ['recruitment/settings', fn () => route('tenant.recruitment.settings.show', [listsCompany()[0], 'tab' => 'hiring']), ['hiringManagers']],
    'the start of «Contratación» in the portal' => ['recruitment/portal/hiring', function () {
        [$tenant] = listsCompany();
        workIn($tenant);
        $boss = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);
        App\Modules\Recruitment\Models\HiringManager::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $boss->id]);

        return route('portal.hiring.show', asPerson($boss->id));
    }, ['vacancies', 'requisitions']],
    'the candidates of a vacancy in the portal' => ['recruitment/portal/vacancy', function () {
        [$tenant] = listsCompany();
        workIn($tenant);
        $boss = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);
        App\Modules\Recruitment\Models\HiringManager::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $boss->id]);
        $vacancy = App\Modules\Recruitment\Models\Vacancy::factory()->create(['tenant_id' => $tenant->id, 'hiring_manager_employee_id' => $boss->id]);

        return route('portal.hiring.vacancies.show', [asPerson($boss->id), $vacancy->id]);
    }, ['candidates']],
    'the internal vacancies in the portal' => ['recruitment/portal/internal-vacancies', function () {
        [$tenant] = listsCompany();
        workIn($tenant);
        $person = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('portal.internal-jobs.index', asPerson($person->id));
    }, ['vacancies']],
    'the internal vacancies and own applications in the portal' => ['recruitment/portal/internal-vacancies', function () {
        [$tenant] = listsCompany();
        workIn($tenant);
        $person = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('portal.internal-jobs.mine', asPerson($person->id));
    }, ['vacancies']],
    'the centers of the careers page' => ['recruitment/settings', fn () => route('tenant.recruitment.settings.show', [listsCompany()[0], 'tab' => 'careers']), ['careersLocations']],
    'the vacations calendar' => ['leave/calendar', fn () => route('tenant.vacations.calendar', listsCompany()[0]), ['people']],
    'the vacations calendar with everybody' => ['leave/calendar', fn () => route('tenant.vacations.calendar', [listsCompany()[0], 'with_absence' => '0']), ['people']],
    'the vacations requests queue' => ['leave/requests', fn () => route('tenant.vacations.requests.index', listsCompany()[0]), ['requests']],
    'the disclosure board' => ['disclosure/index', fn () => route('tenant.disclosure.index', listsCompany()[0]), ['centers']],
    'the policy and its history' => ['disclosure/policy', fn () => route('tenant.disclosure.policy', listsCompany()[0]), ['history']],
    'the results for the people' => ['disclosure/results', function () {
        [$tenant, $plant] = listsCompany();
        Campaign::factory()->closed()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

        return route('tenant.disclosure.results', $tenant);
    }, ['evaluations']],
    'the policy acknowledgments' => ['disclosure/dissemination', function () {
        [$tenant] = listsCompany();
        $policy = App\Modules\Disclosure\Models\Document::factory()->published()->policy()->create(['tenant_id' => $tenant->id]);

        return route('tenant.disclosure.dissemination', $tenant);
    }, ['people', 'records', 'centers']],
    'the public page of the workers' => ['disclosure-public/centers', function () {
        [$tenant] = listsCompany();
        WorkCenter::factory()->for($tenant)->create();
        workIn($tenant);

        return route('workers.show', (string) resolve(App\Modules\Disclosure\Actions\IssuePageLink::class)->handle(auth()->id() ?? 0)->token());
    }, ['centers']],
    'employees' => ['organization/employees', fn () => route('tenant.employees.index', listsCompany()[0]), ['employees']],
    'signup links' => ['organization/signup-links', function () {
        [$tenant, $plant] = listsCompany();
        App\Modules\Organization\Models\SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);

        return route('tenant.employees.signup-links.index', $tenant);
    }, ['links']],
    'signup requests' => ['organization/signup-requests', function () {
        [$tenant, $plant] = listsCompany();
        $link = App\Modules\Organization\Models\SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id]);
        App\Modules\Organization\Models\SignupRequest::factory()->create(['tenant_id' => $tenant->id, 'signup_link_id' => $link->id, 'work_center_id' => $plant->id]);

        return route('tenant.employees.signup-requests.index', $tenant);
    }, ['requests']],
    'org chart' => ['organization/org-chart', function () {
        [$tenant] = listsCompany();
        $boss = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);
        Database\Factories\Organization\EmployeeFactory::new()->reportingTo($boss)->create();

        return route('tenant.org-chart.index', [$tenant, 'focus' => $boss->id]);
    }, ['roots', 'focus.children']],
    'org chart data quality' => ['organization/org-chart-quality', fn () => route('tenant.org-chart.quality', [listsCompany()[0], 'issue' => 'no_manager']), ['people']],
    'the managers of a climate survey' => ['engagement/managers', function () {
        [$tenant] = listsCompany();
        workIn($tenant);
        $boss = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);

        return route('tenant.climate.managers', [$tenant, climateManagerSurvey($tenant, [$boss->id => [5, 4]])]);
    }, ['managers']],
    'the comments about the company' => ['engagement/comments', function () {
        [$tenant] = listsCompany();
        workIn($tenant);
        $survey = App\Modules\Engagement\Models\Survey::factory()->closed()->create(['tenant_id' => $tenant->id]);
        App\Modules\Engagement\Models\Comment::factory()->count(11)->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'item_key' => 'open.best']);

        return route('tenant.climate.comments', [$tenant, $survey]);
    }, ['comments']],
    'the feedback of a manager' => ['engagement/manager', function () {
        [$tenant] = listsCompany();
        workIn($tenant);
        $boss = Database\Factories\Organization\EmployeeFactory::new()->create(['tenant_id' => $tenant->id]);
        $survey = climateManagerSurvey($tenant, [$boss->id => [5, 4]]);
        foreach (range(1, 11) as $i) {
            App\Modules\Engagement\Models\Comment::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'item_key' => 'manager.keep', 'comment_group_id' => $boss->id]);
        }

        return route('tenant.climate.managers.show', [$tenant, $survey, $boss->id]);
    }, ['comments']],
    'benefits' => ['compensation/benefits', fn () => route('tenant.compensation.benefits.index', listsCompany()[0]), ['benefits']],
    'tabulator' => ['compensation/tabulator', fn () => route('tenant.compensation.tabulator.index', listsCompany()[0]), ['grades']],
    'salary overrides' => ['compensation/overrides', fn () => route('tenant.compensation.overrides.index', listsCompany()[0]), ['people']],
    'compensation start' => ['compensation/index', fn () => route('tenant.compensation.index', listsCompany()[0]), ['scenarios']],
    'scenarios' => ['compensation/scenarios', fn () => route('tenant.compensation.scenarios.index', listsCompany()[0]), ['scenarios']],
    'users' => ['tenancy/members', fn () => route('tenant.members.index', listsCompany()[0]), ['members', 'invitations']],
    'roles' => ['tenancy/roles', fn () => route('tenant.roles.index', listsCompany()[0]), ['roles']],
    'work centers' => ['tenancy/work-centers', fn () => route('tenant.work-centers.index', listsCompany()[0]), ['workCenters']],
    'companies' => ['tenancy/companies', function () {
        $user = App\Models\User::factory()->create();
        App\Modules\Tenancy\Models\TenantMembership::factory()->for(Tenant::factory()->create())->for($user)->create();
        App\Modules\Tenancy\Models\TenantMembership::factory()->for(Tenant::factory()->create())->for($user)->create();
        test()->actingAs($user);

        return route('dashboard');
    }, ['companies']],
    'companies console' => ['tenancy/index', function () {
        signInAsSuperadmin();

        return route('companies.index');
    }, ['tenants']],
    'billing accounts' => ['billing/accounts', function () {
        App\Modules\Billing\Models\BillingAccount::factory()->create();
        signInAsSuperadmin();

        return route('billing.accounts.index');
    }, ['accounts']],
    'the catalog and the negotiated prices' => ['billing/plans', function () {
        App\Modules\Billing\Models\Subscription::factory()->create(['negotiated_price_cents' => 300_000]);
        signInAsSuperadmin();

        return route('billing.plans.index');
    }, ['negotiated']],
    'the platform announcements' => ['announcements/index', function () {
        App\Modules\Announcements\Models\Announcement::factory()->create();
        signInAsSuperadmin();

        return route('announcements.index');
    }, ['announcements']],
    'a billing account and the companies it pays' => ['billing/account', function () {
        $account = App\Modules\Billing\Models\BillingAccount::factory()->create();
        App\Modules\Billing\Models\AccountCompany::factory()->for($account, 'account')->create();
        signInAsSuperadmin();

        return route('billing.accounts.show', $account);
    }, ['companies', 'charges', 'statements', 'payments']],
    'a company in the console and its months of use of Humi' => ['tenancy/company', function () {
        $tenant = Tenant::factory()->create();
        App\Modules\Billing\Models\UsageCounter::factory()->create(['tenant_id' => $tenant->id]);
        signInAsSuperadmin();

        return route('companies.show', $tenant);
    }, ['usage_history']],
    'platform users' => ['tenancy/users', function () {
        signInAsSuperadmin();

        return route('platform-users.index');
    }, ['users', 'people']],
    'audit trail' => ['tenancy/audit', function () {
        App\Models\AuditEntry::query()->forceCreate(['id' => (string) Illuminate\Support\Str::uuid(), 'event' => 'tenant.created', 'metadata' => [], 'created_at' => now()]);
        signInAsSuperadmin();

        return route('audit.index');
    }, ['entries']],
    'demo requests' => ['demos/index', function () {
        DemoRequest::factory()->create();
        signInAsSuperadmin();

        return route('demo-requests.index');
    }, ['demoRequests']],
    'the WhatsApp conversations and the messages of the one open' => ['conversations/index', function () {
        $conversation = App\Modules\Conversations\Models\Conversation::factory()->create();
        App\Modules\Conversations\Models\ConversationMessage::factory()->for($conversation)->create();
        signInAsSuperadmin();

        return route('conversations.index', ['c' => $conversation->id]);
    }, ['inbox', 'messages']],
    'passkeys' => ['settings/security', function () {
        test()->actingAs(App\Models\User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp]);

        return route('security.edit');
    }, ['passkeys']],
    'Encuestas' => ['surveys/index', function () {
        $tenant = surveysCompany();
        test()->actingAs(ownerOf($tenant));

        return route('tenant.surveys.index', $tenant);
    }, ['surveys']],
    'a survey' => ['surveys/show', function () {
        $tenant = surveysCompany();
        test()->actingAs(ownerOf($tenant));
        $survey = App\Modules\Surveys\Models\Survey::factory()->create(['tenant_id' => $tenant->id]);

        return route('tenant.surveys.show', [$tenant, $survey->id]);
    }, ['applications']],
    'who answered an identified application' => ['surveys/respondents', function () {
        $tenant = surveysCompany();
        test()->actingAs(ownerOf($tenant));
        $survey = App\Modules\Surveys\Models\Survey::factory()->identified()->create(['tenant_id' => $tenant->id]);
        $version = App\Modules\Surveys\Models\SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition('identified-every-extra')]);
        $application = App\Modules\Surveys\Models\Application::factory()->open()->openLink()->create(['tenant_id' => $tenant->id, 'version_id' => $version->id]);

        return route('tenant.surveys.applications.respondents', [$tenant, $survey->id, $application->id]);
    }, ['respondents']],
]);
