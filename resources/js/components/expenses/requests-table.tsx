import { Link } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import RequestRow from '@/components/expenses/request-row';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { emptyQueueText } from '@/lib/expenses/queue';
import { index as requestsIndex } from '@/routes/tenant/expenses/requests';
import type { ExpenseQueueRow, ExpenseQueueTab, Paginated } from '@/types';

/**
 * The requests of a tab, a page at a time; an empty tab says why and its next step: without the search or the center
 * when they emptied it, every request from another tab. «Todas» empty waits for the people to ask, from their portal.
 */
export default function RequestsTable({
    tab,
    q,
    filtered,
    requests,
}: {
    tab: ExpenseQueueTab;
    q: string;
    /** A search or a work center narrows the tab. */
    filtered: boolean;
    requests: Paginated<ExpenseQueueRow>;
}) {
    const tenantSlug = useTenantSlug();

    if (requests.total === 0) {
        const next = filtered
            ? { label: 'Quitar filtros', tab }
            : tab === 'all'
              ? null
              : { label: 'Ver todas', tab: 'all' };

        return (
            <EmptyState
                icon={Inbox}
                title={emptyQueueText(tab, q)}
                {...(next === null
                    ? {}
                    : {
                          action: (
                              <Button variant="outline" asChild>
                                  <Link
                                      href={requestsIndex.url(tenantSlug, {
                                          query: { tab: next.tab },
                                      })}
                                  >
                                      {next.label}
                                  </Link>
                              </Button>
                          ),
                      })}
            >
                Aquí verás los anticipos y reembolsos que tu gente pida, cuando
                su línea de mando los apruebe.
            </EmptyState>
        );
    }

    return (
        <>
            <StackedTable>
                <TableCaption className="sr-only">Solicitudes</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Persona</TableHead>
                        <TableHead>Solicitud</TableHead>
                        <TableHead>Fechas del gasto</TableHead>
                        <TableHead>Fecha</TableHead>
                        <TableHead>Estado</TableHead>
                        <TableHead className="pr-6 text-right">
                            Monto (MXN)
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {requests.data.map((request) => (
                        <RequestRow key={request.id} request={request} />
                    ))}
                </TableBody>
            </StackedTable>
            <Pagination page={requests} label="Páginas de solicitudes" />
        </>
    );
}
