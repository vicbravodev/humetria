import { BriefcaseBusiness } from 'lucide-react';
import { metrics } from '@/routes/tenant/recruitment';
import { index as offers } from '@/routes/tenant/recruitment/offers';
import { index as privacy } from '@/routes/tenant/recruitment/privacy';
import { index as requisitions } from '@/routes/tenant/recruitment/requisitions';
import { show as recruitmentSettings } from '@/routes/tenant/recruitment/settings';
import { index as vacancies } from '@/routes/tenant/recruitment/vacancies';
import type { NavItem, NavTenant } from '@/types';

/**
 * Reclutamiento's entry: the vacancies first, the requisitions, the offers, the metrics, the privacy of candidates (for
 * whoever attends it), then the settings; whoever sees recruitment reads the rest.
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
        ...(tenant.can.manage_candidate_privacy
            ? [{ title: 'Privacidad', href: privacy(tenant.slug) }]
            : []),
        { title: 'Ajustes', href: recruitmentSettings(tenant.slug) },
    ],
});

/** The entry for whoever may view recruitment; nothing for the rest. */
export const recruitmentNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_recruitment ? [recruitment(tenant)] : [];
