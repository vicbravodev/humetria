import { Receipt } from 'lucide-react';

import { settingsEntry } from '@/lib/settings-tools';
import { index as expensesIndex } from '@/routes/tenant/expenses';
import { index as expensesRequests } from '@/routes/tenant/expenses/requests';
import type { NavItem, NavTenant } from '@/types';

/**
 * The entry of Gastos for whoever may view it, with its requests; its settings, policies and catalogs behind «Ajustes»
 * for whoever manages it; nothing for the rest.
 */
const expenses = (tenant: NavTenant): NavItem => ({
    title: 'Gastos',
    href: expensesIndex(tenant.slug),
    icon: Receipt,
    children: [
        { title: 'Resumen', href: expensesIndex(tenant.slug) },
        { title: 'Solicitudes', href: expensesRequests(tenant.slug) },
        ...settingsEntry(tenant, 'expenses'),
    ],
});

export const expensesNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_expenses ? [expenses(tenant)] : [];
