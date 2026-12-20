<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

/**
 * The route names of each module, so one middleware can close them for a company that does not have it. The list is the
 * registry: ModuleGateTest fails with the name of any tenant.* route that is in none of them and not in `always()`.
 */
final class ModuleRoutes
{
    /**
     * @return array<string, list<string>> route name patterns, by module key.
     */
    public static function patterns(): array
    {
        return [
            'attendance' => ['tenant.attendance.*'],
            'nom035' => ['tenant.campaigns.*', 'tenant.nom035.*', 'tenant.interventions.*', 'tenant.disclosure.*'],
            'nom037' => ['tenant.telework.*'],
            'seating' => ['tenant.seating.*'],
            'complaints' => ['tenant.complaints.*'],
            'vacations' => ['tenant.vacations.*'],
            'org_chart' => ['tenant.org-chart.*'],
            'pulse' => ['tenant.pulse.*'],
            'climate' => ['tenant.climate.*'],
            'compensation' => ['tenant.compensation.*'],
            'expenses' => ['tenant.expenses.*'],
            'recruitment' => ['tenant.recruitment.*'],
            'onboarding' => ['tenant.onboarding.*'],
            'sso' => ['tenant.sso.*'],
            'custom_surveys' => ['tenant.surveys.*'],
        ];
    }

    /**
     * What every company has whatever its modules: the panel, its people, their access and centers, Humi, and the page for
     * whoever may open nothing yet.
     *
     * @return list<string>
     */
    public static function always(): array
    {
        return [
            'tenant.dashboard',
            'tenant.areas.*',
            'tenant.assistant.*',
            'tenant.brand.*',
            'tenant.channels.*',
            'tenant.employees.*',
            'tenant.first-steps.*',
            'tenant.job-grades.*',
            'tenant.members.*',
            'tenant.no-access',
            // Pendientes: each source answers only for a module the company has (PendingInbox).
            'tenant.pending.*',
            'tenant.plan',
            'tenant.privacy.*',
            'tenant.legal.*',
            'tenant.roles.*',
            // Signing a document and its actas: each module that hands out documents answers only for itself.
            'tenant.signatures.*',
            'tenant.settings.*',
            // The «Ajustes» of one tool: its FormRequest answers 404 for a tool the company does not have.
            'tenant.tool-settings.*',
            'tenant.work-centers.*',
            'tenant.worker-access.*',
        ];
    }
}
