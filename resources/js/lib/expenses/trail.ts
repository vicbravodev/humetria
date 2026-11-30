import { index } from '@/routes/tenant/expenses';
import type { BreadcrumbItem } from '@/types';
import { NAV_GROUPS } from '@/lib/nav-groups';

/** The trail of a Gastos page: «Pagos › Gastos › …», Gastos linking to its overview. */
export function expensesTrail(
    tenantSlug: string,
    title: string,
): BreadcrumbItem[] {
    return [
        { title: NAV_GROUPS.pay },
        { title: 'Gastos', href: index.url(tenantSlug) },
        { title },
    ];
}
