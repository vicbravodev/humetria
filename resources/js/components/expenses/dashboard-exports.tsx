import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { dashboardQuery } from '@/lib/expenses/dashboard';
import { exportMethod, invoicesExport } from '@/routes/tenant/expenses';
import type { ExpenseDashboardFilters } from '@/types';

/** What the dashboard downloads with its filters: its lines, and its invoices with their taxes for accounting (C-26). */
export default function DashboardExports({
    filters,
}: {
    filters: ExpenseDashboardFilters;
}) {
    const tenantSlug = useTenantSlug();
    const query = { query: dashboardQuery(filters) };
    const files = [
        { href: exportMethod.url(tenantSlug, query), label: 'Exportar CSV' },
        {
            href: invoicesExport.url(tenantSlug, query),
            label: 'Facturas para contabilidad',
        },
    ];

    return files.map((file) => (
        <Button
            key={file.label}
            asChild
            variant="outline"
            className="max-sm:h-11 max-sm:w-full"
        >
            <a href={file.href} download>
                <Download aria-hidden />
                {file.label}
            </a>
        </Button>
    ));
}
