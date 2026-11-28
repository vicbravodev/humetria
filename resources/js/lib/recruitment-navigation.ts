import { BriefcaseBusiness } from 'lucide-react';
import { show as recruitmentSettings } from '@/routes/tenant/recruitment/settings';
import type { NavItem, NavTenant } from '@/types';

/** Reclutamiento's entry: for now only its settings, which whoever sees recruitment reads. */
const recruitment = (tenant: NavTenant): NavItem => ({
    title: 'Reclutamiento',
    href: recruitmentSettings(tenant.slug),
    icon: BriefcaseBusiness,
    children: [{ title: 'Ajustes', href: recruitmentSettings(tenant.slug) }],
});

/** The entry for whoever may view recruitment; nothing for the rest. */
export const recruitmentNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_recruitment ? [recruitment(tenant)] : [];
