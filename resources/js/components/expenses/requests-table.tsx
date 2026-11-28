import { Inbox } from 'lucide-react';
import RequestRow from '@/components/expenses/request-row';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { emptyQueueText } from '@/lib/expenses/queue';
import type { ExpenseQueueRow, ExpenseQueueTab, Paginated } from '@/types';

/** The requests of a tab, a page at a time; an empty tab says why. */
export default function RequestsTable({
    tab,
    q,
    requests,
}: {
    tab: ExpenseQueueTab;
    q: string;
    requests: Paginated<ExpenseQueueRow>;
}) {
    if (requests.total === 0) {
        return (
            <EmptyState icon={Inbox} title={emptyQueueText(tab, q)}>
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
