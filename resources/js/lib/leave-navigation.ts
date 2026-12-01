import { CalendarDays } from 'lucide-react';
import { settingsEntry } from '@/lib/settings-tools';
import {
    calendar as vacationsCalendar,
    index as vacationsIndex,
} from '@/routes/tenant/vacations';
import { index as vacationsBalances } from '@/routes/tenant/vacations/balances';
import { index as vacationsRequests } from '@/routes/tenant/vacations/requests';
import type { NavItem, NavTenant } from '@/types';

/** The vacations' entry: the overview, the requests, the calendar and the days; the policies, settings and import behind «Ajustes». */
const vacations = (tenant: NavTenant): NavItem => ({
    title: 'Vacaciones',
    href: vacationsIndex(tenant.slug),
    icon: CalendarDays,
    children: [
        { title: 'Resumen', href: vacationsIndex(tenant.slug) },
        { title: 'Solicitudes', href: vacationsRequests(tenant.slug) },
        { title: 'Calendario', href: vacationsCalendar(tenant.slug) },
        { title: 'Saldos', href: vacationsBalances(tenant.slug) },
        ...settingsEntry(tenant, 'vacations'),
    ],
});

/** The entry for whoever may view the vacations; nothing for the rest. */
export const vacationsNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_vacations ? [vacations(tenant)] : [];
