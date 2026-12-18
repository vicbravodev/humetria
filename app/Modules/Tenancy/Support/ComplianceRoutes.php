<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

/**
 * The route names of the compliance tools (NOM-035 with its intervention program, complaints channel and disclosure; NOM-037; Ley Silla; Encuestas; registro de jornada and the people's access (keys and invitations); organigrama; vacaciones; gastos; reclutamiento; Humi and the work centers they hang from).
 * A union account never sees them: it answers 404, as if they did not exist. The list is the registry, and
 * UnionToolsTest fails with the name of any tenant.* route that is neither here nor allowed for a union.
 */
final class ComplianceRoutes
{
    /**
     * @return list<string>
     */
    public static function patterns(): array
    {
        return [
            'tenant.campaigns.*',
            'tenant.nom035.*',
            'tenant.telework.*',
            'tenant.seating.*',
            'tenant.assistant.*',
            'tenant.first-steps.*',
            'tenant.work-centers.*',
            'tenant.complaints.*',
            'tenant.interventions.*',
            'tenant.disclosure.*',
            'tenant.attendance.*',
            'tenant.org-chart.*',
            'tenant.vacations.*',
            'tenant.expenses.*',
            'tenant.climate.*',
            'tenant.pulse.*',
            'tenant.surveys.*',
            'tenant.worker-access.*',
            'tenant.privacy.*',
            'tenant.legal.*',
            'tenant.sso.*',
            'tenant.channels.*',
            'tenant.settings.*',
            // The «Ajustes» of the tools above; a union has none of them.
            'tenant.tool-settings.*',
            'tenant.recruitment.*',
            'tenant.onboarding.*',
            // Pendientes gathers what the tools above send; a union has none of them.
            'tenant.pending.*',
            // An account signs documents of the tools above (spec «Firma por documento»); a union has none of them.
            'tenant.signatures.*',
            // A union loads its roster; its people do not sign up through a link.
            'tenant.employees.signup-links.*',
            'tenant.employees.signup-requests.*',
        ];
    }
}
