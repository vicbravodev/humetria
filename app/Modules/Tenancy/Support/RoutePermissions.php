<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use Illuminate\Support\Str;

/**
 * The permission each company route asks for (RequireRoutePermission), by route name: the first pattern that matches
 * wins, so each module lists its exact names before its catch-all. A page asks for the permission its controller or
 * FormRequest already checks (that Gate stays as a second barrier); a page that checked none asks for view-* to look
 * and manage-* to change. A module's catch-all is its manage-* permission, so a route added without thinking asks for
 * the most. RoutePermissionCoverageTest fails with any company route that gets no permission of the catalog.
 *
 * Where the controller accepts «A or B», the route asks for a list and any one of them opens it. The list is exactly
 * what the controller's gate accepts: the gate stays as the second barrier.
 *
 * The account pages (settings.*, logout) and the company switcher live outside the company group; inside it, only the
 * routes of EXEMPT ask for no permission, each for its reason.
 */
final class RoutePermissions
{
    /** @var array<string, list<string>|string> route name pattern => permission, or the list of which any one opens it */
    private const array PERMISSIONS = [
        // What a company has whatever its modules (the panel itself is in EXEMPT).
        'tenant.work-centers.index' => 'view-work-centers', // @pest-mutate-ignore: RemoveArrayItem
        // Gastos narrows its dashboard by center and area: Contabilidad, who views expenses only, searches them too.
        'tenant.work-centers.options' => ['view-work-centers', 'view-expenses'], // @pest-mutate-ignore: RemoveArrayItem
        // The route of one standard in one center sends to its page; the NOM-035 one is the route permission's.
        'tenant.work-centers.route' => 'view-nom035-route', // @pest-mutate-ignore: RemoveArrayItem
        // «¿Te aplica?» and the first questions decide NOM-037 and Ley Silla: their controllers ask for both managers.
        'tenant.work-centers.applies' => 'manage-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.work-centers.onboarding' => 'manage-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.work-centers.onboarding.update' => 'manage-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.work-centers.applicability.update' => 'manage-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.work-centers.*' => 'manage-organization', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.nom035.*' => 'view-nom035-route', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.employees.*' => 'manage-organization', // @pest-mutate-ignore: RemoveArrayItem
        // The option lists of areas and job grades: every member could search them, like the list of centers.
        'tenant.areas.*' => ['view-work-centers', 'view-expenses'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.job-grades.*' => 'view-work-centers', // @pest-mutate-ignore: RemoveArrayItem
        // The owner's: people and roles, the plan, the privacy minimum, single sign-on, the guided tour, the channels and the brand.
        'tenant.members.*' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.roles.*' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.plan' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.settings.*' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        // The «Ajustes» of one tool: every permission any tool's settings are seen with (ToolSettings); its FormRequest
        // narrows it to the tool asked for.
        'tenant.tool-settings.show' => ['view-onboarding', 'view-recruitment', 'manage-candidate-privacy', 'view-attendance', 'manage-attendance', 'view-vacations', 'manage-vacations', 'manage-expenses', 'view-disclosure', 'manage-telework', 'manage-complaint-channel'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.privacy.*' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.legal.*' => 'manage-organization', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.sso.*' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.first-steps.*' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.channels.*' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.brand.*' => 'manage-members', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.assistant.*' => 'use-assistant', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.worker-access.index' => 'view-worker-access', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.worker-access.*' => 'manage-worker-access', // @pest-mutate-ignore: RemoveArrayItem

        // NOM-035. The evaluations and their aggregated results are seen by whoever sees the NOM-035 route (no Gate
        // refused them); the Guía I list is the trauma permission's, and recording its channeling is part of seeing it.
        'tenant.campaigns.index' => 'view-nom035-route', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.show' => 'view-nom035-route', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.results' => 'view-nom035-route', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.report' => 'view-nom035-route', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.report.print' => 'view-nom035-route', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.screenings' => 'view-trauma-screenings', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.screenings.update' => 'view-trauma-screenings', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.program' => 'view-interventions', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.program.*' => 'manage-interventions', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.*' => 'manage-campaigns', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.interventions.index' => 'view-interventions', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.interventions.*' => 'manage-interventions', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.disclosure.index' => 'view-disclosure', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.disclosure.policy' => 'view-disclosure', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.disclosure.policy.version' => 'view-disclosure', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.disclosure.*' => 'manage-disclosure', // @pest-mutate-ignore: RemoveArrayItem

        // NOM-037. Whoever sees it reads the documents, the photos and the visit papers (ReviewAccess::reader() then asks
        // for RH or the Comisión of the center); the Comisión's review of workplaces, notices and checklist is its own.
        'tenant.telework.index' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.center' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.route' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.inspection' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.certificate' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.certificate.print' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.dossier' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.dossier.print' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.supporting.index' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.work-centers.options' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.committee.show' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.committee.act' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.documents.index' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.documents.file' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.documents.print' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.documents.acknowledge' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.documents.acknowledgements.index' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.checklist.show' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.photos.show' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.evidence-photos.show' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.visit-authorizations.document.*' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.visit-authorizations.cancel' => 'view-telework', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.visit-authorizations.store' => 'review-workplaces', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.checklist.*' => 'review-workplaces', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.reviews.*' => 'review-workplaces', // @pest-mutate-ignore: RemoveArrayItem
        // Reviewing a notice is RH's or the Comisión's of its center (NoticeAccess), and the inbox and the page are the Comisión's gate.
        'tenant.telework.notices.review' => ['manage-telework', 'review-workplaces'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.notices.close' => ['manage-telework', 'review-workplaces'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.notices.evidence' => ['manage-telework', 'review-workplaces'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.notices.place-review' => ['manage-telework', 'review-workplaces'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.notices.*' => 'review-workplaces', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.evidence.store' => 'review-workplaces', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.workplaces.remote-check.store' => 'review-workplaces', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.workplaces.visit.store' => 'review-workplaces', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.*' => 'manage-telework', // @pest-mutate-ignore: RemoveArrayItem

        // Ley Silla. The assessment of risk (the Comisión's and RH's) opens its own pages and the files of the evidence.
        'tenant.seating.index' => 'view-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.center' => 'view-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.route' => 'view-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.inspection' => 'view-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.certificate' => 'view-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.certificate.print' => 'view-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.seats.index' => 'view-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.positions.show' => 'view-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.assessments.*' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.documents.index' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.documents.options' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.documents.file' => ['manage-seating', 'assess-seating'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.dossier' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.dossier.print' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.plan' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.reports.index' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.regulation.show' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.regulation.print' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.regulation.file' => ['manage-seating', 'assess-seating'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.measures.propose' => 'assess-seating', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.measures.evidence' => ['manage-seating', 'assess-seating'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.pause-agreements.evidence' => ['manage-seating', 'assess-seating'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.seats.photo' => ['manage-seating', 'assess-seating'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.referrals.store' => ['manage-seating', 'assess-seating'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.seating.*' => 'manage-seating', // @pest-mutate-ignore: RemoveArrayItem

        // The complaints channel: the cases are the handlers'; how the channel is set up, its manager's.
        'tenant.complaints.index' => 'handle-complaints', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.complaints.cases.*' => 'handle-complaints', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.complaints.centers.options' => 'handle-complaints', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.complaints.procedure' => 'handle-complaints', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.complaints.*' => 'manage-complaint-channel', // @pest-mutate-ignore: RemoveArrayItem

        'tenant.attendance.index' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.centers' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.center' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.setup' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.corrections.index' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.policy.show' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.schedules.index' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.people.show' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.overtime.index' => 'view-attendance', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.attendance.*' => 'manage-attendance', // @pest-mutate-ignore: RemoveArrayItem

        'tenant.vacations.index' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.calendar' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.balances.index' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.employees.show' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.statements.show' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.statements.print' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.policies.index' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.policies.edit' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.requests.index' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.settings.show' => 'view-vacations', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.vacations.*' => 'manage-vacations', // @pest-mutate-ignore: RemoveArrayItem

        // Reclutamiento. Seeing vacancies and metrics is view-recruitment; a candidate and their applications are
        // review-candidates; deciding a requisition or approving an offer has its own permission; everything else is
        // managing vacancies.
        'tenant.recruitment.vacancies.index' => 'view-recruitment',
        'tenant.recruitment.vacancies.show' => 'view-recruitment',
        // «Copiar anuncio»: the public text of a vacancy.
        'tenant.recruitment.vacancies.ad' => 'view-recruitment',
        // The list filters by center.
        'tenant.recruitment.options.centers' => 'view-recruitment',
        'tenant.recruitment.metrics' => 'view-recruitment',
        // The evidence of the NMX-R-025 carries the kits and the tabulator, which only whoever writes vacancies sees.
        'tenant.recruitment.evidence' => 'manage-vacancies',
        // The settings are read by whoever sees recruitment, like those of Vacaciones; changing them is configuring it.
        'tenant.recruitment.settings.show' => 'view-recruitment',
        // Joining two candidates moves their consents and ARCO requests: it is the privacy of candidates.
        'tenant.recruitment.candidates.merge' => 'manage-candidate-privacy',
        'tenant.recruitment.candidates.*' => 'review-candidates',
        'tenant.recruitment.applications.*' => 'review-candidates',
        // The queue of requisitions is read like the vacancies; answering one is approving requisitions.
        'tenant.recruitment.requisitions.index' => 'view-recruitment',
        'tenant.recruitment.requisitions.decide' => 'approve-requisitions',
        'tenant.recruitment.requisitions.changes' => 'approve-requisitions',
        'tenant.recruitment.offers.approve' => 'approve-offers',
        // The list of offers: its counts for whoever sees recruitment; names and pay only for whoever makes or approves them.
        'tenant.recruitment.offers.index' => 'view-recruitment',
        'tenant.recruitment.settings.*' => 'manage-recruitment-settings',
        'tenant.recruitment.privacy.*' => 'manage-candidate-privacy',
        'tenant.recruitment.*' => 'manage-vacancies',

        // Ingreso. The list, each file's progress and the catalog are read by whoever sees onboarding; changing the catalog is
        // configuring it; everything else (opening a file, a person's documents and their review) is reviewing documents.
        'tenant.onboarding.index' => 'view-onboarding',
        'tenant.onboarding.files.show' => 'view-onboarding',
        'tenant.onboarding.settings.show' => 'view-onboarding',
        'tenant.onboarding.settings.*' => 'manage-onboarding-settings',
        'tenant.onboarding.*' => 'review-onboarding-documents',

        // The managers' search: whoever may edit people or the reporting lines.
        'tenant.org-chart.people.options' => ['manage-organization', 'manage-org-chart'], // @pest-mutate-ignore: RemoveArrayItem
        'tenant.org-chart.index' => 'view-org-chart', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.org-chart.people.search' => 'view-org-chart', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.org-chart.quality' => 'view-org-chart', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.org-chart.quality.export' => 'view-org-chart', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.org-chart.reports' => 'view-org-chart', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.org-chart.*' => 'manage-org-chart', // @pest-mutate-ignore: RemoveArrayItem

        // Climate and pulse: SurveyPolicy asks for view-* to look at a survey and manage-* to change it.
        'tenant.climate.index' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.show' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.results' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.results.items' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.export' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.comments' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.managers' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.managers.show' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.commitments.index' => 'view-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.climate.*' => 'manage-climate', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.index' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.show' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.results' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.results.items' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.export' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.managers' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.managers.show' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.commitments.index' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.trend' => 'view-pulse', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.pulse.*' => 'manage-pulse', // @pest-mutate-ignore: RemoveArrayItem
        // Encuestas: SurveyAccess decides survey by survey; each task puts its managing routes, on manage-surveys, before this.
        'tenant.surveys.store' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.builder.save' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.versions.store' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.duplicate' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.mode' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.shares.store' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.shares.destroy' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.store' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.launch' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.close' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.extend' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.fields.suggest' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.remind' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.shares.options' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.create' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.edit' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.update' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.destroy' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.audience' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.applications.kiosk' => 'manage-surveys', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.surveys.*' => 'view-surveys', // @pest-mutate-ignore: RemoveArrayItem

        'tenant.compensation.index' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.benefits.index' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.benefits.grades' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.overrides.index' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.overrides.template' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.tabulator.index' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.tabulator.template' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.scenarios.index' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.scenarios.edit' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.scenarios.compare' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.scenarios.compare.print' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.scenarios.benefits' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.scenarios.report' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.scenarios.report.print' => 'view-compensation', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.compensation.*' => 'manage-compensation', // @pest-mutate-ignore: RemoveArrayItem

        // Gastos: the requests are read by whoever views expenses and decided by accounting (or the owner, who holds it), who
        // does not manage the settings; the rest is the manager's.
        'tenant.expenses.index' => 'view-expenses', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.people.search' => 'view-expenses', // @pest-mutate-ignore: RemoveArrayItem
        // Exporting the dashboard is the manager's (decision of the plan), never only whoever views it.
        'tenant.expenses.export' => 'manage-expenses', // @pest-mutate-ignore: RemoveArrayItem
        // So are the invoices for accounting, with their taxes.
        'tenant.expenses.invoices-export' => 'manage-expenses', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.index' => 'view-expenses', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.show' => 'view-expenses', // @pest-mutate-ignore: RemoveArrayItem
        // Its receipts too: whoever reads a request downloads what proves it (audited).
        'tenant.expenses.lines.file' => 'view-expenses', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.release' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.reject' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.lines.accept' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.lines.accept-up-to-cap' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.lines.reject' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.paid' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        // Undoing one of those decisions is accounting's alone (C-29): the manager never undoes.
        'tenant.expenses.requests.undo-paid' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.undo-returned' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.lines.undo' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.undo-release' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.undo-reject' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.returned' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.requests.overdue' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.invoices.lookup' => 'approve-expenses-accounting', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.expenses.*' => 'manage-expenses', // @pest-mutate-ignore: RemoveArrayItem
    ];

    /**
     * Routes whose refusal is a 404, as their controllers always answered: whoever may not see them must not learn they
     * exist. The list of people to channel of Guía I and its record (criterio C-23), and the Comisión's work on the
     * workplaces, checklist and notices of a center (the notices inbox itself answered 403 and still does).
     */
    private const array HIDDEN_WHEN_REFUSED = [
        'tenant.campaigns.screenings', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.campaigns.screenings.update', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.checklist.draft', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.checklist.publish', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.checklist.questions.*', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.reviews.*', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.notices.review', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.notices.close', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.notices.evidence', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.notices.place-review', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.evidence.store', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.visit-authorizations.store', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.workplaces.remote-check.store', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.telework.workplaces.visit.store', // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** Company routes that ask for no permission, each with its reason; RoutePermissionCoverageTest pins the list. */
    private const array EXEMPT = [
        // Where a person who may open nothing lands (StartRoute): asking for a permission would leave them nowhere to go.
        'tenant.no-access', // @pest-mutate-ignore: RemoveArrayItem
        // The company's address (sign-in, the company switcher, Humi's links): its controller asks for view-dashboard and the
        // centers it is drawn from, and sends whoever lacks them to StartRoute instead of a 403.
        'tenant.dashboard', // @pest-mutate-ignore: RemoveArrayItem
        // Pendientes: the inbox asks each source; its FormRequest requires that some source applies to the person.
        'tenant.pending.index', // @pest-mutate-ignore: RemoveArrayItem
        // Signing a document: its module says who signs it (SignableSource::find), as the Comisión, who has no RH permission.
        'tenant.signatures.show', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.signatures.options', // @pest-mutate-ignore: RemoveArrayItem
        'tenant.signatures.store', // @pest-mutate-ignore: RemoveArrayItem
        // An acta printed: the account's own, or one of a module with that module's permission (SignableSource::ability).
        'tenant.signatures.print', // @pest-mutate-ignore: RemoveArrayItem
    ];

    /** Whether the route is a company route that asks for no permission. */
    public static function isExempt(string $routeName): bool
    {
        return in_array($routeName, self::EXEMPT, true);
    }

    /** What the route answers to whoever lacks its permission. */
    public static function refusalStatus(string $routeName): int
    {
        return Str::is(self::HIDDEN_WHEN_REFUSED, $routeName) ? 404 : 403;
    }

    /**
     * The permission the route asks for (or the list of which any one opens it), or null when the name is not a company
     * route of the map.
     *
     * @return list<string>|string|null
     */
    public static function for(string $routeName): array|string|null
    {
        foreach (self::PERMISSIONS as $pattern => $permission) {
            if (Str::is($pattern, $routeName)) {
                return $permission;
            }
        }

        return null;
    }

    /**
     * The permissions any one of which opens the route: empty when the name is not in the map (nobody gets in).
     *
     * @return list<string>
     */
    public static function anyOf(string $routeName): array
    {
        return (array) self::for($routeName);
    }
}
