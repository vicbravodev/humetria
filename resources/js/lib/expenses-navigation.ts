import { Receipt } from 'lucide-react';

import { index as expensesIndex } from '@/routes/tenant/expenses';
import type { NavItem, NavTenant } from '@/types';

/** The entry of Gastos for whoever may view it; nothing for the rest. */
export const expensesNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_expenses
        ? [{ title: 'Gastos', href: expensesIndex(tenant.slug), icon: Receipt }]
        : [];
