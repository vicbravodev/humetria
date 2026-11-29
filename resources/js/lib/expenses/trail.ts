import { index } from '@/routes/tenant/expenses';
import type { BreadcrumbItem } from '@/types';

/** The trail of a Gastos page: «Ordena tu operación › Gastos › …», Gastos linking to its overview. */
export function expensesTrail(
    tenantSlug: string,
    title: string,
): BreadcrumbItem[] {
    return [
        { title: 'Ordena tu operación' },
        { title: 'Gastos', href: index.url(tenantSlug) },
        { title },
    ];
}
