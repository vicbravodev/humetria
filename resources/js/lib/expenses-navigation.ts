import { Receipt } from 'lucide-react';

import { index as expensesIndex } from '@/routes/tenant/expenses';
import { show as expensesCatalogs } from '@/routes/tenant/expenses/catalogs';
import { index as expensesRequests } from '@/routes/tenant/expenses/requests';
import { index as expensesPolicies } from '@/routes/tenant/expenses/policies';
import { show as expensesSettings } from '@/routes/tenant/expenses/settings';
import type { NavItem, NavTenant } from '@/types';

/**
 * The entry of Gastos for whoever may view it, with its requests; its settings, policies and catalogs for whoever manages
 * it; nothing for the rest.
 */
const expenses = (tenant: NavTenant): NavItem => ({
    title: 'Gastos',
    href: expensesIndex(tenant.slug),
    icon: Receipt,
    children: [
        { title: 'Resumen', href: expensesIndex(tenant.slug) },
        { title: 'Solicitudes', href: expensesRequests(tenant.slug) },
        ...(tenant.can.manage_expenses
            ? [
                  { title: 'Ajustes', href: expensesSettings(tenant.slug) },
                  { title: 'Políticas', href: expensesPolicies(tenant.slug) },
                  { title: 'Catálogos', href: expensesCatalogs(tenant.slug) },
              ]
            : []),
    ],
});

export const expensesNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_expenses ? [expenses(tenant)] : [];
