<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support;

use App\Modules\Tenancy\Contracts\Companies;

/** The panel screens of the current company that Humi's answers link to, as paths. */
final readonly class PanelLinks
{
    public function __construct(private Companies $companies) {}

    public function dashboard(): string
    {
        return $this->path('tenant.dashboard');
    }

    /** The person's Pendientes. */
    public function pending(): string
    {
        return $this->path('tenant.pending.index');
    }

    public function roles(): string
    {
        return $this->path('tenant.roles.index');
    }

    public function brand(): string
    {
        return $this->path('tenant.brand.edit');
    }

    public function channels(): string
    {
        return $this->path('tenant.channels.edit');
    }

    public function workCenters(): string
    {
        return $this->path('tenant.work-centers.index');
    }

    public function telework(): string
    {
        return $this->path('tenant.telework.index');
    }

    public function teleworkCenter(string $workCenterId): string
    {
        return $this->path('tenant.telework.center', ['workCenter' => $workCenterId]);
    }

    public function seating(): string
    {
        return $this->path('tenant.seating.index');
    }

    public function vacationRequests(): string
    {
        return $this->path('tenant.vacations.requests.index');
    }

    public function complaints(): string
    {
        return $this->path('tenant.complaints.index');
    }

    public function pulse(): string
    {
        return $this->path('tenant.pulse.index');
    }

    public function climate(): string
    {
        return $this->path('tenant.climate.index');
    }

    public function surveys(): string
    {
        return $this->path('tenant.surveys.index');
    }

    public function attendance(): string
    {
        return $this->path('tenant.attendance.index');
    }

    public function attendanceSetup(): string
    {
        return $this->path('tenant.attendance.setup');
    }

    /** The disputed weeks of RH's overview of the registro. */
    public function attendanceDisputes(): string
    {
        return $this->path('tenant.attendance.index', ['status' => 'disputed']);
    }

    /** The weeks at risk of RH's overview: those that broke a limit of arts. 66 or 68, or are near it. */
    public function attendanceAtRisk(): string
    {
        return $this->path('tenant.attendance.index', ['status' => 'at_risk']);
    }

    /** The weeks of RH's overview still waiting for their person's answer. */
    public function attendanceUnconfirmed(): string
    {
        return $this->path('tenant.attendance.index', ['status' => 'pending']);
    }

    public function attendanceCorrections(): string
    {
        return $this->path('tenant.attendance.corrections.index');
    }

    public function attendanceOfflineMarks(): string
    {
        return $this->path('tenant.attendance.corrections.index', ['status' => 'offline']);
    }

    /** «Horas extra»: the days with overtime that wait for RH to authorize them or not. */
    public function attendanceOvertime(): string
    {
        return $this->path('tenant.attendance.overtime.index');
    }

    /** «Solicitudes de alta»: the requests that came by a link and wait for RH. */
    public function signupRequests(): string
    {
        return $this->path('tenant.employees.signup-requests.index');
    }

    /** «Enlaces de alta»: a link per work center for people to sign up by themselves. */
    public function signupLinks(): string
    {
        return $this->path('tenant.employees.signup-links.index');
    }

    public function orgChart(): string
    {
        return $this->path('tenant.org-chart.index');
    }

    public function orgChartQuality(): string
    {
        return $this->path('tenant.org-chart.quality');
    }

    /** The requests of Gastos, on `$tab` («release», «review», «pay», «overdue») or on the first one. */
    public function expenseRequests(?string $tab = null): string
    {
        return $this->path('tenant.expenses.requests.index', $tab === null ? [] : ['tab' => $tab]);
    }

    public function compensation(): string
    {
        return $this->path('tenant.compensation.index');
    }

    public function compensationQuick(): string
    {
        return $this->path('tenant.compensation.quick.index');
    }

    /** Reclutamiento's vacancies, which whoever sees recruitment opens. */
    public function recruitment(): string
    {
        return $this->path('tenant.recruitment.vacancies.index');
    }

    /** Where a vacancy is edited and «Analizar vacante» asks the AI to read it: whoever manages vacancies opens it. */
    public function vacancyEdit(string $vacancyId): string
    {
        return $this->path('tenant.recruitment.vacancies.edit', ['vacancy' => $vacancyId]);
    }

    /** Reclutamiento's offers, whose counts whoever sees recruitment reads. */
    public function recruitmentOffers(): string
    {
        return $this->path('tenant.recruitment.offers.index');
    }

    /** The ARCO requests of candidates, which whoever handles their privacy answers. */
    public function recruitmentPrivacy(): string
    {
        return $this->path('tenant.recruitment.privacy.index');
    }

    /** «Ingresos», the files of the new people, which whoever sees onboarding opens. */
    public function onboarding(): string
    {
        return $this->path('tenant.onboarding.index');
    }

    public function policy(): string
    {
        return $this->path('tenant.disclosure.policy');
    }

    public function campaigns(): string
    {
        return $this->path('tenant.campaigns.index');
    }

    public function campaign(string $campaignId): string
    {
        return $this->path('tenant.campaigns.show', ['campaign' => $campaignId]);
    }

    public function results(string $campaignId): string
    {
        return $this->path('tenant.campaigns.results', ['campaign' => $campaignId]);
    }

    public function program(string $campaignId): string
    {
        return $this->path('tenant.campaigns.program', ['campaign' => $campaignId]);
    }

    /**
     * @param  array<string, string>  $parameters
     */
    private function path(string $name, array $parameters = []): string
    {
        return route($name, ['tenant' => $this->companies->current()->slug, ...$parameters], absolute: false);
    }
}
