import { Head, setLayoutProps } from '@inertiajs/react';
import RequestsTable from '@/components/expenses/requests-table';
import RequestsToolbar from '@/components/expenses/requests-toolbar';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { expensesTrail } from '@/lib/expenses/trail';
import type { ExpenseQueueRow, ExpenseQueueTab, Paginated } from '@/types';

/**
 * The requests of Gastos: what waits for accounting first (to release, to review, to pay), the advances overdue and every
 * request, each tab with how many it holds; the server finds and pages them.
 */
export default function ExpenseRequests({
    tab,
    q,
    center,
    counts,
    requests,
    canFindInvoice,
}: {
    tab: ExpenseQueueTab;
    q: string;
    center: { value: string; label: string } | null;
    counts: Record<ExpenseQueueTab, number>;
    requests: Paginated<ExpenseQueueRow>;
    canFindInvoice: boolean;
}) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({ breadcrumbs: expensesTrail(tenantSlug, 'Solicitudes') });

    return (
        <>
            <Head title="Solicitudes de gastos" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Gastos"
                    title="Solicitudes"
                    status={
                        counts.release > 0 ? (
                            <Badge variant="warning">
                                {counts.release} por liberar
                            </Badge>
                        ) : undefined
                    }
                    description="Lo que sigue abierto, lo que tu línea de mando ya aprobó y espera a contabilidad, los anticipos vencidos y todo lo que se ha pedido."
                />
                <RequestsToolbar
                    filters={{ tab, q, center: center?.value ?? '' }}
                    center={center}
                    counts={counts}
                    canFindInvoice={canFindInvoice}
                />
                <RequestsTable
                    tab={tab}
                    q={q}
                    filtered={q !== '' || center !== null}
                    requests={requests}
                />
            </div>
        </>
    );
}
