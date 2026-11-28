import { BriefcaseBusiness } from 'lucide-react';
import { show as recruitmentSettings } from '@/routes/tenant/recruitment/settings';
import { index as vacancies } from '@/routes/tenant/recruitment/vacancies';
import type { NavItem, NavTenant } from '@/types';

/** Reclutamiento's entry: the vacancies first, then the settings; whoever sees recruitment reads both. */
const recruitment = (tenant: NavTenant): NavItem => ({
    title: 'Reclutamiento',
    href: vacancies(tenant.slug),
    icon: BriefcaseBusiness,
    children: [
        { title: 'Vacantes', href: vacancies(tenant.slug) },
        { title: 'Ajustes', href: recruitmentSettings(tenant.slug) },
    ],
});

/** The entry for whoever may view recruitment; nothing for the rest. */
export const recruitmentNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_recruitment ? [recruitment(tenant)] : [];
