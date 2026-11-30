import { BriefcaseBusiness } from 'lucide-react';
import { settingsEntry } from '@/lib/settings-tools';
import { metrics } from '@/routes/tenant/recruitment';
import { index as offers } from '@/routes/tenant/recruitment/offers';
import { index as requisitions } from '@/routes/tenant/recruitment/requisitions';
import { index as vacancies } from '@/routes/tenant/recruitment/vacancies';
import type { NavItem, NavTenant } from '@/types';

/**
 * Reclutamiento's entry: the vacancies first, the requisitions, the offers and the metrics, then «Ajustes» with the settings
 * and, for whoever attends it, the privacy of candidates; whoever sees recruitment reads the rest.
 */
const recruitment = (tenant: NavTenant): NavItem => ({
    title: 'Reclutamiento',
    href: vacancies(tenant.slug),
    icon: BriefcaseBusiness,
    children: [
        { title: 'Vacantes', href: vacancies(tenant.slug) },
        { title: 'Requisiciones', href: requisitions(tenant.slug) },
        { title: 'Ofertas', href: offers(tenant.slug) },
        { title: 'Métricas', href: metrics(tenant.slug) },
        ...settingsEntry(tenant, 'recruitment'),
    ],
});

/** The entry for whoever may view recruitment; nothing for the rest. */
export const recruitmentNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_recruitment ? [recruitment(tenant)] : [];
